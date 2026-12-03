<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\HostingPackage;
use App\Models\HostingServer;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\TransactionalNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MarketplaceCartTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cart_merges_on_login_and_creates_one_multi_item_order_at_server_prices(): void
    {
        Mail::fake();
        config()->set('services.paystack.currencies', ['USD', 'NGN']);
        config()->set('services.porkbun.sandbox', false);
        Http::fake([
            'https://api.porkbun.com/api/json/v3/domain/checkDomain/*' => Http::response([
                'status' => 'SUCCESS',
                'response' => ['avail' => 'yes', 'price' => 10],
            ]),
            'https://api.porkbun.com/api/json/v3/pricing/get' => Http::response([
                'status' => 'SUCCESS',
                'pricing' => ['com' => ['registration' => ['price' => 10]]],
            ]),
        ]);

        $package = HostingPackage::create([
            'name' => 'Standard',
            'slug' => 'standard-hosting-cart-test',
            'whm_package_name' => 'standard_whm',
            'description' => 'Standard hosting',
            'price_ngn' => 45000,
            'price_usd' => 30,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 3,
            'bandwidth_gb' => 30,
            'email_accounts' => 10,
            'addon_domains' => 1,
            'databases' => 2,
            'max_accounts_per_server' => 10,
            'is_active' => true,
        ]);
        HostingServer::create(['name' => 'Shared 01', 'max_accounts' => 10]);

        $this->post(route('cart.domains.store'), ['domain' => 'first.test', 'price' => 0.01])
            ->assertRedirect(route('cart.index'));
        $this->post(route('cart.domains.store'), ['domain' => 'second.test'])
            ->assertRedirect(route('cart.index'));

        $this->patch(route('cart.currency'), ['currency' => 'NGN'])->assertRedirect();
        $guestCart = Cart::query()->whereNull('user_id')->where('status', 'active')->firstOrFail();
        $this->assertSame('NGN', $guestCart->currency);
        $this->assertSame('21000.00', number_format((float) $guestCart->items()->first()->unit_price, 2, '.', ''));
        $this->assertSame(1500.0, (float) data_get($guestCart->items()->first()->price_metadata, 'exchange_rate'));

        $this->patch(route('cart.currency'), ['currency' => 'USD'])->assertRedirect();
        $guestCart = Cart::query()->whereNull('user_id')->where('status', 'active')->firstOrFail();
        $this->assertSame(64, strlen($guestCart->token));
        $this->assertSame(2, $guestCart->items()->where('item_type', 'domain_registration')->count());
        $this->assertSame('14.00', number_format((float) $guestCart->items()->first()->unit_price, 2, '.', ''));

        $customer = User::factory()->create(['password' => 'password']);
        $this->post(route('login'), ['email' => $customer->email, 'password' => 'password'])
            ->assertRedirect(route('cart.index'));
        $this->get(route('cart.index'))
            ->assertOk()
            ->assertSee('data-loading-text="Adding hosting..."', false)
            ->assertSee('data-loading-text="Updating..."', false)
            ->assertSee('data-loading-text="Preparing checkout..."', false);

        $userCart = Cart::query()->where('user_id', $customer->id)->where('status', 'active')->firstOrFail();
        $this->assertSame(2, $userCart->items()->where('item_type', 'domain_registration')->count());
        $firstDomain = $userCart->items()->where('item_type', 'domain_registration')
            ->where('domain_name', 'first.test')->firstOrFail();

        $this->post(route('cart.hosting.store'), [
            'domain_item_id' => $firstDomain->id,
            'hosting_package_id' => $package->id,
        ])->assertRedirect(route('cart.index'));

        $this->post(route('cart.checkout'))
            ->assertRedirect(route('checkout.show', ServiceOrder::query()->firstOrFail()));

        $order = ServiceOrder::query()->firstOrFail();
        $this->get(route('checkout.show', $order))
            ->assertOk()
            ->assertSee('admin-frame', false)
            ->assertSee('Payment summary')
            ->assertSee('data-loading-text="Opening Paystack..."', false);
        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame('USD', $order->currency);
        $this->assertSame('58.00', number_format((float) $order->amount, 2, '.', ''));
        $this->assertSame(3, $order->items()->count());
        $this->assertSame(2, $order->items()->where('item_type', 'domain_registration')->count());
        $this->assertDatabaseHas('transactional_notifications', [
            'event_key' => 'order-created:'.$order->id,
            'event_type' => 'order_created',
            'status' => 'sent',
        ]);

        $hostingItem = $order->items()->where('item_type', 'hosting')->firstOrFail();
        $domainOrderItem = $order->items()->where('item_type', 'domain_registration')->firstOrFail();
        $this->assertSame($domainOrderItem->id, $hostingItem->parent_item_id);
        $this->assertSame('first.test', $hostingItem->domain_name);
        $this->assertNotNull($hostingItem->hosting_server_id);
        $this->assertSame('USD', data_get($hostingItem->item_metadata, 'base_currency'));
        $this->assertSame('checkout_pending', $userCart->fresh()->status);
        $this->assertSame($order->id, $userCart->fresh()->service_order_id);
    }

    public function test_removing_a_domain_removes_its_attached_hosting_item(): void
    {
        $customer = User::factory()->create();
        $cart = Cart::create([
            'user_id' => $customer->id,
            'token' => str_repeat('t', 64),
            'currency' => 'USD',
            'status' => 'active',
        ]);
        $domain = CartItem::create([
            'cart_id' => $cart->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'example.test',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'price_metadata' => ['base_price_usd' => 14, 'base_currency' => 'USD'],
        ]);
        $package = HostingPackage::create([
            'name' => 'Standard',
            'slug' => 'standard-hosting-removal-test',
            'whm_package_name' => 'standard_whm',
            'price_ngn' => 45000,
            'price_usd' => 30,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 3,
            'bandwidth_gb' => 30,
            'email_accounts' => 10,
            'addon_domains' => 1,
            'databases' => 2,
            'max_accounts_per_server' => 10,
            'is_active' => true,
        ]);
        $hosting = CartItem::create([
            'cart_id' => $cart->id,
            'item_type' => 'hosting',
            'domain_name' => 'example.test',
            'hosting_package_id' => $package->id,
            'parent_item_id' => $domain->id,
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 30,
            'line_total' => 30,
            'currency' => 'USD',
            'price_metadata' => ['base_price_usd' => 30, 'base_currency' => 'USD'],
        ]);

        $this->actingAs($customer)->withSession(['drypp_cart_token' => $cart->token])
            ->delete(route('cart.items.destroy', $domain))
            ->assertRedirect();

        $this->assertDatabaseMissing('cart_items', ['id' => $domain->id]);
        $this->assertDatabaseMissing('cart_items', ['id' => $hosting->id]);
    }

    public function test_removing_standalone_hosting_keeps_the_domain_item(): void
    {
        $customer = User::factory()->create();
        $cart = Cart::create([
            'user_id' => $customer->id,
            'token' => str_repeat('h', 64),
            'currency' => 'USD',
            'status' => 'active',
        ]);
        $domain = CartItem::create([
            'cart_id' => $cart->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'existing.example.test',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'price_metadata' => ['base_price_usd' => 14, 'base_currency' => 'USD'],
        ]);
        $package = HostingPackage::create([
            'name' => 'Standard',
            'slug' => 'standard-hosting-standalone-removal',
            'whm_package_name' => 'standard_whm',
            'price_ngn' => 45000,
            'price_usd' => 30,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 3,
            'bandwidth_gb' => 30,
            'email_accounts' => 10,
            'addon_domains' => 1,
            'databases' => 2,
            'max_accounts_per_server' => 10,
            'is_active' => true,
        ]);
        $hosting = CartItem::create([
            'cart_id' => $cart->id,
            'item_type' => 'hosting',
            'domain_name' => 'existing.example.test',
            'hosting_package_id' => $package->id,
            'parent_item_id' => null,
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 30,
            'line_total' => 30,
            'currency' => 'USD',
            'price_metadata' => ['base_price_usd' => 30, 'base_currency' => 'USD'],
        ]);

        $this->actingAs($customer)->withSession(['drypp_cart_token' => $cart->token])
            ->delete(route('cart.items.destroy', $hosting))
            ->assertRedirect();

        $this->assertDatabaseHas('cart_items', ['id' => $domain->id]);
        $this->assertDatabaseMissing('cart_items', ['id' => $hosting->id]);
    }

    public function test_cart_explains_when_no_active_whm_mapped_hosting_packages_are_available(): void
    {
        $customer = User::factory()->create();
        $cart = Cart::create([
            'user_id' => $customer->id,
            'token' => str_repeat('m', 64),
            'currency' => 'USD',
            'status' => 'active',
        ]);
        CartItem::create([
            'cart_id' => $cart->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'mapped-package-needed.com',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'price_metadata' => ['base_price_usd' => 14, 'base_currency' => 'USD'],
        ]);
        HostingPackage::create([
            'name' => 'Unmapped Hosting',
            'slug' => 'unmapped-hosting-cart-notice',
            'whm_package_name' => null,
            'price_ngn' => 0,
            'price_usd' => 30,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 3,
            'bandwidth_gb' => 30,
            'email_accounts' => 10,
            'addon_domains' => 1,
            'databases' => 2,
            'max_accounts_per_server' => 10,
            'is_active' => false,
        ]);

        $this->actingAs($customer)->withSession(['drypp_cart_token' => $cart->token])
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('no active packages with a WHM package mapping')
            ->assertSee('exact Verpex WHM package name')
            ->assertSee('Add hosting')
            ->assertSee('disabled', false);
    }

    public function test_domain_only_and_hosting_only_orders_use_server_prices_and_order_ownership(): void
    {
        Mail::fake();
        config()->set('services.paystack.currencies', ['USD']);
        config()->set('services.porkbun.sandbox', false);
        Http::fake([
            'https://api.porkbun.com/api/json/v3/domain/checkDomain/*' => Http::response([
                'status' => 'SUCCESS',
                'response' => ['avail' => 'yes', 'price' => 10],
            ]),
            'https://api.porkbun.com/api/json/v3/pricing/get' => Http::response([
                'status' => 'SUCCESS',
                'pricing' => ['com' => ['registration' => ['price' => 10]]],
            ]),
        ]);

        $domainCustomer = User::factory()->create();
        $this->actingAs($domainCustomer)
            ->post(route('cart.domains.store'), ['domain' => 'solo-domain.com', 'price' => 0.01])
            ->assertRedirect(route('cart.index'));
        $this->actingAs($domainCustomer)->post(route('cart.checkout'))->assertRedirect();

        $domainOrder = ServiceOrder::query()->where('user_id', $domainCustomer->id)->firstOrFail();
        $this->assertSame(1, $domainOrder->items()->count());
        $this->assertSame('domain_registration', $domainOrder->items()->firstOrFail()->item_type);
        $this->assertSame('14.00', number_format((float) $domainOrder->amount, 2, '.', ''));
        $this->actingAs(User::factory()->create())
            ->get(route('checkout.show', $domainOrder))
            ->assertForbidden();

        $package = HostingPackage::create([
            'name' => 'Business',
            'slug' => 'business-hosting-standalone-checkout',
            'whm_package_name' => 'business_whm',
            'price_ngn' => 75000,
            'price_usd' => 50,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 6,
            'bandwidth_gb' => 60,
            'email_accounts' => 20,
            'addon_domains' => 2,
            'databases' => 4,
            'max_accounts_per_server' => 10,
            'is_active' => true,
        ]);
        HostingServer::create(['name' => 'Shared hosting only', 'max_accounts' => 10]);
        $hostingCustomer = User::factory()->create();
        $this->actingAs($hostingCustomer)
            ->post(route('cart.hosting.store'), [
                'hosting_package_id' => $package->id,
                'domain' => 'existing-domain.net',
            ])
            ->assertRedirect(route('cart.index'));
        $this->actingAs($hostingCustomer)->post(route('cart.checkout'))->assertRedirect();

        $hostingOrder = ServiceOrder::query()->where('user_id', $hostingCustomer->id)->firstOrFail();
        $hostingItem = $hostingOrder->items()->firstOrFail();
        $this->assertSame(1, $hostingOrder->items()->count());
        $this->assertSame('hosting', $hostingItem->item_type);
        $this->assertNull($hostingItem->parent_item_id);
        $this->assertSame('existing-domain.net', $hostingItem->domain_name);
        $this->assertSame('50.00', number_format((float) $hostingOrder->amount, 2, '.', ''));
    }

    public function test_invalid_and_taken_domains_are_rejected_without_cart_mutation(): void
    {
        config()->set('services.porkbun.sandbox', false);
        Http::fake([
            'https://api.porkbun.com/api/json/v3/domain/checkDomain/*' => Http::response([
                'status' => 'SUCCESS',
                'response' => ['avail' => 'no', 'price' => 10],
            ]),
        ]);
        $customer = User::factory()->create();

        $this->actingAs($customer)
            ->post(route('cart.domains.store'), ['domain' => 'not..valid'])
            ->assertSessionHasErrors('domain');
        Http::assertNothingSent();

        $this->actingAs($customer)
            ->post(route('cart.domains.store'), ['domain' => 'taken.com'])
            ->assertSessionHasErrors('cart');

        $this->assertSame(0, Cart::query()->where('user_id', $customer->id)->firstOrFail()->items()->count());
    }

    public function test_sandbox_domain_can_be_added_and_checked_out_with_mocked_test_payment(): void
    {
        Mail::fake();
        config()->set('services.porkbun.sandbox', true);
        config()->set('services.porkbun.api_key', 'pk1_sb_test-key');
        config()->set('services.porkbun.secret_key', 'sandbox-test-secret');
        config()->set('services.paystack.secret_key', 'sk_test_mock-key');
        config()->set('services.paystack.currencies', ['USD']);
        $customer = User::factory()->create(['email' => 'sandbox-buyer@example.test']);
        Http::fake([
            'https://api.porkbun.com/api/json/v3/domain/checkDomain/*' => Http::response([
                'status' => 'SUCCESS',
                'response' => ['avail' => 'yes', 'price' => 10],
            ]),
            'https://api.porkbun.com/api/json/v3/pricing/get' => Http::response([
                'status' => 'SUCCESS',
                'pricing' => ['com' => ['registration' => ['price' => 10]]],
            ]),
            'https://api.paystack.co/transaction/initialize' => function ($request) {
                return Http::response([
                    'status' => true,
                    'data' => [
                        'authorization_url' => 'https://checkout.paystack.com/sandbox-checkout',
                        'access_code' => 'sandbox-access-code',
                        'reference' => $request['reference'],
                    ],
                ]);
            },
            'https://api.paystack.co/transaction/verify/*' => function ($request) use ($customer) {
                $reference = basename(parse_url($request->url(), PHP_URL_PATH));

                return Http::response([
                    'status' => true,
                    'data' => [
                        'status' => 'success',
                        'amount' => 1400,
                        'currency' => 'USD',
                        'reference' => $reference,
                        'customer' => ['email' => $customer->email],
                        'gateway_response' => 'Successful',
                        'paid_at' => now()->toIso8601String(),
                    ],
                ]);
            },
        ]);

        $this->get(route('domains.search', ['domain' => 'sandbox-example.com']))
            ->assertOk()
            ->assertSee('Porkbun sandbox · test registration only')
            ->assertSee('Add test domain to cart')
            ->assertSee('data-loading-text="Checking..."', false)
            ->assertDontSee('cannot be ordered');

        $this->actingAs($customer)
            ->post(route('cart.domains.store'), ['domain' => 'sandbox-example.com'])
            ->assertRedirect(route('cart.index'));

        $this->assertDatabaseHas('cart_items', ['domain_name' => 'sandbox-example.com']);
        $this->post(route('cart.checkout'))->assertRedirect();
        $order = ServiceOrder::query()->where('user_id', $customer->id)->firstOrFail();
        $this->assertSame('awaiting_payment', $order->status);

        $this->post(route('checkout.pay', $order))
            ->assertRedirect('https://checkout.paystack.com/sandbox-checkout');
        $this->get(route('checkout.callback', ['reference' => $order->fresh()->payment_reference]))
            ->assertRedirect(route('my-services.index'));

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertDatabaseHas('user_services', [
            'user_id' => $customer->id,
            'identifier' => 'sandbox-example.com',
            'status' => 'pending_registration',
        ]);
    }

    public function test_local_checkout_does_not_create_orders_that_could_provision_real_hosting(): void
    {
        config()->set('app.env', 'local');
        config()->set('services.paystack.currencies', ['USD']);
        $customer = User::factory()->create();
        $package = HostingPackage::create([
            'name' => 'Test Hosting',
            'slug' => 'test-hosting-no-local-provisioning',
            'whm_package_name' => 'test_whm',
            'price_ngn' => 15000,
            'price_usd' => 10,
            'billing_cycle' => 'yearly',
            'disk_space_gb' => 1,
            'bandwidth_gb' => 10,
            'email_accounts' => 1,
            'addon_domains' => 0,
            'databases' => 1,
            'max_accounts_per_server' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($customer)->post(route('cart.hosting.store'), [
            'hosting_package_id' => $package->id,
            'domain' => 'existing-example.com',
        ])->assertRedirect(route('cart.index'));

        $this->post(route('cart.checkout'))->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors('checkout');

        $this->assertDatabaseCount('service_orders', 0);
    }

    public function test_guest_cart_merges_when_the_visitor_registers(): void
    {
        config()->set('services.paystack.currencies', ['USD', 'NGN']);
        config()->set('services.porkbun.sandbox', false);
        Notification::fake();
        Http::fake([
            'https://api.porkbun.com/api/json/v3/domain/checkDomain/*' => Http::response([
                'status' => 'SUCCESS',
                'response' => ['avail' => 'yes', 'price' => 12],
            ]),
            'https://api.porkbun.com/api/json/v3/pricing/get' => Http::response([
                'status' => 'SUCCESS',
                'pricing' => ['com' => ['registration' => ['price' => 12]]],
            ]),
        ]);

        $this->post(route('cart.domains.store'), ['domain' => 'register.test'])
            ->assertRedirect(route('cart.index'));
        $this->post(route('register'), [
            'name' => 'New Customer',
            'email' => 'new-customer@example.test',
            'password' => 'Secure!Password123',
            'password_confirmation' => 'Secure!Password123',
        ])->assertRedirect(route('cart.index'));

        $user = User::query()->where('email', 'new-customer@example.test')->firstOrFail();
        $this->assertSame(1, Cart::query()->where('user_id', $user->id)->where('status', 'active')->firstOrFail()
            ->items()->where('item_type', 'domain_registration')->count());
    }

    public function test_successful_payment_converts_the_linked_cart(): void
    {
        config()->set('services.paystack.secret_key', 'test-secret');
        config()->set('services.paystack.currencies', ['USD', 'NGN']);
        Http::fake([
            'https://api.paystack.co/transaction/verify/DRYPP-TEST-REFERENCE' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 1400,
                    'currency' => 'USD',
                    'reference' => 'DRYPP-TEST-REFERENCE',
                    'customer' => ['email' => 'paid-customer@example.test'],
                ],
            ]),
        ]);
        Mail::fake();

        $user = User::factory()->create(['email' => 'paid-customer@example.test']);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-CART-PAID',
            'service_type' => 'marketplace',
            'domain_name' => 'paid.test',
            'amount_ngn' => 0,
            'amount' => 14,
            'currency' => 'USD',
            'status' => 'awaiting_payment',
            'payment_reference' => 'DRYPP-TEST-REFERENCE',
            'metadata' => [],
        ]);
        $cart = Cart::create([
            'user_id' => $user->id,
            'token' => str_repeat('c', 64),
            'currency' => 'USD',
            'status' => 'checkout_pending',
            'service_order_id' => $order->id,
        ]);
        $order->update(['metadata' => ['cart_id' => $cart->id]]);
        ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'paid.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'item_metadata' => [
                'base_price' => 14,
                'base_currency' => 'USD',
                'selling_price' => 14,
                'currency' => 'USD',
            ],
        ]);

        $this->actingAs($user)->get(route('checkout.callback', ['reference' => 'DRYPP-TEST-REFERENCE']))
            ->assertRedirect(route('my-services.index'));

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame(
            'pending_registration',
            $order->items()->where('item_type', 'domain_registration')->value('fulfillment_status')
        );
        $this->assertSame('converted', $cart->fresh()->status);
    }
}
