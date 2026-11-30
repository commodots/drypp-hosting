<?php

namespace App\Services\Domain;

use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\UserService;
use App\Services\CartService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PorkbunRenewalService
{
    public function __construct(
        private readonly PorkbunClient $porkbun,
        private readonly CartService $carts
    ) {
    }

    public function quote(DomainRegistration $registration, string $currency): array
    {
        if ($registration->status !== 'registered') {
            throw new RuntimeException('Only a registered domain can be renewed online.');
        }

        $currency = strtoupper($currency);
        if (! in_array($currency, $this->carts->supportedCurrencies(), true)) {
            throw new RuntimeException('This currency is not currently available for domain renewal.');
        }

        $item = $registration->orderItem;
        $domain = strtolower((string) $item?->domain_name);
        if ($domain === '') {
            throw new RuntimeException('The registered domain could not be confirmed. Contact support.');
        }

        $registrar = $this->porkbun->getDomain($domain);
        if (! $registrar['successful']) {
            throw new RuntimeException('We could not confirm the domain with the registrar. Please try again later.');
        }

        $details = data_get($registrar, 'json.response', $registrar['json']);
        $registrarStatus = strtoupper((string) data_get($details, 'status', ''));
        if ($registrarStatus !== '' && ! in_array($registrarStatus, ['ACTIVE', 'SUCCESS'], true)) {
            throw new RuntimeException('The registrar does not currently allow this domain to be renewed.');
        }

        $expiresAt = $this->date(
            data_get($details, 'expireDate')
                ?? data_get($details, 'expirationDate')
                ?? data_get($details, 'expiresAt')
        ) ?? $registration->expires_at;
        if (! $expiresAt) {
            throw new RuntimeException('The current domain expiry date could not be confirmed. Contact support.');
        }

        $lastRenewalAt = $this->date(
            data_get($details, 'lastRenewedAt')
                ?? data_get($details, 'renewDate')
                ?? data_get($details, 'lastRenewalDate')
        ) ?? $this->date(data_get($registration->registrar_metadata, 'last_renewed_at'))
            ?? $registration->registered_at;
        $renewalAvailableAt = $lastRenewalAt?->copy()->addDays(30);

        $pricing = $this->porkbun->pricing();
        if (! $pricing['successful']) {
            throw new RuntimeException('We could not retrieve the current renewal price. Please try again later.');
        }

        $tld = $this->tld($domain, array_keys(data_get($pricing, 'json.response', [])));
        $tldPricing = data_get($pricing, 'json.response.'.$tld);
        $providerPrice = data_get($tldPricing, 'renewal.price', data_get($tldPricing, 'renewal'));
        if (is_array($providerPrice)) {
            $providerPrice = data_get($providerPrice, 'price');
        }
        if (! is_numeric($providerPrice) || (float) $providerPrice <= 0) {
            throw new RuntimeException('A current renewal price is not available for this extension.');
        }

        $basePriceUsd = round((float) $providerPrice, 2);
        $markupPercent = max(0, (float) config('services.porkbun.markup_percent', 40));
        $priceUsd = round($basePriceUsd * (1 + $markupPercent / 100), 2);
        $exchangeRate = $currency === 'NGN' ? $this->carts->ngnPerUsd() : 1.0;

        return [
            'domain' => $domain,
            'currency' => $currency,
            'base_price_usd' => $basePriceUsd,
            'markup_percent' => $markupPercent,
            'selling_price' => round($priceUsd * $exchangeRate, 2),
            'exchange_rate' => $currency === 'NGN' ? $exchangeRate : null,
            'expires_at' => $expiresAt,
            'renewal_available_at' => $renewalAvailableAt,
            'renewal_available' => ! $renewalAvailableAt || $renewalAvailableAt->lte(now()),
            'provider_quote' => $tldPricing,
        ];
    }

    public function assertOrderQuoteCurrent(ServiceOrder $order): void
    {
        $item = $order->items()->where('item_type', 'domain_renewal')->first();
        $renewal = $item ? DomainRenewal::query()
            ->with('domainRegistration')
            ->where('service_order_item_id', $item->id)
            ->first() : null;

        if (! $item || ! $renewal || $renewal->status !== 'awaiting_payment') {
            throw new RuntimeException('This renewal order is no longer available. Return to My Services and review the domain.');
        }

        $current = $this->quote($renewal->domainRegistration, $order->currency);
        $quotedPrice = data_get($item->item_metadata, 'pricing.base_renewal_usd');
        if (! $current['renewal_available']
            || ! is_numeric($quotedPrice)
            || abs((float) $quotedPrice - $current['base_price_usd']) >= 0.01
            || ! $renewal->old_expires_at
            || ! $renewal->old_expires_at->equalTo($current['expires_at'])) {
            $this->cancelChangedOrder($order, $item, $renewal);

            throw new RuntimeException('The renewal price or eligibility changed. This unpaid quote was cancelled; return to My Services to request a current quote.');
        }
    }

    public function renew(int $renewalId, bool $reconcileOnly = false): void
    {
        $renewal = DomainRenewal::query()
            ->with(['orderItem.order.user', 'domainRegistration'])
            ->findOrFail($renewalId);
        $item = $renewal->orderItem;

        if ($renewal->status === 'completed') {
            return;
        }
        if (! $item || $item->item_type !== 'domain_renewal'
            || ! in_array($item->order?->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled'], true)
            || ! $item->order?->paid_at) {
            $this->fail($renewal, 'payment_not_verified', 'Domain renewal requires a verified paid order.');

            return;
        }

        $domain = strtolower((string) $item->domain_name);
        $registrar = $this->porkbun->getDomain($domain);
        if (! $registrar['successful']) {
            $this->markUnknown($renewal, 'registrar_lookup_uncertain', 'The registrar state could not be confirmed. Reconcile before taking another action.');

            return;
        }

        $details = data_get($registrar, 'json.response', $registrar['json']);
        $currentExpiry = $this->date(
            data_get($details, 'expireDate')
                ?? data_get($details, 'expirationDate')
                ?? data_get($details, 'expiresAt')
        );
        if ($currentExpiry && $renewal->old_expires_at && $currentExpiry->gt($renewal->old_expires_at)) {
            $this->complete($renewal, $currentExpiry, data_get($details, 'orderId'), data_get($details, 'requestId'));

            return;
        }

        if ($reconcileOnly || $renewal->attempted_at) {
            $this->markUnknown($renewal, 'renewal_outcome_unconfirmed', 'The registrar has not confirmed a later expiry. Do not retry the renewal; contact support for review.');

            return;
        }

        try {
            $quote = $this->quote($renewal->domainRegistration, $item->currency);
        } catch (RuntimeException $exception) {
            $this->fail($renewal, 'renewal_eligibility_failed', $exception->getMessage());

            return;
        }

        $quotedPrice = data_get($item->item_metadata, 'pricing.base_renewal_usd');
        if (! $quote['renewal_available'] || ! is_numeric($quotedPrice)
            || abs((float) $quotedPrice - $quote['base_price_usd']) >= 0.01
            || ! $renewal->old_expires_at
            || ! $renewal->old_expires_at->equalTo($quote['expires_at'])) {
            $this->fail($renewal, 'renewal_quote_changed', 'The registrar price or domain state changed after payment. Contact support; do not pay again.');

            return;
        }

        $locked = DB::transaction(function () use ($renewalId): ?DomainRenewal {
            $current = DomainRenewal::query()->lockForUpdate()->findOrFail($renewalId);
            if ($current->status === 'completed' || $current->attempted_at
                || ($current->status === 'processing' && $current->updated_at?->gt(now()->subMinutes(10)))) {
                return null;
            }

            $current->update(['status' => 'processing', 'attempted_at' => now()]);

            return $current->fresh();
        });
        if (! $locked) {
            return;
        }

        $result = $this->porkbun->renewDomain(
            $domain,
            (int) round($quote['base_price_usd'] * 100),
            'drypp-domain-renewal-'.$item->id
        );

        if (! $result['successful']) {
            if (isset($result['error']) || (int) ($result['http_status'] ?? 0) >= 500
                || in_array((int) ($result['http_status'] ?? 0), [408, 429], true)) {
                $this->markUnknown($locked, 'renewal_response_unknown', 'The registrar response was inconclusive. The renewal will be reconciled before any further action.');
            } else {
                $code = (string) data_get($result, 'json.code', 'renewal_rejected');
                $message = $code === 'RENEWAL_TOO_SOON'
                    ? 'The registrar does not allow this domain to be renewed yet. Contact support; do not pay again.'
                    : 'The registrar did not accept the renewal request. Contact support if you need help.';
                $this->fail($locked, $code, $message);
            }

            return;
        }

        $response = $result['json'];
        $newExpiry = $this->date(data_get($response, 'expirationDate'));
        if (! $newExpiry) {
            $verified = $this->porkbun->getDomain($domain);
            $verifiedDetails = data_get($verified, 'json.response', []);
            $newExpiry = $verified['successful']
                ? $this->date(data_get($verifiedDetails, 'expireDate')
                    ?? data_get($verifiedDetails, 'expirationDate')
                    ?? data_get($verifiedDetails, 'expiresAt'))
                : null;
        }

        if (! $newExpiry || ! $renewal->old_expires_at || ! $newExpiry->gt($renewal->old_expires_at)) {
            $this->markUnknown($locked, 'renewal_expiry_unconfirmed', 'The registrar accepted the request but has not confirmed the new expiry. Reconcile before taking any further action.');

            return;
        }

        $this->complete(
            $locked,
            $newExpiry,
            data_get($response, 'orderId'),
            data_get($response, 'requestId')
        );
    }

    private function complete(
        DomainRenewal $renewal,
        Carbon $newExpiry,
        mixed $registrarOrderId = null,
        mixed $requestId = null
    ): void {
        DB::transaction(function () use ($renewal, $newExpiry, $registrarOrderId, $requestId): void {
            $locked = DomainRenewal::query()->lockForUpdate()->findOrFail($renewal->id);
            if ($locked->status === 'completed') {
                return;
            }

            $locked->update([
                'status' => 'completed',
                'new_expires_at' => $newExpiry,
                'registrar_order_id' => $registrarOrderId ? (string) $registrarOrderId : $locked->registrar_order_id,
                'registrar_request_id' => $requestId ? (string) $requestId : $locked->registrar_request_id,
                'last_error_code' => null,
                'last_error_message' => null,
            ]);

            $registration = DomainRegistration::query()
                ->whereKey($locked->domain_registration_id)
                ->lockForUpdate()
                ->firstOrFail();
            $metadata = $registration->registrar_metadata ?? [];
            $metadata['last_renewed_at'] = now()->toIso8601String();
            $registration->update([
                'expires_at' => $newExpiry,
                'registrar_metadata' => $metadata,
            ]);

            UserService::query()->where('service_order_item_id', $registration->service_order_item_id)->update([
                'expires_at' => $newExpiry,
                'status' => 'active',
            ]);
            $locked->orderItem?->setFulfillmentStatus('fulfilled');
        });

        $renewal->refresh();
        if ($renewal->notification_sent_at) {
            return;
        }

        try {
            $user = $renewal->user;
            $domain = $renewal->orderItem?->domain_name;
            app(\App\Services\TransactionalNotificationService::class)->queue(
                $user,
                'domain-renewal-confirmed:'.$renewal->id,
                'domain_renewal_confirmation',
                'Domain renewed: '.$domain,
                [
                    "Your domain {$domain} has been renewed.",
                    'New expiry date: '.$newExpiry->format('d M Y'),
                ],
                'Manage your services',
                route('my-services.index'),
                ['domain_renewal_id' => $renewal->id],
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    private function fail(DomainRenewal $renewal, string $code, string $message): void
    {
        $renewal->update([
            'status' => 'failed',
            'last_error_code' => substr($code, 0, 100),
            'last_error_message' => $message,
        ]);
        $renewal->orderItem?->setFulfillmentStatus('renewal_failed');
    }

    private function markUnknown(DomainRenewal $renewal, string $code, string $message): void
    {
        $renewal->update([
            'status' => 'unknown',
            'last_error_code' => $code,
            'last_error_message' => $message,
        ]);
        $renewal->orderItem?->setFulfillmentStatus('renewal_unknown');
    }

    private function cancelChangedOrder(ServiceOrder $order, ServiceOrderItem $item, DomainRenewal $renewal): void
    {
        DB::transaction(function () use ($order, $item, $renewal): void {
            $lockedOrder = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($lockedOrder->status !== 'awaiting_payment') {
                return;
            }

            $metadata = $lockedOrder->metadata ?? [];
            $metadata['cancellation_reason'] = 'domain_renewal_quote_changed';
            $metadata['cancelled_at'] = now()->toIso8601String();
            $lockedOrder->update(['status' => 'cancelled', 'metadata' => $metadata]);
            $item->setFulfillmentStatus('cancelled');
            $renewal->update([
                'status' => 'quote_changed',
                'last_error_code' => 'renewal_quote_changed',
                'last_error_message' => 'The renewal quote changed before payment.',
            ]);
        });
    }

    private function tld(string $domain, array $supportedTlds): string
    {
        $matches = array_values(array_filter(
            $supportedTlds,
            fn ($candidate) => is_string($candidate) && str_ends_with($domain, '.'.strtolower($candidate))
        ));
        if ($matches !== []) {
            usort($matches, fn (string $left, string $right) => strlen($right) <=> strlen($left));

            return strtolower($matches[0]);
        }

        $position = strrpos($domain, '.');
        if ($position === false || $position === strlen($domain) - 1) {
            throw new RuntimeException('The domain extension could not be identified.');
        }

        return substr($domain, $position + 1);
    }

    private function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
