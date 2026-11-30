<?php

namespace Tests\Feature;

use App\Jobs\ProvisionHostingAccount;
use App\Models\HostingAccount;
use App\Models\HostingPackage;
use App\Models\HostingServer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Models\UserService;
use App\Services\Hosting\WhmApiClient;
use App\Services\Hosting\WhmApiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WhmHostingProvisioningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.verpex.whm_host', 'whm.staging.example.test');
        config()->set('services.verpex.whm_username', 'staging-user');
        config()->set('services.verpex.whm_api_token', 'staging-token');
    }

    public function test_verified_hosting_payment_creates_one_pending_account_with_unique_username(): void
    {
        config()->set('services.paystack.secret_key', 'test-paystack-secret');
        config()->set('services.paystack.currencies', ['USD']);
        $user = User::factory()->create(['email' => 'hosting-customer@example.test']);
        [$order, $package, $server, $item] = $this->createPaidHostingOrder($user);
        Http::fake([
            'https://api.paystack.co/transaction/verify/DRYPP-HOSTING-PAID' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 2999,
                    'currency' => 'USD',
                    'reference' => 'DRYPP-HOSTING-PAID',
                    'customer' => ['email' => $user->email],
                ],
            ]),
        ]);
        Queue::fake();
        Mail::fake();

        $this->get(route('checkout.callback', ['reference' => $order->payment_reference]))
            ->assertRedirect(route('my-services.index'));
        $this->get(route('checkout.callback', ['reference' => $order->payment_reference]))
            ->assertRedirect(route('my-services.index'));

        $account = HostingAccount::query()->where('service_order_item_id', $item->id)->firstOrFail();
        $this->assertSame('pending_provisioning', $account->status);
        $this->assertMatchesRegularExpression('/^dr[a-z0-9]{8}$/', $account->cpanel_username);
        $this->assertSame($server->id, $account->hosting_server_id);
        $this->assertSame($package->id, $account->hosting_package_id);
        $this->assertDatabaseHas('user_services', [
            'service_order_item_id' => $item->id,
            'status' => 'pending_provisioning',
        ]);
        Queue::assertPushed(ProvisionHostingAccount::class, 1);
        Http::assertSentCount(1);
    }

    public function test_account_is_created_once_and_provider_data_is_sanitized(): void
    {
        [, $account] = $this->createHostingAccount();
        $createCount = 0;
        $providerHasAccount = false;
        Http::fake(function ($request) use (&$createCount, &$providerHasAccount, $account) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (str_contains($request->url(), '/accountsummary')) {
                if ($providerHasAccount) {
                    return $this->accountSummaryResponse($account->cpanel_username, 'example.test');
                }

                return $this->accountMissingResponse((string) ($query['user'] ?? $query['domain'] ?? ''));
            }
            if (str_contains($request->url(), '/createacct')) {
                $createCount++;
                $providerHasAccount = true;

                return Http::response([
                    'metadata' => ['result' => 1],
                    'data' => [
                        'user' => 'drstable1234',
                        'domain' => 'example.test',
                        'ip' => '192.0.2.10',
                        'password' => 'provider-returned-secret',
                    ],
                ]);
            }

            return Http::response(['metadata' => ['result' => 0, 'reason' => 'Unexpected WHM request']]);
        });
        Mail::fake();

        $job = new ProvisionHostingAccount($account->id);
        $job->handle(app(WhmApiClient::class));
        $job->handle(app(WhmApiClient::class));

        $account->refresh();
        $service = UserService::query()->where('service_order_item_id', $account->service_order_item_id)->firstOrFail();
        $this->assertSame(1, $createCount);
        $this->assertSame('active', $account->status);
        $this->assertSame('drstable1234', $account->cpanel_username);
        $this->assertSame('drstable1234', $account->external_account_id);
        $this->assertNotNull($account->activated_at);
        $this->assertSame(
            $account->activated_at->copy()->addYearNoOverflow()->toDateString(),
            $account->expires_at->toDateString()
        );
        $notification = TransactionalNotification::query()
            ->where('event_key', 'hosting-provisioned:'.$account->id)
            ->firstOrFail();
        $this->assertSame('sent', $notification->status);
        $this->assertContains('cPanel username: drstable1234', $notification->payload['lines']);
        $this->assertStringNotContainsString('provider-returned-secret', json_encode($notification->payload));
        $this->assertSame('192.0.2.10', data_get($account->provider_metadata, 'ip_address'));
        $this->assertArrayNotHasKey('whm_result', $account->provider_metadata);
        $this->assertArrayNotHasKey('password', $account->provider_metadata);
        $this->assertSame('active', $service->status);
        $this->assertSame($account->expires_at->toDateString(), $service->expires_at->toDateString());
        $this->assertSame('fulfilled', $account->orderItem->fresh()->fulfillment_status);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/createacct')
            && $request['pkgname'] === 'standard_whm'
            && $request['username'] === 'drstable1234'
            && ! empty($request['password']));
    }

    public function test_disk_usage_from_whm_account_summary_is_saved_for_my_services(): void
    {
        [, $account] = $this->createHostingAccount();
        Http::fake(function ($request) use ($account) {
            if (str_contains($request->url(), '/accountsummary')) {
                return Http::response([
                    'metadata' => ['result' => 1],
                    'data' => ['acct' => [[
                        'user' => $account->cpanel_username,
                        'domain' => $account->domain_name,
                        'diskused' => '125M',
                        'disklimit' => '1024M',
                    ]]],
                ]);
            }

            return Http::response(['metadata' => ['result' => 0, 'reason' => 'Unexpected WHM request']]);
        });
        Mail::fake();

        (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));

        $this->assertSame('125', data_get($account->fresh()->provider_metadata, 'usage.disk_used_mib'));
        $this->assertSame('1024', data_get($account->fresh()->provider_metadata, 'usage.disk_limit_mib'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/createacct'));
    }

    public function test_authentication_or_permission_errors_never_trigger_account_creation(): void
    {
        [, $account] = $this->createHostingAccount();
        Http::fake(fn () => Http::response(['metadata' => ['result' => 0, 'reason' => 'Access denied']], 403));

        try {
            (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));
            $this->fail('WHM permission errors must stop provisioning.');
        } catch (WhmApiException $exception) {
            $this->assertSame('permission_denied', $exception->category);
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/createacct'));
    }

    public function test_network_error_during_account_lookup_does_not_mean_account_is_absent(): void
    {
        [, $account] = $this->createHostingAccount();
        Http::fake(fn () => throw new ConnectionException('simulated WHM timeout'));

        try {
            (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));
            $this->fail('A lookup timeout must stop account creation.');
        } catch (WhmApiException $exception) {
            $this->assertSame('network_error', $exception->category);
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/createacct'));
    }

    public function test_retry_after_ambiguous_create_reconciles_using_username_before_creating_again(): void
    {
        [, $account] = $this->createHostingAccount();
        $providerHasAccount = false;
        $createCount = 0;
        Http::fake(function ($request) use (&$providerHasAccount, &$createCount) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (str_contains($request->url(), '/accountsummary')) {
                if ($providerHasAccount && isset($query['user'])) {
                    return $this->accountSummaryResponse('drstable1234', 'example.test');
                }

                return $this->accountMissingResponse((string) ($query['user'] ?? $query['domain'] ?? ''));
            }
            if (str_contains($request->url(), '/createacct')) {
                $createCount++;
                $providerHasAccount = true;
                throw new ConnectionException('simulated response lost after create');
            }

            return Http::response(['metadata' => ['result' => 0, 'reason' => 'Unexpected WHM request']]);
        });
        Mail::fake();
        $job = new ProvisionHostingAccount($account->id);

        try {
            $job->handle(app(WhmApiClient::class));
            $this->fail('The simulated create timeout should be reported as uncertain.');
        } catch (WhmApiException $exception) {
            $this->assertSame('network_error', $exception->category);
        }

        $job->handle(app(WhmApiClient::class));

        $this->assertSame(1, $createCount);
        $this->assertSame('active', $account->fresh()->status);
        $this->assertSame('drstable1234', $account->fresh()->external_account_id);
    }

    public function test_domain_conflict_response_is_reconciled_without_another_create_attempt(): void
    {
        [, $account] = $this->createHostingAccount();
        $providerHasAccount = false;
        $createCount = 0;
        Http::fake(function ($request) use (&$providerHasAccount, &$createCount) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (str_contains($request->url(), '/accountsummary')) {
                if ($providerHasAccount && isset($query['domain'])) {
                    return $this->accountSummaryResponse('drstable1234', 'example.test');
                }

                return $this->accountMissingResponse((string) ($query['user'] ?? $query['domain'] ?? ''));
            }
            if (str_contains($request->url(), '/createacct')) {
                $createCount++;
                $providerHasAccount = true;

                return Http::response([
                    'metadata' => ['result' => 0, 'reason' => 'The domain is already configured on this server.'],
                ], 409);
            }

            return Http::response(['metadata' => ['result' => 0, 'reason' => 'Unexpected WHM request']]);
        });
        Mail::fake();

        (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));

        $this->assertSame(1, $createCount);
        $this->assertSame('active', $account->fresh()->status);
        $this->assertTrue((bool) data_get($account->fresh()->provider_metadata, 'reconciled_after_domain_conflict'));
    }

    public function test_manual_reconciliation_that_confirms_absence_does_not_create_an_account(): void
    {
        [, $account] = $this->createHostingAccount(status: 'provisioning_failed');
        Http::fake(function ($request) {
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $this->accountMissingResponse((string) ($query['user'] ?? $query['domain'] ?? ''));
        });

        (new ProvisionHostingAccount($account->id, true))->handle(app(WhmApiClient::class));

        $account->refresh();
        $this->assertSame('provisioning_failed', $account->status);
        $this->assertSame('account_absent_confirmed', data_get($account->provider_metadata, 'reconciliation.result'));
        $this->assertSame('account_not_found', data_get($account->provider_metadata, 'last_error_code'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/createacct'));
    }

    public function test_unmapped_package_and_full_server_capacity_block_whm_creation(): void
    {
        [, $account] = $this->createHostingAccount();
        $account->package->update(['whm_package_name' => null]);
        Http::fake();

        try {
            (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));
            $this->fail('An unmapped package must not be sent to WHM.');
        } catch (WhmApiException $exception) {
            $this->assertSame('package_unavailable', $exception->category);
        }
        Http::assertNothingSent();

        $account->package->update(['whm_package_name' => 'standard_whm']);
        $account->server->update(['max_accounts' => 0]);
        try {
            (new ProvisionHostingAccount($account->id))->handle(app(WhmApiClient::class));
            $this->fail('An over-capacity server must not provision.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('capacity', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    private function createPaidHostingOrder(User $user): array
    {
        $package = HostingPackage::create([
            'name' => 'Standard Hosting',
            'slug' => 'standard-hosting-test',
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
        $server = HostingServer::create(['name' => 'Verpex Staging', 'provider' => 'verpex', 'max_accounts' => 10]);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'order_number' => 'DRY-WHM-PAID-'.uniqid(),
            'service_type' => 'hosting',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 29.99,
            'currency' => 'USD',
            'status' => 'awaiting_payment',
            'payment_reference' => 'DRYPP-HOSTING-PAID',
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'hosting',
            'domain_name' => 'example.test',
            'hosting_package_id' => $package->id,
            'hosting_server_id' => $server->id,
            'provider' => 'verpex',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 29.99,
            'line_total' => 29.99,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'awaiting_payment',
        ]);

        return [$order, $package, $server, $item];
    }

    private function createHostingAccount(string $status = 'pending_provisioning'): array
    {
        $user = User::factory()->create(['email' => 'whm-customer@example.test']);
        [$order, $package, $server, $item] = $this->createPaidHostingOrder($user);
        $order->update(['status' => 'processing', 'paid_at' => now()]);
        $item->setFulfillmentStatus('provisioning');
        $service = UserService::create([
            'user_id' => $user->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'hosting',
            'name' => $package->name,
            'identifier' => 'example.test',
            'provider' => 'verpex',
            'status' => 'pending_provisioning',
        ]);
        $account = HostingAccount::create([
            'user_id' => $user->id,
            'hosting_server_id' => $server->id,
            'hosting_package_id' => $package->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'domain_name' => 'example.test',
            'cpanel_username' => 'drstable1234',
            'status' => $status,
            'provisioning_mode' => 'automatic',
        ]);

        return [$order, $account, $service, $package, $server, $item];
    }

    private function accountSummaryResponse(string $username, string $domain)
    {
        return Http::response([
            'metadata' => ['result' => 1],
            'data' => ['acct' => [['user' => $username, 'domain' => $domain, 'ip' => '192.0.2.10']]],
        ]);
    }

    private function accountMissingResponse(string $identity)
    {
        return Http::response([
            'metadata' => ['result' => 0, 'reason' => "The system could not find a user or account for {$identity}."],
        ]);
    }
}
