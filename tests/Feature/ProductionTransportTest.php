<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductionTransportTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_requests_redirect_to_configured_https_host_when_enabled(): void
    {
        config()->set('app.force_https', true);
        config()->set('app.url', 'https://drypp.example');

        $this->get('/?source=test')
            ->assertRedirect('https://drypp.example/?source=test');
    }

    public function test_https_forwarded_by_an_explicitly_trusted_proxy_is_respected(): void
    {
        config()->set('app.force_https', true);
        config()->set('trustedproxy.proxies', ['10.0.0.1']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->withHeader('X-Forwarded-Proto', 'https')
            ->get('/login')
            ->assertOk();
    }
}
