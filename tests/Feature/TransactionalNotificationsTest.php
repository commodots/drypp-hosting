<?php

namespace Tests\Feature;

use App\Mail\TransactionalEmail;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Services\TransactionalNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TransactionalNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_transactional_outbox_deduplicates_and_sends_through_the_transactional_mailer(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'customer@example.test']);
        $notifications = app(TransactionalNotificationService::class);

        $first = $notifications->queue(
            $user,
            'payment-confirmed:42',
            'payment_confirmed',
            'Payment confirmed',
            ['Order DRY-42 is paid.'],
            'View My Services',
            route('my-services.index'),
        );
        $duplicate = $notifications->queue(
            $user,
            'payment-confirmed:42',
            'payment_confirmed',
            'Payment confirmed again',
            ['This duplicate must not replace the first notice.'],
        );

        $this->assertSame($first->id, $duplicate->id);
        $this->assertDatabaseCount('transactional_notifications', 1);
        $this->assertSame('sent', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->sent_at);
        Mail::assertSent(TransactionalEmail::class, function (TransactionalEmail $mail) use ($user): bool {
            return $mail->hasTo($user->email)
                && $mail->subject === 'Payment confirmed'
                && str_contains($mail->render(), 'Order DRY-42 is paid.');
        });
    }

    public function test_failed_outbox_notification_can_be_requeued_with_the_same_idempotency_key(): void
    {
        Mail::fake();
        $user = User::factory()->create();
        $notifications = app(TransactionalNotificationService::class);
        $record = $notifications->queue(
            $user,
            'support-ticket:15',
            'support_ticket_update',
            'Ticket received',
            ['Ticket reference: 15'],
        );
        $record->update(['status' => 'failed', 'last_error_code' => 'TransportException']);

        $retried = $notifications->queue(
            $user,
            'support-ticket:15',
            'support_ticket_update',
            'Ticket received',
            ['Ticket reference: 15'],
        );

        $this->assertSame($record->id, $retried->id);
        $this->assertSame('sent', $record->fresh()->status);
    }
}
