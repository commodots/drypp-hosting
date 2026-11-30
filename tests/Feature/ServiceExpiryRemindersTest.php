<?php

namespace Tests\Feature;

use App\Jobs\SendServiceExpiryReminder;
use App\Mail\TransactionalEmail;
use App\Models\ServiceExpiryReminder;
use App\Models\TransactionalNotification;
use App\Models\User;
use App\Models\UserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ServiceExpiryRemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->startOfDay());
    }

    public function test_daily_command_records_and_queues_a_reminder_only_once(): void
    {
        $services = collect([30, 14, 7, 3, 0])
            ->map(fn (int $days) => $this->createService($days % 2 === 0 ? 'domain' : 'hosting', now()->addDays($days)));
        Queue::fake();

        $this->artisan('services:queue-expiry-reminders')->assertSuccessful();
        $this->artisan('services:queue-expiry-reminders')->assertSuccessful();

        $this->assertDatabaseCount('service_expiry_reminders', 5);
        foreach ($services as $service) {
            $daysBeforeExpiry = now()->startOfDay()->diffInDays($service->expires_at->copy()->startOfDay());
            $this->assertDatabaseHas('service_expiry_reminders', [
                'user_service_id' => $service->id,
                'days_before_expiry' => $daysBeforeExpiry,
                'status' => 'pending',
            ]);
        }
        Queue::assertPushed(SendServiceExpiryReminder::class, 5);
    }

    public function test_reminder_sends_once_and_duplicate_job_execution_is_idempotent(): void
    {
        $service = $this->createService('hosting', now()->addDays(14));
        $reminder = ServiceExpiryReminder::create([
            'user_service_id' => $service->id,
            'expiry_date' => $service->expires_at->toDateString(),
            'days_before_expiry' => 14,
            'status' => 'pending',
        ]);
        Mail::fake();

        $job = new SendServiceExpiryReminder($reminder->id);
        $job->handle();
        $job->handle();
        $email = TransactionalNotification::query()
            ->where('event_key', 'service-expiry-reminder:'.$reminder->id)
            ->firstOrFail();
        $this->assertSame('sent', $reminder->fresh()->status);
        $this->assertNotNull($reminder->fresh()->sent_at);
        Mail::assertSent(TransactionalEmail::class, fn (TransactionalEmail $mail): bool =>
            str_contains($mail->render(), 'expires in 14 days')
        );
    }

    public function test_stale_expiry_is_cancelled_without_sending(): void
    {
        $service = $this->createService('domain', now()->addDays(45));
        $reminder = ServiceExpiryReminder::create([
            'user_service_id' => $service->id,
            'expiry_date' => now()->addDays(30)->toDateString(),
            'days_before_expiry' => 30,
            'status' => 'pending',
        ]);
        Mail::fake();

        (new SendServiceExpiryReminder($reminder->id))->handle();

        $this->assertSame('cancelled', $reminder->fresh()->status);
    }

    private function createService(string $type, $expiresAt): UserService
    {
        $user = User::factory()->create();

        return UserService::create([
            'user_id' => $user->id,
            'service_type' => $type,
            'name' => $type === 'domain' ? 'example.test' : 'Standard Hosting',
            'identifier' => 'example.test',
            'provider' => $type === 'domain' ? 'porkbun' : 'verpex',
            'status' => 'active',
            'started_at' => now(),
            'expires_at' => $expiresAt,
        ]);
    }
}
