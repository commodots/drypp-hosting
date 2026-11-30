<?php

namespace App\Console\Commands;

use App\Models\DomainRegistration;
use App\Services\Domain\DomainRegistrationService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePorkbunRegistration extends Command
{
    protected $signature = 'porkbun:reconcile-registration {registration : The domain registration record ID}';

    protected $description = 'Check Porkbun account state without submitting a new registration request.';

    public function handle(DomainRegistrationService $registrations): int
    {
        $registration = DomainRegistration::find($this->argument('registration'));
        if (! $registration) {
            $this->error('Domain registration record not found.');

            return self::FAILURE;
        }

        try {
            $registrations->reconcile($registration->id);
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Reconciliation failed. Check application logs for details.');

            return self::FAILURE;
        }

        $registration->refresh();
        $this->info("Domain registration {$registration->id} is {$registration->status}.");

        return self::SUCCESS;
    }
}
