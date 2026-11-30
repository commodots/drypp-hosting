<?php

namespace Tests\Feature;

use App\Jobs\RenewPorkbunDomain;
use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Models\UserService;
use App\Services\Domain\PorkbunRenewalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.porkbun.base_url', 'https://api.porkbun.test/api/json/v3');
        config()->set('services.porkbun.api_key', 'test-api-key');
        config()->set('services.porkbun.secret_key', 'test-secret-key');
        config()->set('services.paystack.secret_key', 'test-paystack-key');
        config()->set('services.paystack.currencies', ['USD']);
    }

    public function test_domain_management_is_limited_to_the_owner(): void
    {
        [, $service] = $this->createRegisteredDomain();
        Http::fake();

        $this->actingAs(User::factory()->create())
            ->get(route('my-services.domains.show', $service))
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_owner_can_load_domain_management_with_normalized_dns_names(): void
    {
        [, $service] = $this->createRegisteredDomain();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'status' => 'ACTIVE',
                    'expireDate' => '2027-11-30',
                    'lastRenewedAt' => Carbon::now()->subDays(40)->toDateString(),
                ]]);
            }
            if (str_contains($request->url(), '/domain/getNs/')) {
                return Http::response(['status' => 'SUCCESS', 'ns' => ['ns1.example.net', 'ns2.example.net']]);
            }
            if (str_contains($request->url(), '/dns/retrieve/')) {
                return Http::response(['status' => 'SUCCESS', 'records' => [
                    ['id' => '7', 'name' => 'www.example.test', 'type' => 'A', 'content' => '192.0.2.1'],
                ]]);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['renewal' => ['price' => 10]],
                ]]);
            }

            return Http::response(['status' => 'SUCCESS']);
        });

        $this->actingAs($service->user)
            ->get(route('my-services.domains.show', $service))
            ->assertOk()
            ->assertSee('DNS records')
            ->assertSee('www')
            ->assertSee('ns1.example.net')
            ->assertSee('Renew this domain');
    }

    public function test_owner_can_edit_dns_records_and_change_nameservers(): void
    {
        [, $service] = $this->createRegisteredDomain();
        $record = ['id' => '42', 'name' => 'www.example.test', 'type' => 'A', 'content' => '192.0.2.1', 'ttl' => 600];
        Http::fake(function ($request) use ($record) {
            if (str_contains($request->url(), '/dns/retrieve/')) {
                return Http::response(['status' => 'SUCCESS', 'records' => [$record]]);
            }

            return Http::response(['status' => 'SUCCESS']);
        });

        $this->actingAs($service->user)
            ->post(route('my-services.domains.dns.store', $service), [
                'name' => 'api',
                'type' => 'A',
                'content' => '192.0.2.3',
                'ttl' => 600,
                'confirm' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($service->user)
            ->post(route('my-services.domains.dns.update', ['service' => $service, 'recordId' => '42']), [
                'name' => 'www',
                'type' => 'A',
                'content' => '192.0.2.2',
                'ttl' => 600,
                'confirm' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($service->user)
            ->delete(route('my-services.domains.dns.delete', ['service' => $service, 'recordId' => '42']), [
                'confirm' => '1',
            ])
            ->assertRedirect();

        $this->actingAs($service->user)
            ->put(route('my-services.domains.nameservers.update', $service), [
                'nameservers' => ['ns1.example.net', 'ns2.example.net'],
                'confirm' => '1',
            ])
            ->assertRedirect();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/dns/edit/example.test/42')
            && $request['name'] === 'www'
            && $request['content'] === '192.0.2.2');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/dns/create/example.test')
            && $request['name'] === 'api'
            && $request['content'] === '192.0.2.3');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/dns/delete/example.test/42'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/domain/updateNs/example.test')
            && $request['ns'] === ['ns1.example.net', 'ns2.example.net']);
    }

    public function test_owner_can_request_a_renewal_quote_and_create_one_pending_order(): void
    {
        [, $service, $registration] = $this->createRegisteredDomain();
        $expires = Carbon::now()->addYear()->startOfDay();
        $renewalPrice = 10;
        $this->setRenewalQuoteResponse($expires, $renewalPrice);

        $response = $this->actingAs($service->user)->post(route('my-services.domains.renew', $service), [
            'currency' => 'USD',
            'consent' => '1',
        ]);

        $order = ServiceOrder::query()->where('service_type', 'domain_renewal')->firstOrFail();
        $response->assertRedirect(route('checkout.show', $order));
        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame(1, ServiceOrderItem::query()->where('item_type', 'domain_renewal')->count());
        $renewal = DomainRenewal::query()->where('domain_registration_id', $registration->id)->firstOrFail();
        $this->assertSame('awaiting_payment', $renewal->status);
        $this->assertSame($expires->toDateString(), $renewal->old_expires_at->toDateString());
        $this->assertDatabaseHas('service_order_items', [
            'service_order_id' => $order->id,
            'fulfillment_status' => 'awaiting_payment',
        ]);
    }

    public function test_checkout_quote_drift_cancels_the_unpaid_order(): void
    {
        [, $service] = $this->createRegisteredDomain();
        $expires = Carbon::now()->addYear()->startOfDay();
        $renewalPrice = 10;
        $this->setRenewalQuoteResponse($expires, $renewalPrice);
        $this->actingAs($service->user)->post(route('my-services.domains.renew', $service), [
            'currency' => 'USD',
            'consent' => '1',
        ]);
        $order = ServiceOrder::query()->where('service_type', 'domain_renewal')->firstOrFail();
        $renewalPrice = 12;

        $this->actingAs($service->user)
            ->post(route('checkout.pay', $order))
            ->assertSessionHasErrors('payment');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'paystack.co/transaction/initialize'));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('quote_changed', DomainRenewal::query()->where('service_order_item_id', $order->items()->value('id'))->value('status'));
    }

    public function test_verified_payment_queues_renewal_once_and_duplicate_webhook_does_not_repeat_it(): void
    {
        config()->set('services.paystack.secret_key', 'test-secret');
        $user = User::factory()->create(['email' => 'renewal@example.test']);
        [, , $registration] = $this->createRegisteredDomain($user);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-RENEWAL-PAID',
            'service_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 14,
            'currency' => 'USD',
            'status' => 'awaiting_payment',
            'payment_reference' => 'DRYPP-RENEWAL-PAID',
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'item_metadata' => [
                'renewal' => ['old_expires_at' => Carbon::now()->addYear()->toIso8601String()],
            ],
            'fulfillment_status' => 'awaiting_payment',
        ]);
        DomainRenewal::create([
            'service_order_item_id' => $item->id,
            'domain_registration_id' => $registration->id,
            'user_id' => $user->id,
            'status' => 'awaiting_payment',
            'old_expires_at' => Carbon::now()->addYear(),
        ]);
        Http::fake([
            'https://api.paystack.co/transaction/verify/DRYPP-RENEWAL-PAID' => Http::response([
                'status' => true,
                'data' => [
                    'status' => 'success',
                    'amount' => 1400,
                    'currency' => 'USD',
                    'reference' => 'DRYPP-RENEWAL-PAID',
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

        $this->assertSame('processing', $order->fresh()->status);
        $this->assertSame('queued', DomainRenewal::query()->where('service_order_item_id', $item->id)->value('status'));
        Queue::assertPushed(RenewPorkbunDomain::class, 1);
        Http::assertSentCount(1);
    }

    public function test_paid_renewal_updates_service_expiry_and_duplicate_fulfillment_is_safe(): void
    {
        $user = User::factory()->create();
        [, , $registration] = $this->createRegisteredDomain($user);
        $oldExpiresAt = Carbon::now()->addYear()->startOfDay();
        $newExpiresAt = $oldExpiresAt->copy()->addYear();
        $renewal = $this->createPaidRenewal($user, $registration, $oldExpiresAt);
        $renewCount = 0;
        Http::fake(function ($request) use ($oldExpiresAt, $newExpiresAt, &$renewCount) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'status' => 'ACTIVE',
                    'expireDate' => $oldExpiresAt->toDateString(),
                    'lastRenewedAt' => Carbon::now()->subDays(40)->toDateString(),
                ]]);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['renewal' => ['price' => 10]],
                ]]);
            }
            if (str_contains($request->url(), '/domain/renew/')) {
                $renewCount++;

                return Http::response(['status' => 'SUCCESS', 'expirationDate' => $newExpiresAt->toDateString()]);
            }

            return Http::response(['status' => 'SUCCESS']);
        });
        Mail::fake();

        $service = app(PorkbunRenewalService::class);
        $service->renew($renewal->id);
        $service->renew($renewal->id);

        $this->assertSame('completed', $renewal->fresh()->status);
        $this->assertSame($newExpiresAt->toDateString(), $registration->fresh()->expires_at->toDateString());
        $managedService = UserService::query()
            ->where('service_order_item_id', $registration->service_order_item_id)
            ->firstOrFail();
        $this->assertSame($newExpiresAt->toDateString(), $managedService->expires_at->toDateString());
        $this->assertSame('fulfilled', $renewal->orderItem->fresh()->fulfillment_status);
        $this->assertDatabaseHas('transactional_notifications', [
            'event_key' => 'domain-renewal-confirmed:'.$renewal->id,
            'event_type' => 'domain_renewal_confirmation',
            'status' => 'sent',
        ]);
        $this->assertSame(1, TransactionalNotification::where('event_type', 'domain_renewal_confirmation')->count());
        $this->assertSame(1, $renewCount);
    }

    public function test_ambiguous_paid_renewal_is_reconciled_without_a_second_registrar_request(): void
    {
        $user = User::factory()->create();
        [, , $registration] = $this->createRegisteredDomain($user);
        $oldExpiresAt = Carbon::now()->addYear()->startOfDay();
        $renewal = $this->createPaidRenewal($user, $registration, $oldExpiresAt);
        $renewCount = 0;
        Http::fake(function ($request) use ($oldExpiresAt, &$renewCount) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'status' => 'ACTIVE',
                    'expireDate' => $oldExpiresAt->toDateString(),
                    'lastRenewedAt' => Carbon::now()->subDays(40)->toDateString(),
                ]]);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['renewal' => ['price' => 10]],
                ]]);
            }
            if (str_contains($request->url(), '/domain/renew/')) {
                $renewCount++;
                throw new ConnectionException('simulated provider timeout');
            }

            return Http::response(['status' => 'SUCCESS']);
        });

        $service = app(PorkbunRenewalService::class);
        $service->renew($renewal->id);
        $service->renew($renewal->id, true);

        $this->assertSame('unknown', $renewal->fresh()->status);
        $this->assertNotNull($renewal->fresh()->attempted_at);
        $this->assertSame(1, $renewCount);
        $this->assertSame('renewal_unknown', $renewal->orderItem->fresh()->fulfillment_status);
    }

    private function createRegisteredDomain(?User $user = null): array
    {
        $user ??= User::factory()->create();
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-DOMAIN-'.uniqid(),
            'service_type' => 'marketplace',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 14,
            'currency' => 'USD',
            'status' => 'fulfilled',
            'payment_reference' => 'DRY-'.uniqid(),
            'paid_at' => now(),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_registration',
            'domain_name' => 'example.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'item_metadata' => [],
            'fulfillment_status' => 'fulfilled',
        ]);
        $service = UserService::create([
            'user_id' => $user->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'domain',
            'name' => 'example.test',
            'identifier' => 'example.test',
            'provider' => 'porkbun',
            'status' => 'active',
            'expires_at' => Carbon::parse('2027-11-30'),
        ]);
        $registration = DomainRegistration::create([
            'service_order_item_id' => $item->id,
            'user_id' => $user->id,
            'status' => 'registered',
            'registered_at' => Carbon::now()->subDays(40),
            'expires_at' => Carbon::parse('2027-11-30'),
        ]);

        return [$order, $service, $registration];
    }

    private function createPaidRenewal(User $user, DomainRegistration $registration, Carbon $expiresAt): DomainRenewal
    {
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-PAID-RENEWAL-'.uniqid(),
            'service_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 14,
            'currency' => 'USD',
            'status' => 'processing',
            'payment_reference' => 'DRY-PAID-'.uniqid(),
            'paid_at' => now(),
            'metadata' => [],
        ]);
        $item = ServiceOrderItem::create([
            'service_order_id' => $order->id,
            'item_type' => 'domain_renewal',
            'domain_name' => 'example.test',
            'provider' => 'porkbun',
            'quantity' => 1,
            'billing_period' => 'yearly',
            'unit_price' => 14,
            'line_total' => 14,
            'currency' => 'USD',
            'item_metadata' => [
                'pricing' => ['base_renewal_usd' => 10],
            ],
            'fulfillment_status' => 'provisioning',
        ]);

        return DomainRenewal::create([
            'service_order_item_id' => $item->id,
            'domain_registration_id' => $registration->id,
            'user_id' => $user->id,
            'status' => 'queued',
            'old_expires_at' => $expiresAt,
        ]);
    }

    private function setRenewalQuoteResponse(Carbon $expires, float &$renewalPrice): void
    {
        Http::fake(function ($request) use ($expires, &$renewalPrice) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'status' => 'ACTIVE',
                    'expireDate' => $expires->toDateString(),
                    'lastRenewedAt' => Carbon::now()->subDays(40)->toDateString(),
                ]]);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['renewal' => ['price' => $renewalPrice]],
                ]]);
            }

            return Http::response(['status' => 'SUCCESS']);
        });
    }
}
