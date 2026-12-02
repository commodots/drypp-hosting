<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SendGridWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_unsigned_sendgrid_event_cannot_change_message_status(): void
    {
        [$publicKey] = $this->createSigningKeyPair();
        config()->set('services.sendgrid.webhook_public_key', $publicKey);
        $message = $this->createCampaignMessage();

        $this->postJson(route('webhooks.sendgrid'), [[
            'event' => 'bounce',
            'custom_args' => ['uuid' => $message->message_uuid],
        ]])->assertUnauthorized();

        $this->assertSame('pending', $message->fresh()->status);
    }

    public function test_valid_signed_sendgrid_event_updates_message_status(): void
    {
        [$publicKey, $privateKey] = $this->createSigningKeyPair();
        config()->set('services.sendgrid.webhook_public_key', $publicKey);
        $message = $this->createCampaignMessage();
        $payload = [[
            'event' => 'bounce',
            'custom_args' => ['uuid' => $message->message_uuid],
        ]];
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        openssl_sign($timestamp.$body, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        $this->call('POST', route('webhooks.sendgrid'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => $timestamp,
        ], $body)->assertOk();

        $this->assertSame('bounce', $message->fresh()->status);
    }

    public function test_stale_signed_sendgrid_event_is_rejected(): void
    {
        [$publicKey, $privateKey] = $this->createSigningKeyPair();
        config()->set('services.sendgrid.webhook_public_key', $publicKey);
        $message = $this->createCampaignMessage();
        $body = json_encode([[
            'event' => 'bounce',
            'custom_args' => ['uuid' => $message->message_uuid],
        ]], JSON_THROW_ON_ERROR);
        $timestamp = (string) (time() - 301);
        openssl_sign($timestamp.$body, $signature, $privateKey, OPENSSL_ALGO_SHA256);

        $this->call('POST', route('webhooks.sendgrid'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_SIGNATURE' => base64_encode($signature),
            'HTTP_X_TWILIO_EMAIL_EVENT_WEBHOOK_TIMESTAMP' => $timestamp,
        ], $body)->assertUnauthorized();

        $this->assertSame('pending', $message->fresh()->status);
    }

    private function createCampaignMessage(): CampaignMessage
    {
        $user = User::factory()->create();
        $campaign = Campaign::create([
            'user_id' => $user->id,
            'name' => 'Webhook test',
            'type' => 'cold',
            'format' => 'text',
            'sender_email' => $user->email,
            'recipient_type' => 'all',
        ]);

        return CampaignMessage::create([
            'campaign_id' => $campaign->id,
            'email' => 'recipient@example.test',
            'status' => 'pending',
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function createSigningKeyPair(): array
    {
        return [
            "-----BEGIN PUBLIC KEY-----\n".
                "MFkwEwYHKoZIzj0CAQYIKoZIzj0DAQcDQgAEufg1wxY/QN6PUoMla79hlbIg1361\n".
                "OZloyKYKZEteHQI13XaVP3iyzlaBug0mD+plwcyRhgTgARKswKFPiIGgow==\n".
                "-----END PUBLIC KEY-----\n",
            "-----BEGIN PRIVATE KEY-----\n".
                "MIGHAgEAMBMGByqGSM49AgEGCCqGSM49AwEHBG0wawIBAQQgZAb6wx/Ji2qmuUKV\n".
                "9AoyIrnS7v3k6d7A1Or9BMhr5fGhRANCAAS5+DXDFj9A3o9SgyVrv2GVsiDXfrU5\n".
                "mWjIpgpkS14dAjXddpU/eLLOVoG6DSYP6mXBzJGGBOABEqzAoU+IgaCj\n".
                "-----END PRIVATE KEY-----\n",
        ];
    }
}
