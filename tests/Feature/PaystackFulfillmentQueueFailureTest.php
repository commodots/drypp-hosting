<?php

namespace Tests\Feature;

use App\Jobs\ProvisionHostingAccount;
use App\Models\HostingPackage;
use App\Models\HostingServer;
use App\Models\HostingAccount;
use App\Models\PaymentTransaction;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class PaystackFulfillmentQueueFailureTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_payment_remains_paid_when_hosting_job_dispatch_fails(): void
    {
        config()->set('services.paystack.secret_key', 'test-secret');
        config()->set('services.paystack.currencies', ['USD']);
        Mail::fake();
        $user = User::factory()->create(['email' => 'queue-failure@example.test']);
        $package = HostingPackage::create([
            'name' => 'Standard Hosting',
            'slug' => 'standard-hosting-queue-failure',
            'whm_package_name' => 'standard_whm',
            'price_ngn' => 0,
            'price_usd' => 29.99,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 3,
            'bandwidth_gb' => 30,
            'email_accounts' => 10,
            'addon_domains' => 1,
            'databases' => 2,
            'max_accounts_per_server' => 10,
            'is_active' => true,
        ]);
        $server = HostingServer::create([
            'name' => 'Test server',
            'provider' => 'verpex',
            'max_accounts' => 5,
            'is_active' => true,
        ]);
        $reference = 'DRYPP-QUEUE-DISPATCH-FAIL';
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'order_number' => 'DRY-QUEUE-DISPATCH-FAIL',
            'service_type' => 'hosting',
            'domain_name' => 'queue-failure.example.test',
            'amount_ngn' => 0,
            'amount' => 29.99,
            'currency' => 'USD',
            'status' => 'awaiting_payment',
            'payment_reference' => $reference,
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'hosting',
            'domain_name' => 'queue-failure.example.test',
            'hosting_package_id' => $package->id,
            'hosting_server_id' => $server->id,
            'provider' => 'verpex',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 29.99,
            'line_total' => 29.99,
            'currency' => 'USD',
            'item_metadata' => ['billing_period' => 'yearly'],
        ]);
        Http::fake([
            'https://api.paystack.co/transaction/verify/'.$reference => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 2999,
                    'currency' => 'USD',
                    'reference' => $reference,
                    'customer' => ['email' => $user->email],
                ],
            ]),
        ]);
        Queue::shouldReceive('connection')
            ->atLeast()->once()
            ->andThrow(new RuntimeException('Simulated queue outage.'));

        $this->actingAs($user)
            ->get(route('checkout.callback', ['reference' => $reference]))
            ->assertRedirect(route('my-services.index'));

        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertDatabaseHas('payment_transactions', [
            'service_order_id' => $order->id,
            'reference' => $reference,
            'status' => 'paid',
        ]);
        $account = HostingAccount::query()->where('service_order_item_id', $item->id)->firstOrFail();
        $this->assertSame('provisioning_failed', $account->status);
        $this->assertDatabaseHas('user_services', [
            'service_order_item_id' => $item->id,
            'status' => 'provisioning_failed',
        ]);

        $this->actingAs($user)
            ->get(route('checkout.callback', ['reference' => $reference]))
            ->assertRedirect(route('my-services.index'));

        $this->assertSame(1, HostingAccount::where('service_order_item_id', $item->id)->count());
        $this->assertSame(1, PaymentTransaction::where('reference', $reference)->count());
        Http::assertSentCount(1);

        Queue::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->post(route('admin.provisioning.retry', $account))
            ->assertRedirect();

        Queue::assertPushed(ProvisionHostingAccount::class, fn ($job) => $job->hostingAccountId === $account->id);
        $this->assertSame('pending_provisioning', $account->fresh()->status);
        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame(1, PaymentTransaction::where('reference', $reference)->count());
        Http::assertSentCount(1);
    }
}
