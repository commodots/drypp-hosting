<?php

namespace App\Services;

use App\Jobs\SendTransactionalEmail;
use App\Models\TransactionalNotification;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class TransactionalNotificationService
{
    public function queue(
        User $user,
        string $eventKey,
        string $eventType,
        string $subject,
        array $lines,
        ?string $actionLabel = null,
        ?string $actionUrl = null,
        array $context = [],
    ): ?TransactionalNotification {
        $subject = Str::limit($subject, 255, '');

        try {
            $notification = TransactionalNotification::query()->firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'user_id' => $user->id,
                    'event_type' => $eventType,
                    'subject' => $subject,
                    'payload' => [
                        'email' => $user->email,
                        'greeting' => 'Hello '.$user->name.',',
                        'lines' => array_values($lines),
                        'action_label' => $actionLabel,
                        'action_url' => $actionUrl,
                        'context' => $context,
                    ],
                    'status' => 'pending',
                ]
            );

            if (! $notification->wasRecentlyCreated) {
                if ($notification->status !== 'failed') {
                    return $notification;
                }

                $notification->update([
                    'event_type' => $eventType,
                    'subject' => $subject,
                    'payload' => [
                        'email' => $user->email,
                        'greeting' => 'Hello '.$user->name.',',
                        'lines' => array_values($lines),
                        'action_label' => $actionLabel,
                        'action_url' => $actionUrl,
                        'context' => $context,
                    ],
                    'status' => 'pending',
                    'last_error_code' => null,
                    'queued_at' => null,
                    'sent_at' => null,
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Transactional email could not be recorded.', [
                'event_key' => $eventKey,
                'event_type' => $eventType,
                'exception' => class_basename($exception),
            ]);

            return null;
        }

        try {
            SendTransactionalEmail::dispatch($notification->id)->afterCommit();
            $notification->update(['queued_at' => now()]);
        } catch (Throwable $exception) {
            $notification->update(['last_error_code' => 'queue_dispatch_failed']);
            Log::error('Transactional email could not be queued.', [
                'notification_id' => $notification->id,
                'event_type' => $eventType,
                'exception' => class_basename($exception),
            ]);
        }

        return $notification->fresh();
    }
}
