<?php

namespace Tests\Feature;

use App\Services\Domain\PorkbunClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PorkbunClientTest extends TestCase
{
    use RefreshDatabase;

    public function test_domain_registration_management_and_dns_endpoints_use_expected_methods_and_gates(): void
    {
        config()->set('services.porkbun.base_url', 'https://api.porkbun.test/api/json/v3');
        config()->set('services.porkbun.api_key', 'test-api-key');
        config()->set('services.porkbun.secret_key', 'test-secret-key');
        config()->set('services.porkbun.transfers_enabled', true);
        Http::fake(function ($request) {
            return Http::response(['status' => 'SUCCESS', 'response' => []]);
        });

        $client = app(PorkbunClient::class);
        $client->checkAvailability('example.com');
        $client->pricing();
        $client->registrationRequirements('com');
        $client->registerDomain('example.com', 973, 'register-example');
        $client->renewDomain('example.com', 1099, 'renew-example');
        $client->getDomain('example.com');
        $client->getDomainContacts('example.com');
        $client->updateDomainContacts('example.com', ['registrant' => ['name' => 'Example']], 'contacts-example');
        $client->getNameservers('example.com');
        $client->updateNameservers('example.com', ['ns1.example.net', 'ns2.example.net'], 'ns-example');
        $client->retrieveDnsRecords('example.com');
        $client->createDnsRecord('example.com', ['type' => 'A', 'content' => '192.0.2.1'], 'dns-create');
        $client->updateDnsRecord('example.com', '42', ['content' => '192.0.2.2'], 'dns-edit');
        $client->deleteDnsRecord('example.com', '42', 'dns-delete');
        $client->transferDomain('example.net', 'EPP-CODE', 999, 'transfer-example', true);
        $client->getTransferStatus('example.net');

        $requests = Http::recorded()->map(fn ($pair) => $pair[0]);
        $this->assertCount(16, $requests);
        $this->assertSame('POST', $requests[0]->method());
        $this->assertStringContainsString('/domain/checkDomain/example.com', $requests[0]->url());
        $this->assertSame('GET', $requests[2]->method());
        $this->assertStringContainsString('/domain/getRegistrationRequirements/com', $requests[2]->url());
        $this->assertSame(973, $requests[3]['cost']);
        $this->assertSame('yes', $requests[3]['agreeToTerms']);
        $this->assertSame(1099, $requests[4]['cost']);
        $this->assertSame(['ns1.example.net', 'ns2.example.net'], $requests[9]['ns']);
        $this->assertSame('POST', $requests[14]->method());
        $this->assertStringContainsString('/domain/transfer/example.net', $requests[14]->url());
        $this->assertSame('GET', $requests[15]->method());
    }

    public function test_transfers_are_blocked_without_both_feature_flag_and_customer_approval(): void
    {
        config()->set('services.porkbun.transfers_enabled', false);
        Http::fake();

        $result = app(PorkbunClient::class)->transferDomain('example.net', 'EPP-CODE', 999, 'transfer-example', true);

        $this->assertFalse($result['successful']);
        $this->assertStringContainsString('explicit feature and customer approval', $result['error']);
        Http::assertNothingSent();
    }

    public function test_local_sandbox_mode_rejects_a_live_porkbun_key_before_requesting_the_api(): void
    {
        config()->set('app.env', 'local');
        config()->set('services.porkbun.sandbox', true);
        config()->set('services.porkbun.api_key', 'pk1_live_example');
        config()->set('services.porkbun.secret_key', 'not-a-real-secret');
        Http::fake();

        $result = app(PorkbunClient::class)->checkAvailability('example.com');

        $this->assertFalse($result['successful']);
        $this->assertStringContainsString('does not match', $result['error']);
        Http::assertNothingSent();
    }
}
