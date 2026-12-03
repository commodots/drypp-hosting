<?php

namespace App\Console\Commands;

use App\Models\DomainRenewal;
use App\Services\Domain\PorkbunRenewalService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePaidPorkbunRenewals extends Command
{
    protected $signature = 'porkbun:reconcile-paid-renewals';

    protected $description = 'Recover paid domain renewals and reconcile uncertain registrar outcomes.';

    public function handle(PorkbunRenewalService $renewals): int
    {
        $renewalsToCheck = DomainRenewal::query()
            ->whereIn('status', ['queued', 'processing', 'unknown'])
            ->where('updated_at', '<=', now()->subMinutes(10))
            ->whereHas('orderItem.order', fn ($query) => $query->whereNotNull('paid_at'))
            ->orderBy('id')
            ->limit(25)
            ->get();

        $failed = 0;
        foreach ($renewalsToCheck as $renewal) {
            try {
                $reconcileOnly = $renewal->status !== 'queued' || $renewal->attempted_at !== null;
                $renewals->renew($renewal->id, $reconcileOnly);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info('Reconciled '.$renewalsToCheck->count().' paid Porkbun renewal(s).');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
