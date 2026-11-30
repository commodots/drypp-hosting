<?php

namespace App\Console\Commands;

use App\Jobs\SendServiceExpiryReminder;
use App\Models\ServiceExpiryReminder;
use App\Models\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class QueueServiceExpiryReminders extends Command
{
    private const REMINDER_DAYS = [30, 14, 7, 3, 0];

    protected $signature = 'services:queue-expiry-reminders';

    protected $description = 'Queue one reminder for each active service expiry date';

    public function handle(): int
    {
        $today = now()->startOfDay();

        foreach (self::REMINDER_DAYS as $daysBeforeExpiry) {
            $expiryDate = $today->copy()->addDays($daysBeforeExpiry)->toDateString();

            UserService::query()
                ->whereIn('service_type', ['domain', 'hosting'])
                ->where('status', 'active')
                ->whereDate('expires_at', $expiryDate)
                ->select('id')
                ->chunkById(200, function ($services) use ($expiryDate, $daysBeforeExpiry): void {
                    foreach ($services as $service) {
                        DB::table('service_expiry_reminders')->insertOrIgnore([
                            'user_service_id' => $service->id,
                            'expiry_date' => $expiryDate,
                            'days_before_expiry' => $daysBeforeExpiry,
                            'status' => 'pending',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
        }

        $queued = 0;
        foreach (self::REMINDER_DAYS as $daysBeforeExpiry) {
            $latestDueExpiryDate = $today->copy()->addDays($daysBeforeExpiry)->toDateString();
            ServiceExpiryReminder::query()
                ->where('status', 'pending')
                ->where('days_before_expiry', $daysBeforeExpiry)
                ->whereDate('expiry_date', '>=', $today->toDateString())
                ->whereDate('expiry_date', '<=', $latestDueExpiryDate)
                ->whereHas('userService', function ($query): void {
                    $query->whereIn('service_type', ['domain', 'hosting'])
                        ->where('status', 'active')
                        ->whereDate('expires_at', '=', DB::raw('service_expiry_reminders.expiry_date'));
                })
                ->orderBy('id')
                ->chunkById(100, function ($reminders) use (&$queued): void {
                    foreach ($reminders as $reminder) {
                        SendServiceExpiryReminder::dispatch($reminder->id);
                        $queued++;
                    }
                });
        }

        $this->info("Queued {$queued} service expiry reminder(s).");

        return self::SUCCESS;
    }
}
