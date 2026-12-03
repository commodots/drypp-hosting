<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\TransactionalNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_sees_in_app_messages_regardless_of_email_status_and_only_their_own(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $otherCustomer = User::factory()->create(['role' => 'user']);

        AdminNotification::create([
            'user_id' => $customer->id,
            'recipient_email' => $customer->email,
            'subject' => 'Your service update',
            'body' => 'Your service is ready.',
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        AdminNotification::create([
            'user_id' => $customer->id,
            'recipient_email' => $customer->email,
            'subject' => 'Failed message',
            'body' => 'This message was not delivered.',
            'status' => 'failed',
        ]);
        AdminNotification::create([
            'user_id' => $otherCustomer->id,
            'recipient_email' => $otherCustomer->email,
            'subject' => 'Another customer message',
            'body' => 'Private message.',
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        TransactionalNotification::create([
            'user_id' => $customer->id,
            'event_key' => 'customer-notification-test',
            'event_type' => 'hosting_provisioned',
            'subject' => 'Hosting is ready',
            'payload' => ['lines' => ['Your hosting account is active.']],
            'status' => 'sent',
            'sent_at' => now(),
        ]);
        TransactionalNotification::create([
            'user_id' => $customer->id,
            'event_key' => 'customer-notification-pending-test',
            'event_type' => 'hosting_provisioned',
            'subject' => 'Pending service update',
            'payload' => ['lines' => ['This update has not been sent.']],
            'status' => 'pending',
        ]);
        TransactionalNotification::create([
            'user_id' => $otherCustomer->id,
            'event_key' => 'other-customer-notification-test',
            'event_type' => 'hosting_provisioned',
            'subject' => 'Another customer service update',
            'payload' => ['lines' => ['Private service update.']],
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('href="/notifications"', false)
            ->assertSee('Your service update')
            ->assertSee('Your service is ready.')
            ->assertSee('Failed message')
            ->assertSee('This message was not delivered.')
            ->assertSee('Hosting is ready')
            ->assertSee('Your hosting account is active.')
            ->assertDontSee('Another customer message')
            ->assertDontSee('Private message.')
            ->assertDontSee('Pending service update')
            ->assertDontSee('Another customer service update')
            ->assertDontSee('Private service update.');
    }
}
