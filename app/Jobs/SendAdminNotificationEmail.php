<?php

namespace App\Jobs;

use App\Models\AdminNotification;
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

class SendAdminNotificationEmail implements ShouldBeUnique, ShouldQueue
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
        return [(new WithoutOverlapping('admin-notification-email-'.$this->notificationId))->expireAfter(900)];
    }

    public function handle(): void
    {
        $notification = DB::transaction(function (): ?AdminNotification {
            $record = AdminNotification::query()->lockForUpdate()->find($this->notificationId);
            if (! $record || $record->status === 'sent') {
                return null;
            }

            $record->update([
                'status' => 'sending',
                'error_code' => null,
            ]);

            return $record->fresh();
        });

        if (! $notification) {
            return;
        }

        Mail::raw($notification->body, function ($message) use ($notification): void {
            $message->to($notification->recipient_email)->subject($notification->subject);
        });

        $notification->update([
            'status' => 'sent',
            'sent_at' => now(),
            'error_code' => null,
        ]);
    }

    public function failed(Throwable $exception): void
    {
        AdminNotification::query()
            ->whereKey($this->notificationId)
            ->update([
                'status' => 'failed',
                'error_code' => class_basename($exception),
            ]);

        Log::error('Admin notification email delivery failed.', [
            'notification_id' => $this->notificationId,
            'exception' => class_basename($exception),
        ]);
    }
}
