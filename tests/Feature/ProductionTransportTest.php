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
}
