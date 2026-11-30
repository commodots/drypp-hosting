<?php

namespace App\Jobs;

use App\Models\ServiceExpiryReminder;
use App\Models\UserService;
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
use Throwable;

class SendServiceExpiryReminder implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $uniqueFor = 86400;

    public function __construct(public int $reminderId) {}

    public function uniqueId(): string
    {
        return (string) $this->reminderId;
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('service-expiry-reminder-'.$this->reminderId))->expireAfter(300)];
    }

    public function handle(): void
    {
        $notification = DB::transaction(function (): ?array {
            $reminder = ServiceExpiryReminder::query()->lockForUpdate()->findOrFail($this->reminderId);
            if ($reminder->status !== 'pending') {
                return null;
            }

            $service = UserService::query()
                ->with('user')
                ->lockForUpdate()
                ->find($reminder->user_service_id);
            $today = now()->startOfDay();
            $reminderExpiryDate = $reminder->expiry_date->copy()->startOfDay();
            $reminderDueDate = $reminderExpiryDate->copy()->subDays($reminder->days_before_expiry);
            if (! $service || $service->status !== 'active' || ! $service->expires_at
                || $service->expires_at->toDateString() !== $reminder->expiry_date->toDateString()
                || $today->lt($reminderDueDate) || $today->gt($reminderExpiryDate)
                || ! $service->user?->email) {
                $reminder->update(['status' => 'cancelled']);

                return null;
            }

            $reminder->update([
                'status' => 'sending',
                'attempted_at' => now(),
                'last_error_code' => null,
            ]);

            return [
                'email' => $service->user->email,
                'name' => $service->user->name,
                'service_type' => $service->service_type,
                'service_name' => $service->name,
                'identifier' => $service->identifier,
                'expiry_date' => $reminder->expiry_date->toDateString(),
                'days_before_expiry' => $reminder->days_before_expiry,
            ];
        });

        if (! $notification) {
            return;
        }

        $serviceName = $notification['identifier'] ?: $notification['service_name'];
        $serviceType = str_replace('_', ' ', $notification['service_type']);
        $expiryDate = $notification['expiry_date'];
        $timing = $notification['days_before_expiry'] === 0
            ? 'expires today'
            : 'expires in '.$notification['days_before_expiry'].' days';
        $body = "Hello {$notification['name']},\n\nYour {$serviceType} service ({$serviceName}) {$timing}, on {$expiryDate}.\n\nTo renew or manage your service, visit ".route('my-services.index').". If you have already renewed, no action is needed.\n\nDrypp";

        Mail::raw($body, function ($message) use ($notification, $serviceName): void {
            $message->to($notification['email'])
                ->subject("Service expiry reminder: {$serviceName}");
        });

        ServiceExpiryReminder::query()
            ->whereKey($this->reminderId)
            ->where('status', 'sending')
            ->update(['status' => 'sent', 'sent_at' => now()]);
    }

    public function failed(Throwable $exception): void
    {
        ServiceExpiryReminder::query()
            ->whereKey($this->reminderId)
            ->where('status', 'sending')
            ->update([
                'status' => 'failed',
                'last_error_code' => class_basename($exception),
            ]);

        Log::error('Service expiry reminder delivery failed.', [
            'service_expiry_reminder_id' => $this->reminderId,
            'exception' => class_basename($exception),
        ]);
    }
}
