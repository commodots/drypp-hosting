<?php

namespace App\Console\Commands;

use App\Models\DomainRegistration;
use App\Services\Domain\DomainRegistrationService;
use Illuminate\Console\Command;
use Throwable;

class ReconcileUncertainPorkbunRegistrations extends Command
{
    protected $signature = 'porkbun:reconcile-uncertain-registrations';

    protected $description = 'Safely reconcile paid domain registrations with an uncertain registrar outcome.';

    public function handle(DomainRegistrationService $registrations): int
    {
        $registrationsToCheck = DomainRegistration::query()
            ->where('updated_at', '<=', now()->subMinutes(10))
            ->where(function ($query): void {
                $query->where('status', 'unknown')
                    ->orWhere('status', 'processing');
            })
            ->whereHas('orderItem.order', fn ($query) => $query->whereNotNull('paid_at'))
            ->orderBy('id')
            ->limit(25)
            ->get();

        $failed = 0;
        foreach ($registrationsToCheck as $registration) {
            try {
                $registrations->reconcile($registration->id);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info('Reconciled '.$registrationsToCheck->count().' uncertain Porkbun registration(s).');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
