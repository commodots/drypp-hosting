<?php

namespace App\Console\Commands;

use App\Models\DomainRenewal;
use App\Services\Domain\PorkbunRenewalService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePorkbunRenewal extends Command
{
    protected $signature = 'porkbun:reconcile-renewal {renewal : The domain renewal record ID}';

    protected $description = 'Reconcile renewal state or safely start a paid renewal that was never submitted.';

    public function handle(PorkbunRenewalService $renewals): int
    {
        $renewal = DomainRenewal::find($this->argument('renewal'));
        if (! $renewal) {
            $this->error('Domain renewal record not found.');

            return self::FAILURE;
        }

        try {
            $reconcileOnly = $renewal->attempted_at !== null || $renewal->status === 'unknown';
            $renewals->renew($renewal->id, $reconcileOnly);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Reconciliation failed. Check application logs for details.');

            return self::FAILURE;
        }

        $renewal->refresh();
        $this->info("Domain renewal {$renewal->id} is {$renewal->status}.");

        return self::SUCCESS;
    }
}
