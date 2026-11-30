<?php

namespace App\Jobs;

use App\Services\Domain\PorkbunRenewalService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RenewPorkbunDomain implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $domainRenewalId)
    {
    }

    public function handle(PorkbunRenewalService $renewals): void
    {
        $renewals->renew($this->domainRenewalId);
    }
}
