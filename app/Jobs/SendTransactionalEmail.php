<?php

namespace App\Jobs;

use App\Mail\TransactionalEmail as TransactionalEmailMailable;
use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\HostingAccount;
use App\Models\ServiceExpiryReminder;
use App\Models\TransactionalNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendTransactionalEmail implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $uniqueFor = 3600;

    public array $backoff = [60, 300, 900, 1800];

    public function __construct(public int $notificationId) {}

    public function uniqueId(): string
    {
        return (string) $this->notificationId;
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('transactional-email-'.$this->notificationId))->expireAfter(900)];
    }

    public function handle(): void
    {
        $notification = DB::transaction(function (): ?TransactionalNotification {
            $record = TransactionalNotification::query()->lockForUpdate()->find($this->notificationId);
            if (! $record) {
                return null;
            }
            if ($record->status === 'sent') {
                return null;
            }

            if (! $record->user || $record->user->email !== ($record->payload['email'] ?? null)) {
                $record->update(['status' => 'cancelled']);

                return null;
            }

            $record->update([
                'status' => 'sending',
                'attempts' => $record->attempts + 1,
                'last_error_code' => null,
            ]);

            return $record->fresh();
        });

        if (! $notification) {
            return;
        }

        $this->assertTransactionalMailerConfigured();
        $payload = $notification->payload;
        $mail = (new TransactionalEmailMailable(
            $payload['greeting'],
            $payload['lines'],
            $payload['action_label'],
            $payload['action_url'],
        ))->subject($notification->subject);
        $mailer = app()->environment('production') ? 'transactional' : config('mail.default');
        Mail::mailer($mailer)
            ->to($payload['email'])
            ->send($mail);

        DB::transaction(function () use ($notification, $payload): void {
            $locked = TransactionalNotification::query()->lockForUpdate()->findOrFail($notification->id);
            if ($locked->status !== 'sent') {
                $locked->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'last_error_code' => null,
                ]);
            }

            $this->markSourceNotificationSent($locked, $payload['context'] ?? []);
        });
    }

    public function failed(Throwable $exception): void
    {
        $notification = TransactionalNotification::find($this->notificationId);
        if (! $notification) {
            return;
        }

        $notification->update([
            'status' => 'failed',
            'last_error_code' => class_basename($exception),
        ]);
        $this->markSourceNotificationFailed($notification, $notification->payload['context'] ?? []);
        Log::error('Transactional email delivery failed.', [
            'notification_id' => $notification->id,
            'event_type' => $notification->event_type,
            'exception' => class_basename($exception),
        ]);
    }

    private function assertTransactionalMailerConfigured(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $mailer = config('mail.mailers.transactional');
        if (blank($mailer['host'] ?? null)
            || blank($mailer['username'] ?? null)
            || blank($mailer['password'] ?? null)
            || blank(config('mail.from.address'))
            || config('mail.from.address') === 'hello@example.com') {
            throw new RuntimeException('Configure an approved transactional SMTP provider and verified sender before production email delivery.');
        }
    }

    private function markSourceNotificationSent(TransactionalNotification $notification, array $context): void
    {
        $sentAt = $notification->sent_at ?? now();
        match ($notification->event_type) {
            'domain_registration_success' => DomainRegistration::query()
                ->whereKey($context['domain_registration_id'] ?? 0)
                ->whereNull('notification_sent_at')
                ->update(['notification_sent_at' => $sentAt]),
            'domain_renewal_confirmation' => DomainRenewal::query()
                ->whereKey($context['domain_renewal_id'] ?? 0)
                ->whereNull('notification_sent_at')
                ->update(['notification_sent_at' => $sentAt]),
            'hosting_provisioned' => HostingAccount::query()
                ->whereKey($context['hosting_account_id'] ?? 0)
                ->whereNull('activation_notified_at')
                ->update(['activation_notified_at' => $sentAt]),
            'service_expiry_reminder' => ServiceExpiryReminder::query()
                ->whereKey($context['service_expiry_reminder_id'] ?? 0)
                ->where('status', 'sending')
                ->update(['status' => 'sent', 'sent_at' => $sentAt]),
            default => null,
        };
    }

    private function markSourceNotificationFailed(TransactionalNotification $notification, array $context): void
    {
        if ($notification->event_type === 'service_expiry_reminder') {
            ServiceExpiryReminder::query()
                ->whereKey($context['service_expiry_reminder_id'] ?? 0)
                ->where('status', 'sending')
                ->update([
                    'status' => 'failed',
                    'last_error_code' => class_basename($notification->last_error_code ?: 'delivery_failed'),
                ]);
        }
    }
}
