<?php

namespace Tests\Feature;

use App\Models\HostingAccount;
use App\Models\HostingManagementActivity;
use App\Models\HostingPackage;
use App\Models\HostingServer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Models\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CpanelManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.verpex.whm_host', 'whm-api.example.test');
        config()->set('services.verpex.whm_username', 'test-reseller');
        config()->set('services.verpex.whm_api_token', 'test-whm-token');
        config()->set('services.support_email', 'support@example.test');
    }

    public function test_owner_can_view_usage_and_cpanel_management_tools(): void
    {
        [$user, $service] = $this->createHostingService();
        Http::fake([
            'https://whm-api.example.test:2087/json-api/uapi_cpanel*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => ['uapi' => [
                    'status' => 1,
                    'data' => [
                        ['id' => 'diskusage', 'count' => '2.4 GB', 'max' => '10 GB', 'percent' => 24],
                        ['id' => 'bandwidthusage', 'count' => '800 MB', 'max' => '100 GB', 'percent' => 0.8],
                    ],
                    'errors' => null,
                ]],
            ]),
        ]);

        $response = $this->actingAs($user)
            ->get(route('my-services.hosting.show', $service))
            ->assertOk()
            ->assertSee('2.4 GB')
            ->assertSee('10 GB')
            ->assertSee('800 MB')
            ->assertSee('Domains and subdomains')
            ->assertSee('Email accounts')
            ->assertSee('MySQL databases')
            ->assertSee('Database users')
            ->assertSee('FTP accounts')
            ->assertSee('File Manager')
            ->assertSee('SSL status and activation')
            ->assertSee('Backups')
            ->assertSee('Password management')
            ->assertSee('Request renewal through support')
            ->assertDontSee('test-whm-token');

        Http::assertSent(function ($request) {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/uapi_cpanel')
                && ($query['cpanel_user'] ?? null) === 'drphase9'
                && ($query['cpanel_module'] ?? null) === 'StatsBar'
                && ($query['cpanel_function'] ?? null) === 'get_stats'
                && ($query['display'] ?? null) === 'bandwidthusage|diskusage'
                && $request->hasHeader('Authorization', 'whm test-reseller:test-whm-token');
        });
    }

    public function test_owner_can_start_short_lived_cpanel_sso_without_persisting_the_session_url(): void
    {
        [$user, $service] = $this->createHostingService();
        Http::fake([
            'https://whm-api.example.test:2087/json-api/create_user_session*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => [
                    'url' => 'https://cpanel.example.test:2083/cpsess1234567890/login/?session=drphase9:temporary-token',
                    'expires' => time() + 900,
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->post(route('my-services.hosting.sso', ['service' => $service, 'feature' => 'email']))
            ->assertRedirect('https://cpanel.example.test:2083/cpsess1234567890/login/?session=drphase9:temporary-token')
            ->assertHeader('Cache-Control', 'max-age=0, no-cache, no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer');

        Http::assertSent(function ($request) {
            $query = $this->queryParameters($request);

            return str_contains($request->url(), '/create_user_session')
                && ($query['service'] ?? null) === 'cpaneld'
                && ($query['user'] ?? null) === 'drphase9'
                && ($query['app'] ?? null) === 'Email_Accounts'
                && ($query['preferred_domain'] ?? null) === 'cpanel.example.test'
                && $request->hasHeader('Authorization', 'whm test-reseller:test-whm-token');
        });

        $activity = HostingManagementActivity::query()->sole();
        $this->assertSame('success', $activity->result);
        $this->assertSame(['feature' => 'email'], $activity->metadata);
        $this->assertStringNotContainsString('temporary-token', json_encode($activity->metadata));
    }

    public function test_customer_cannot_start_a_session_for_another_customers_account(): void
    {
        [, $service] = $this->createHostingService();
        $attacker = User::factory()->create();
        Http::fake();

        $this->actingAs($attacker)
            ->get(route('my-services.hosting.show', $service))
            ->assertNotFound();

        $this->actingAs($attacker)
            ->post(route('my-services.hosting.sso', ['service' => $service, 'feature' => 'email']))
            ->assertNotFound();

        Http::assertNothingSent();
        $this->assertDatabaseCount('hosting_management_activities', 0);
    }

    public function test_untrusted_sso_url_is_not_redirected(): void
    {
        [$user, $service] = $this->createHostingService();
        Http::fake([
            'https://whm-api.example.test:2087/json-api/create_user_session*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => [
                    'url' => 'https://attacker.example.test:2083/cpsess1234567890/login/?session=secret',
                    'expires' => time() + 900,
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->from(route('my-services.hosting.show', $service))
            ->post(route('my-services.hosting.sso', ['service' => $service, 'feature' => 'file-manager']))
            ->assertRedirect(route('my-services.hosting.show', $service))
            ->assertSessionHasErrors('hosting');

        $activity = HostingManagementActivity::query()->sole();
        $this->assertSame('failed', $activity->result);
        $this->assertSame('invalid_response', data_get($activity->metadata, 'error_code'));
        $this->assertStringNotContainsString('secret', json_encode($activity->metadata));
    }

    public function test_expired_sso_session_is_not_redirected(): void
    {
        [$user, $service] = $this->createHostingService();
        Http::fake([
            'https://whm-api.example.test:2087/json-api/create_user_session*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => [
                    'url' => 'https://cpanel.example.test:2083/cpsess1234567890/login/?session=expired-token',
                    'expires' => time() - 10,
                ],
            ]),
        ]);

        $this->actingAs($user)
            ->from(route('my-services.hosting.show', $service))
            ->post(route('my-services.hosting.sso', ['service' => $service, 'feature' => 'file-manager']))
            ->assertRedirect(route('my-services.hosting.show', $service))
            ->assertSessionHasErrors('hosting');

        $activity = HostingManagementActivity::query()->sole();
        $this->assertSame('failed', $activity->result);
        $this->assertSame('invalid_response', data_get($activity->metadata, 'error_code'));
        $this->assertStringNotContainsString('expired-token', json_encode($activity->metadata));
    }

    public function test_reseller_permission_denial_shows_safe_usage_fallback(): void
    {
        [$user, $service] = $this->createHostingService();
        Http::fake([
            'https://whm-api.example.test:2087/json-api/uapi_cpanel*' => Http::response([
                'metadata' => ['result' => 1],
                'data' => ['uapi' => [
                    'status' => 0,
                    'data' => [],
                    'errors' => ['Permission denied'],
                ]],
            ]),
        ]);

        $this->actingAs($user)
            ->get(route('my-services.hosting.show', $service))
            ->assertOk()
            ->assertSee('Usage statistics are temporarily unavailable')
            ->assertDontSee('Permission denied')
            ->assertDontSee('test-whm-token');
    }

    private function createHostingService(): array
    {
        $user = User::factory()->create();
        $package = HostingPackage::create([
            'name' => 'Phase 9 Hosting',
            'slug' => 'phase-9-'.uniqid(),
            'price_ngn' => 30000,
            'is_active' => true,
        ]);
        $server = HostingServer::create([
            'name' => 'Phase 9 cPanel host',
            'provider' => 'verpex',
            'hostname' => 'cpanel.example.test',
            'is_active' => true,
        ]);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'order_number' => 'DRY-PHASE9-'.uniqid(),
            'service_type' => 'hosting',
            'domain_name' => 'phase9.example.test',
            'amount_ngn' => 30000,
            'amount' => 29.99,
            'currency' => 'USD',
            'status' => 'fulfilled',
            'payment_reference' => 'PAY-PHASE9-'.uniqid(),
            'paid_at' => now(),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'hosting',
            'domain_name' => 'phase9.example.test',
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
            'identifier' => $item->domain_name,
            'provider' => 'verpex',
            'status' => 'active',
        ]);
        HostingAccount::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'domain_name' => $item->domain_name,
            'cpanel_username' => 'drphase9',
            'status' => 'active',
            'provisioning_mode' => 'automatic',
        ]);

        return [$user, $service];
    }

    private function queryParameters($request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $parameters);

        return $parameters;
    }
}
