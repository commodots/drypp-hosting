<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('smtp:reset')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('app:reset-smtp-hourly')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('app:fetch-email-replies')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('app:warmup-progress')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('inbox:health')->everyTenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('app:reset-health-stats')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('spam:check')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('orders:expire-unpaid')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('services:queue-expiry-reminders')->daily()->onOneServer()->withoutOverlapping();
Schedule::command('transactional-emails:dispatch')->everyMinute()->onOneServer()->withoutOverlapping();
Schedule::command('payments:reconcile-pending')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('porkbun:reconcile-uncertain-registrations')->everyFifteenMinutes()->onOneServer()->withoutOverlapping();
Schedule::command('porkbun:reconcile-paid-renewals')->everyFiveMinutes()->onOneServer()->withoutOverlapping();
