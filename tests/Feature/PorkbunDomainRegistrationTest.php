<?php

namespace Tests\Feature;

use App\Models\DomainRegistration;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Models\UserService;
use App\Services\Domain\DomainRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PorkbunDomainRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.porkbun.base_url', 'https://api.porkbun.test/api/json/v3');
        config()->set('services.porkbun.api_key', 'test-api-key');
        config()->set('services.porkbun.secret_key', 'test-secret-key');
        config()->set('services.porkbun.sandbox', false);
    }

    public function test_verified_paid_domain_is_registered_once_and_synced_to_my_services(): void
    {
        config()->set('services.porkbun.sandbox', true);
        config()->set('services.porkbun.api_key', 'pk1_sb_test-key');
        $registration = $this->createRegistration();
        Mail::fake();
        $getCount = 0;
        $createCount = 0;
        Http::fake(function ($request) use (&$getCount, &$createCount) {
            $url = $request->url();
            if (str_contains($url, '/domain/get/')) {
                $getCount++;
                if ($getCount === 1) {
                    return Http::response(['status' => 'ERROR', 'code' => 'DOMAIN_NOT_FOUND'], 404);
                }

                return Http::response([
                    'status' => 'SUCCESS',
                    'response' => ['createDate' => '2026-11-27', 'expireDate' => '2027-11-27'],
                ]);
            }
            if (str_contains($url, '/getRegistrationRequirements/')) {
                return Http::response([
                    'status' => 'SUCCESS',
                    'apiRegisterable' => true,
                ]);
            }
            if (str_contains($url, '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['registration' => ['price' => 10]],
                ]]);
            }
            if (str_contains($url, '/checkDomain/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'avail' => 'yes',
                    'price' => 10,
                    'premium' => false,
                    'sandbox' => true,
                ]]);
            }
            if (str_contains($url, '/domain/create/')) {
                $createCount++;

                return Http::response(['status' => 'SUCCESS', 'orderId' => 'PB-ORDER-1']);
            }
            if (str_contains($url, '/updateContacts/')) {
                return Http::response(['status' => 'SUCCESS']);
            }

            return Http::response(['status' => 'ERROR', 'message' => 'Unexpected test request'], 404);
        });

        $registrations = app(DomainRegistrationService::class);
        $registrations->register($registration->id);
        $registrations->register($registration->id);

        $this->assertSame(1, $createCount);
        $this->assertSame('registered', $registration->fresh()->status);
        $this->assertSame('PB-ORDER-1', $registration->fresh()->registrar_order_id);
        $this->assertSame('2027-11-27', $registration->fresh()->expires_at->toDateString());
        $this->assertSame('active', UserService::where('service_order_item_id', $registration->service_order_item_id)->value('status'));
        $this->assertSame('fulfilled', ServiceOrderItem::findOrFail($registration->service_order_item_id)->fulfillment_status);
        $this->assertDatabaseHas('transactional_notifications', [
            'event_key' => 'domain-registration-success:'.$registration->id,
            'event_type' => 'domain_registration_success',
            'status' => 'sent',
        ]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/domain/create/')
            && $request['cost'] === 1000
            && $request['agreeToTerms'] === 'yes');
    }

    public function test_registrar_price_drift_blocks_registration(): void
    {
        $registration = $this->createRegistration();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'ERROR', 'code' => 'DOMAIN_NOT_FOUND'], 404);
            }
            if (str_contains($request->url(), '/getRegistrationRequirements/')) {
                return Http::response(['status' => 'SUCCESS', 'apiRegisterable' => true]);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['registration' => ['price' => 10]],
                ]]);
            }
            if (str_contains($request->url(), '/checkDomain/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => [
                    'avail' => 'yes',
                    'price' => 11,
                    'premium' => false,
                ]]);
            }

            return Http::response(['status' => 'ERROR'], 404);
        });

        app(DomainRegistrationService::class)->register($registration->id);

        $this->assertSame('registration_failed', $registration->fresh()->status);
        $this->assertSame('price_changed', $registration->fresh()->last_error_code);
        $this->assertDatabaseHas('transactional_notifications', [
            'event_type' => 'domain_registration_failure',
            'status' => 'sent',
        ]);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/domain/create/'));
    }

    public function test_non_api_registerable_tld_is_rejected_before_registration(): void
    {
        $registration = $this->createRegistration();
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/domain/get/')) {
                return Http::response(['status' => 'ERROR', 'code' => 'DOMAIN_NOT_FOUND'], 404);
            }
            if (str_contains($request->url(), '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['registration' => ['price' => 10]],
                ]]);
            }
            if (str_contains($request->url(), '/getRegistrationRequirements/')) {
                return Http::response(['status' => 'SUCCESS', 'apiRegisterable' => false]);
            }

            return Http::response(['status' => 'ERROR'], 404);
        });

        app(DomainRegistrationService::class)->register($registration->id);

        $this->assertSame('registration_failed', $registration->fresh()->status);
        $this->assertSame('tld_not_supported', $registration->fresh()->last_error_code);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/domain/create/'));
    }

    public function test_ambiguous_registration_is_reconciled_without_submitting_again(): void
    {
        $registration = $this->createRegistration();
        Mail::fake();
        $getCount = 0;
        $createCount = 0;
        Http::fake(function ($request) use (&$getCount, &$createCount) {
            $url = $request->url();
            if (str_contains($url, '/domain/get/')) {
                $getCount++;
                if ($getCount === 1) {
                    return Http::response(['status' => 'ERROR', 'code' => 'DOMAIN_NOT_FOUND'], 404);
                }

                return Http::response([
                    'status' => 'SUCCESS',
                    'response' => ['createDate' => '2026-11-27', 'expireDate' => '2027-11-27'],
                ]);
            }
            if (str_contains($url, '/getRegistrationRequirements/')) {
                return Http::response(['status' => 'SUCCESS', 'apiRegisterable' => true]);
            }
            if (str_contains($url, '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['registration' => ['price' => 10]],
                ]]);
            }
            if (str_contains($url, '/checkDomain/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => ['avail' => 'yes', 'price' => 10]]);
            }
            if (str_contains($url, '/domain/create/')) {
                $createCount++;
                throw new ConnectionException('simulated connection loss');
            }
            if (str_contains($url, '/updateContacts/')) {
                return Http::response(['status' => 'SUCCESS']);
            }

            return Http::response(['status' => 'ERROR'], 404);
        });

        $registrations = app(DomainRegistrationService::class);
        $registrations->register($registration->id);
        $this->assertSame('unknown', $registration->fresh()->status);

        $registrations->reconcile($registration->id);

        $this->assertSame(1, $createCount);
        $this->assertSame('registered', $registration->fresh()->status);
        $this->assertSame(2, $getCount);
    }

    public function test_contact_sync_failure_keeps_service_unfulfilled_until_safe_reconciliation(): void
    {
        $registration = $this->createRegistration();
        Mail::fake();
        $domainLookups = 0;
        $contactUpdates = 0;
        Http::fake(function ($request) use (&$domainLookups, &$contactUpdates) {
            $url = $request->url();
            if (str_contains($url, '/domain/get/')) {
                $domainLookups++;
                if ($domainLookups === 1) {
                    return Http::response(['status' => 'ERROR', 'code' => 'DOMAIN_NOT_FOUND'], 404);
                }

                return Http::response([
                    'status' => 'SUCCESS',
                    'response' => ['createDate' => '2026-11-27', 'expireDate' => '2027-11-27'],
                ]);
            }
            if (str_contains($url, '/pricing/get')) {
                return Http::response(['status' => 'SUCCESS', 'pricing' => [
                    'test' => ['registration' => ['price' => 10]],
                ]]);
            }
            if (str_contains($url, '/getRegistrationRequirements/')) {
                return Http::response(['status' => 'SUCCESS', 'apiRegisterable' => true]);
            }
            if (str_contains($url, '/checkDomain/')) {
                return Http::response(['status' => 'SUCCESS', 'response' => ['avail' => 'yes', 'price' => 10]]);
            }
            if (str_contains($url, '/domain/create/')) {
                return Http::response(['status' => 'SUCCESS', 'orderId' => 'PB-ORDER-CONTACT']);
            }
            if (str_contains($url, '/updateContacts/')) {
                $contactUpdates++;

                return $contactUpdates === 1
                    ? Http::response(['status' => 'ERROR', 'code' => 'CONTACT_UPDATE_FAILED'], 400)
                    : Http::response(['status' => 'SUCCESS']);
            }

            return Http::response(['status' => 'ERROR'], 404);
        });

        $registrations = app(DomainRegistrationService::class);
        $registrations->register($registration->id);

        $service = UserService::where('service_order_item_id', $registration->service_order_item_id)->firstOrFail();
        $item = ServiceOrderItem::findOrFail($registration->service_order_item_id);
        $this->assertSame('registered', $registration->fresh()->status);
        $this->assertSame('pending_contact_sync', $service->fresh()->status);
        $this->assertSame('contact_sync_pending', $item->fresh()->fulfillment_status);

        $registrations->reconcile($registration->id);

        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame('fulfilled', $item->fresh()->fulfillment_status);
        $this->assertNull($registration->fresh()->last_error_message);
        $this->assertSame(2, $domainLookups);
        $this->assertSame(2, $contactUpdates);
    }

    public function test_customer_submits_registrant_details_with_consent_and_registration_job_is_queued(): void
    {
        $registration = $this->createRegistration();
        $registration->update(['status' => 'awaiting_contact']);
        $service = UserService::where('service_order_item_id', $registration->service_order_item_id)->firstOrFail();
        Queue::fake();

        $this->actingAs($registration->user)->post(route('my-services.domain-registrant.store', $service), [
            'first_name' => 'Ada',
            'last_name' => 'Registrant',
            'organization' => 'Example Org',
            'email' => 'ada@example.test',
            'phone' => '+1.5551234567',
            'address_1' => '1 Example Street',
            'city' => 'Test City',
            'state' => 'CA',
            'postal_code' => '90001',
            'country' => 'US',
            'consent' => '1',
        ])->assertRedirect(route('my-services.index'));

        $this->assertSame('Ada', $registration->fresh()->contact_data['first_name']);
        $this->assertNotNull($registration->fresh()->consent_at);
        $this->assertSame('queued', $registration->fresh()->status);
        $this->assertSame('pending_registration', $service->fresh()->status);
        Queue::assertPushed(\App\Jobs\RegisterPorkbunDomain::class);
    }

    private function createRegistration(): DomainRegistration
    {
        $user = User::factory()->create(['email' => 'domain-customer@example.test']);
        $order = ServiceOrder::create([
            'user_id' => $user->id,
            'order_number' => 'DRY-DOMAIN-'.uniqid(),
            'service_type' => 'marketplace',
            'domain_name' => 'example.test',
            'amount_ngn' => 0,
            'amount' => 14,
            'currency' => 'USD',
            'status' => 'processing',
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
            'item_metadata' => [
                'pricing' => [
                    'registrar' => 'porkbun',
                    'base_registration_usd' => 10,
                    'premium' => false,
                ],
            ],
            'fulfillment_status' => 'pending_registration',
        ]);
        UserService::create([
            'user_id' => $user->id,
            'service_order_id' => $order->id,
            'service_order_item_id' => $item->id,
            'service_type' => 'domain',
            'name' => 'example.test',
            'identifier' => 'example.test',
            'provider' => 'porkbun',
            'status' => 'pending_registration',
        ]);

        return DomainRegistration::create([
            'service_order_item_id' => $item->id,
            'user_id' => $user->id,
            'status' => 'queued',
            'contact_data' => [
                'first_name' => 'Domain',
                'last_name' => 'Customer',
                'email' => 'domain-customer@example.test',
                'phone' => '+1.5551234567',
                'address_1' => '1 Example Street',
                'city' => 'Test City',
                'state' => 'CA',
                'postal_code' => '90001',
                'country' => 'US',
            ],
            'consent_at' => now(),
        ]);
    }
}
