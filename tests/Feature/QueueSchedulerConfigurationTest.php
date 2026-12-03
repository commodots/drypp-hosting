<?php

namespace Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueSchedulerConfigurationTest extends TestCase
{
    use RefreshDatabase;

    public function test_database_queue_retry_window_exceeds_worker_timeout(): void
    {
        $this->assertGreaterThan(120, config('queue.connections.database.retry_after'));
    }

    public function test_existing_and_reconciliation_schedules_run_once_without_overlap(): void
    {
        $expectedCommands = [
            'smtp:reset',
            'app:fetch-email-replies',
            'transactional-emails:dispatch',
            'orders:expire-unpaid',
            'services:queue-expiry-reminders',
            'payments:reconcile-pending',
            'porkbun:reconcile-uncertain-registrations',
            'porkbun:reconcile-paid-renewals',
        ];
        $events = app(Schedule::class)->events();

        foreach ($expectedCommands as $command) {
            $event = collect($events)->first(
                fn ($event): bool => str_contains($event->command, $command)
            );

            $this->assertNotNull($event, "Expected scheduled command [{$command}].");
            $this->assertTrue($event->onOneServer, "Expected [{$command}] to run on one server.");
            $this->assertTrue($event->withoutOverlapping, "Expected [{$command}] to avoid overlap.");
        }
    }

    public function test_scheduler_lists_payment_and_domain_reconciliation_tasks(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('payments:reconcile-pending')
            ->expectsOutputToContain('porkbun:reconcile-uncertain-registrations')
            ->expectsOutputToContain('porkbun:reconcile-paid-renewals')
            ->assertSuccessful();
    }

    public function test_reconciliation_commands_are_safe_when_no_work_is_pending(): void
    {
        $this->artisan('payments:reconcile-pending')->assertSuccessful();
        $this->artisan('porkbun:reconcile-uncertain-registrations')->assertSuccessful();
        $this->artisan('porkbun:reconcile-paid-renewals')->assertSuccessful();
    }
}
