<?php

namespace App\Jobs;

use App\Services\Domain\DomainRegistrationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RegisterPorkbunDomain implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $domainRegistrationId)
    {
    }

    public function handle(DomainRegistrationService $registrations): void
    {
        $registrations->register($this->domainRegistrationId);
    }
}
