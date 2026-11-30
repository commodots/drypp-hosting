<?php

namespace Tests\Feature;

use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\HostingAccount;
use App\Models\HostingPackage;
use App\Models\HostingServer;
use App\Models\PaymentTransaction;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Models\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MyServicesPortalTest extends TestCase
{
    use RefreshDatabase;

    public function test_my_services_shows_individual_domain_and_hosting_details_and_history(): void
    {
        config()->set('services.support_email', 'support@example.test');
        $user = User::factory()->create();
        [$domainService, $registration] = $this->createDomainService($user);
        $this->createRenewal($user, $registration);
        $this->createHostingService($user);

        $this->actingAs($user)
            ->get(route('my-services.index'))
            ->assertOk()
            ->assertSee('example.test')
            ->assertSee('Registered')
            ->assertSee('PORKBUN')
            ->assertSee('Hosting details')
            ->assertSee('Standard Hosting')
            ->assertSee('drhosting01')
            ->assertSee('Primary server')
            ->assertSee('125 MiB used')
            ->assertSee('Not reported by WHM')
            ->assertSee($domainService->order->order_number)
            ->assertSee($domainService->order->payment_reference)
            ->assertSee('PAY-DOMAIN-RENEWAL')
            ->assertSee('Renewal transactions')
            ->assertSee('Request renewal through support');
    }

    public function test_my_services_lists_only_the_authenticated_customers_services(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->createDomainService($owner, 'owner.example.test', 'OWN-ORDER');
        $this->createDomainService($otherUser, 'private.example.test', 'PRIVATE-ORDER');

        $this->actingAs($owner)
            ->get(route('my-services.index'))
            ->assertOk()
            ->assertSee('owner.example.test')
            ->assertDontSee('private.example.test')
            ->assertDontSee('PRIVATE-ORDER');
    }

    public function test_hosting_management_is_owner_scoped_and_exposes_sso_tools(): void
    {
        [$user, $service] = $this->createHostingService();
        $otherUser = User::factory()->create();
        config()->set('services.verpex.whm_host', 'whm.primary.example.test');
        config()->set('services.verpex.whm_username', 'test-reseller');
        config()->set('services.verpex.whm_api_token', 'test-token');
        Http::fake([
            'https://whm.primary.example.test:2087/json-api/uapi_cpanel*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => ['uapi' => ['status' => 1, 'data' => []]],
            ]),
        ]);

        $this->actingAs($otherUser)
            ->get(route('my-services.hosting.show', $service))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('my-services.hosting.show', $service))
            ->assertOk()
            ->assertSee('Open in cPanel')
            ->assertSee('File Manager')
            ->assertSee('drhosting01');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), ':2083'));
    }

    private function createDomainService(
        User $user,
        string $domain = 'example.test',
        string $orderNumber = 'DRY-DOMAIN-ORDER'
    ): array {
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => $orderNumber,
            'service_type' => 'marketplace',
            'domain_name' => $domain,
            'amount_ngn' => 0,
            'amount' => 18.00,
            'currency' => 'USD',
            'status' => 'fulfilled',
            'payment_reference' => 'PAY-'.$orderNumber,
            'paid_at' => now()->subDays(30),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_registration',
            'domain_name' => $domain,
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 18,
            'line_total' => 18,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'fulfilled',
        ]);
        $service = UserService::create([
            'user_id' => $user->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'domain',
            'name' => $domain,
            'identifier' => $domain,
            'provider' => 'porkbun',
            'status' => 'active',
            'started_at' => now()->subDays(30),
            'expires_at' => now()->addYear(),
        ]);
        $registration = DomainRegistration::create([
            'service_order_item_id' => $item->id,
            'user_id' => $user->id,
            'status' => 'registered',
            'registered_at' => now()->subDays(30),
            'expires_at' => now()->addYear(),
        ]);
        PaymentTransaction::create([
            'service_order_id' => $order->id,
            'reference' => 'PAY-'.$orderNumber,
            'amount_minor' => 1800,
            'currency' => 'USD',
            'status' => 'verified',
            'provider_status' => 'success',
            'verified_at' => now()->subDays(30),
        ]);

        return [$service, $registration];
    }

    private function createRenewal(User $user, DomainRegistration $registration): void
    {
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-DOMAIN-RENEWAL',
            'service_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 25.00,
            'currency' => 'USD',
            'status' => 'fulfilled',
            'payment_reference' => 'PAY-DOMAIN-RENEWAL',
            'paid_at' => now()->subDays(2),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 25,
            'line_total' => 25,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'fulfilled',
        ]);
        DomainRenewal::create([
            'service_order_item_id' => $item->id,
            'domain_registration_id' => $registration->id,
            'user_id' => $user->id,
            'status' => 'completed',
            'old_expires_at' => now()->addYear(),
            'new_expires_at' => now()->addYears(2),
        ]);
        PaymentTransaction::create([
            'service_order_id' => $order->id,
            'reference' => 'PAY-DOMAIN-RENEWAL',
            'amount_minor' => 2500,
            'currency' => 'USD',
            'status' => 'verified',
            'provider_status' => 'success',
            'verified_at' => now()->subDays(2),
        ]);
    }

    private function createHostingService(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $package = HostingPackage::create([
            'name' => 'Standard Hosting',
            'slug' => 'standard-hosting-'.uniqid(),
            'price_ngn' => 30000,
            'is_active' => true,
        ]);
        $server = HostingServer::create([
            'name' => 'Primary server',
            'provider' => 'verpex',
            'hostname' => 'whm.primary.example.test',
            'is_active' => true,
        ]);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'order_number' => 'DRY-HOSTING-ORDER-'.uniqid(),
            'service_type' => 'hosting',
            'domain_name' => 'hosting.example.test',
            'amount_ngn' => 30000,
            'amount' => 29.99,
            'currency' => 'USD',
            'status' => 'fulfilled',
            'payment_reference' => 'PAY-HOSTING-ORIGINAL',
            'paid_at' => now()->subDays(20),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'hosting',
            'domain_name' => 'hosting.example.test',
            'hosting_package_id' => $package->id,
            'hosting_server_id' => $server->id,
            'provider' => 'verpex',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 29.99,
            'line_total' => 29.99,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'fulfilled',
        ]);
        $service = UserService::create([
            'user_id' => $user->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'hosting',
            'name' => $package->name,
            'identifier' => 'hosting.example.test',
            'provider' => 'verpex',
            'status' => 'active',
            'expires_at' => now()->addYear(),
        ]);
        HostingAccount::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'domain_name' => 'hosting.example.test',
            'cpanel_username' => 'drhosting01',
            'status' => 'active',
            'provisioning_mode' => 'automatic',
            'expires_at' => now()->addYear(),
            'provider_metadata' => ['usage' => ['disk_used_mib' => '125', 'disk_limit_mib' => '1024']],
        ]);
        PaymentTransaction::create([
            'service_order_id' => $order->id,
            'reference' => 'PAY-HOSTING-ORIGINAL',
            'amount_minor' => 2999,
            'currency' => 'USD',
            'status' => 'verified',
            'provider_status' => 'success',
            'verified_at' => now()->subDays(20),
        ]);

        return [$user, $service];
    }
}
