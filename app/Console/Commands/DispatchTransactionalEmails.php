<?php

namespace App\Console\Commands;

use App\Jobs\SendTransactionalEmail;
use App\Models\TransactionalNotification;
use Illuminate\Console\Command;

class DispatchTransactionalEmails extends Command
{
    protected $signature = 'transactional-emails:dispatch';

    protected $description = 'Queue pending transactional emails for delivery';

    public function handle(): int
    {
        TransactionalNotification::query()
            ->where('status', 'sending')
            ->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'pending']);

        $pending = TransactionalNotification::query()
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit(100)
            ->pluck('id');

        foreach ($pending as $notificationId) {
            SendTransactionalEmail::dispatch($notificationId)->afterCommit();
        }

        $this->info("Queued {$pending->count()} transactional email(s).");

        return self::SUCCESS;
    }
}
