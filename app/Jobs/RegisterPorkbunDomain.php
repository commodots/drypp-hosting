<?php

namespace App\Jobs;

use App\Services\Domain\DomainRegistrationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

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

    public function failed(Throwable $exception): void
    {
        app(DomainRegistrationService::class)->registrationJobFailed($this->domainRegistrationId, $exception);
    }
}
