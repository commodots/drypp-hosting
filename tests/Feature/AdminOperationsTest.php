<?php

namespace Tests\Feature;

use App\Models\AdminActivity;
use App\Models\AdminNotification;
use App\Models\AdminRefundRequest;
use App\Models\AdminSupportNote;
use App\Models\AdminSupportTicket;
use App\Models\DomainRegistration;
use App\Models\HostingAccount;
use App\Models\HostingServer;
use App\Models\PaymentTransaction;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Models\UserService;
use App\Jobs\SendAdminNotificationEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_search_customer_and_open_complete_order_details(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['email' => 'phase11-customer@example.test']);
        $order = $this->createOrder($customer);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'phase11.example.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'unit_price' => 12,
            'line_total' => 12,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'pending_registration',
        ]);
        DomainRegistration::create([
            'service_order_item_id' => $item->id,
            'user_id' => $customer->id,
            'status' => 'unknown',
            'last_error_code' => 'registrar_lookup_uncertain',
            'last_error_message' => 'Registrar state needs a read-only reconciliation.',
        ]);
        PaymentTransaction::create([
            'service_order_id' => $order->id,
            'reference' => 'PAYSTACK-PHASE11-REF',
            'amount_minor' => 1200,
            'currency' => 'USD',
            'status' => 'verified',
            'provider_status' => 'success',
            'verified_at' => now(),
        ]);
        UserService::create([
            'user_id' => $customer->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'domain',
            'name' => 'phase11.example.test',
            'identifier' => 'phase11.example.test',
            'provider' => 'porkbun',
            'status' => 'pending_registration',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.customers.index', ['q' => $customer->email]))
            ->assertOk()
            ->assertSee($customer->email);

        $this->actingAs($admin)
            ->get(route('admin.orders.index', ['q' => 'PAYSTACK-PHASE11-REF']))
            ->assertOk()
            ->assertSee($order->order_number)
            ->assertSee('phase11.example.test');

        $this->actingAs($admin)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('PAYSTACK-PHASE11-REF')
            ->assertSee('Pending registration')
            ->assertSee('Individual service fulfilment');

        $this->actingAs($admin)
            ->get(route('admin.domains.index', ['q' => 'phase11.example.test']))
            ->assertOk()
            ->assertSee('Registrar registration records')
            ->assertSee('registrar_lookup_uncertain')
            ->assertSee('Reconcile');
    }

    public function test_support_ticket_notes_and_status_changes_are_logged(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['email' => 'ticket-customer@example.test']);
        $order = $this->createOrder($customer);

        $this->actingAs($admin)
            ->post(route('admin.support.tickets.store'), [
                'customer_email' => $customer->email,
                'order_reference' => $order->order_number,
                'subject' => 'Domain setup question',
                'description' => 'Customer needs help with nameservers.',
            ])
            ->assertRedirect();
        $ticket = AdminSupportTicket::firstOrFail();
        $this->assertSame('Customer needs help with nameservers.', $ticket->description);

        $this->actingAs($admin)
            ->post(route('admin.support.tickets.notes.store', $ticket), ['body' => 'Checked the nameserver change.'])
            ->assertRedirect();
        $this->actingAs($admin)
            ->patch(route('admin.support.tickets.status', $ticket), ['status' => 'in_progress'])
            ->assertRedirect();

        $this->assertSame('in_progress', $ticket->fresh()->status);
        $this->assertSame('Checked the nameserver change.', AdminSupportNote::firstOrFail()->body);
        $this->assertSame(3, AdminActivity::count());
        $this->assertSame(2, TransactionalNotification::where('event_type', 'support_ticket_update')->count());
        $this->assertSame(2, TransactionalNotification::where('status', 'sent')->count());
        $this->actingAs($admin)->get(route('admin.support.index'))
            ->assertOk()
            ->assertSee('Domain setup question')
            ->assertSee('Checked the nameserver change.');
    }

    public function test_refund_request_is_only_recorded_for_verified_paid_orders_and_cannot_exceed_paid_amount(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $order = $this->createOrder($customer, [
            'status' => 'paid',
            'paid_at' => now(),
            'amount' => 30,
            'currency' => 'USD',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.orders.refunds.store', $order), [
                'amount' => 10,
                'reason' => 'Customer requested cancellation.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');
        $refund = AdminRefundRequest::firstOrFail();
        $this->assertSame(1000, $refund->amount_minor);
        $this->assertSame('pending', $refund->status);
        $this->assertSame('Customer requested cancellation.', $refund->reason);

        $this->actingAs($admin)
            ->patch(route('admin.refunds.review', $refund), [
                'status' => 'approved',
                'resolution_note' => 'Approved for manual Paystack processing.',
            ])
            ->assertRedirect();
        $this->assertSame('approved', $refund->fresh()->status);

        $this->actingAs($admin)
            ->patch(route('admin.refunds.review', $refund), [
                'status' => 'processed',
                'resolution_note' => 'Refund sent.',
            ])
            ->assertSessionHasErrors('provider_reference');
        $this->actingAs($admin)
            ->post(route('admin.orders.refunds.store', $order), [
                'amount' => 31,
                'reason' => 'Over the total.',
            ])
            ->assertSessionHasErrors('amount');
        $this->assertSame(1, AdminRefundRequest::count());

        $this->actingAs($admin)
            ->patch(route('admin.refunds.review', $refund), [
                'status' => 'processed',
                'provider_reference' => 'PAYSTACK-REFUND-123',
                'resolution_note' => 'Refund completed in Paystack.',
            ])
            ->assertRedirect();
        $this->assertSame('processed', $refund->fresh()->status);
        $this->assertSame('PAYSTACK-REFUND-123', $refund->fresh()->provider_reference);

        $unpaid = $this->createOrder($customer, ['status' => 'awaiting_payment']);
        $this->actingAs($admin)
            ->post(route('admin.orders.refunds.store', $unpaid), [
                'reason' => 'Unpaid order.',
            ])
            ->assertStatus(409);
    }

    public function test_admin_notification_is_sent_and_recorded(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create(['email' => 'notice-customer@example.test']);
        Queue::fake();

        $this->actingAs($admin)
            ->post(route('admin.notifications.store'), [
                'customer_email' => $customer->email,
                'subject' => 'Domain status update',
                'body' => 'Your domain is active.',
            ])
            ->assertRedirect()
            ->assertSessionHas('status', 'In-app message delivered; email copy queued.');

        $notification = AdminNotification::firstOrFail();
        $this->assertSame('queued', $notification->status);
        $this->assertSame($customer->email, $notification->recipient_email);
        $this->assertSame('Your domain is active.', $notification->body);
        Queue::assertPushed(SendAdminNotificationEmail::class, fn (SendAdminNotificationEmail $job): bool => $job->notificationId === $notification->id);
        $this->assertDatabaseHas('admin_activities', [
            'action' => 'notification.sent',
            'result' => 'success',
        ]);

        $this->actingAs($customer)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('Domain status update')
            ->assertSee('Your domain is active.');
    }

    public function test_admin_notification_email_job_updates_delivery_status(): void
    {
        $customer = User::factory()->create(['role' => 'user']);
        $notification = AdminNotification::create([
            'user_id' => $customer->id,
            'recipient_email' => $customer->email,
            'subject' => 'Domain status update',
            'body' => 'Your domain is active.',
            'status' => 'queued',
        ]);
        \Illuminate\Support\Facades\Mail::shouldReceive('raw')
            ->once()
            ->withArgs(fn (string $body): bool => str_contains($body, 'Your domain is active'))
            ->andReturnNull();

        (new SendAdminNotificationEmail($notification->id))->handle();

        $this->assertSame('sent', $notification->fresh()->status);
        $this->assertNotNull($notification->fresh()->sent_at);
    }

    public function test_hosting_suspend_and_unsuspend_update_provider_and_service_with_audit_records(): void
    {
        config()->set('services.verpex.whm_host', 'whm.staging.example.test');
        config()->set('services.verpex.whm_username', 'staging-user');
        config()->set('services.verpex.whm_api_token', 'staging-token');
        Http::fake(fn () => Http::response(['metadata' => ['result' => 1], 'data' => []]));

        $admin = User::factory()->create(['role' => 'admin']);
        $customer = User::factory()->create();
        $server = HostingServer::create([
            'name' => 'Verpex Staging',
            'provider' => 'verpex',
            'max_accounts' => 10,
        ]);
        $order = $this->createOrder($customer, ['status' => 'paid', 'paid_at' => now()]);
        $account = HostingAccount::create([
            'user_id' => $customer->id,
            'hosting_server_id' => $server->id,
            'service_order_id' => $order->id,
            'domain_name' => 'suspend.example.test',
            'cpanel_username' => 'drtestuser',
            'status' => 'active',
        ]);
        $service = UserService::create([
            'user_id' => $customer->id,
            'service_order_id' => $order->id,
            'service_type' => 'hosting',
            'name' => 'Hosting',
            'identifier' => $account->domain_name,
            'provider' => 'verpex',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.hosting.accounts.suspend', $account))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertSame('suspended', $account->fresh()->status);
        $this->assertSame('suspended', $service->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.hosting.accounts.unsuspend', $account))
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertSame('active', $account->fresh()->status);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame(2, AdminActivity::where('subject_type', 'hosting_account')->count());
        Http::assertSentCount(2);
    }

    private function createOrder(User $customer, array $attributes = []): ServiceOrder
    {
        static $counter = 0;
        $counter++;

        return ServiceOrder::create(array_merge([
            'user_id' => $customer->id,
            'order_number' => 'DRY-ADMIN-'.str_pad((string) $counter, 4, '0', STR_PAD_LEFT),
            'service_type' => 'domain_registration',
            'domain_name' => 'admin-'.$counter.'.example.test',
            'amount_ngn' => 0,
            'amount' => 12,
            'currency' => 'USD',
            'status' => 'awaiting_payment',
            'payment_reference' => 'ADMIN-REF-'.$counter,
            'metadata' => [],
        ], $attributes));
    }
}
