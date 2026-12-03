<?php

namespace App\Console\Commands;

use App\Models\PaymentTransaction;
use App\Services\Payments\PaystackPaymentService;
use Illuminate\Console\Command;
use Throwable;

class ReconcilePendingPaystackTransactions extends Command
{
    protected $signature = 'payments:reconcile-pending';

    protected $description = 'Retry server-side verification for recent unresolved Paystack transactions.';

    public function handle(PaystackPaymentService $payments): int
    {
        $attempts = PaymentTransaction::query()
            ->whereIn('status', ['initializing', 'initialized', 'initialization_unknown', 'verification_pending'])
            ->where('updated_at', '<=', now()->subMinutes(10))
            ->orderBy('id')
            ->limit(50)
            ->get();

        $failed = 0;
        foreach ($attempts as $attempt) {
            try {
                $payments->verifyAndMarkPaid($attempt->reference);
            } catch (Throwable $exception) {
                report($exception);
                $failed++;
            }
        }

        $this->info('Reconciled '.$attempts->count().' pending Paystack transaction(s).');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
