<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\DomainRegistration;
use App\Models\DomainRenewal;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\UserService;
use App\Services\CartService;
use App\Services\Domain\PorkbunClient;
use App\Services\Domain\PorkbunRenewalService;
use App\Services\TransactionalNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

class DomainManagementController extends Controller
{
    public function show(
        UserService $service,
        Request $request,
        PorkbunClient $porkbun,
        PorkbunRenewalService $renewals,
        CartService $carts
    ) {
        $registration = $this->authorizeDomain($service, $request);
        $domain = strtolower((string) $service->identifier);
        $domainResult = $porkbun->getDomain($domain);
        $nameserversResult = $porkbun->getNameservers($domain);
        $recordsResult = $porkbun->retrieveDnsRecords($domain);
        $currencyChoices = $carts->supportedCurrencies();
        $currency = strtoupper((string) $request->query('currency', in_array('USD', $currencyChoices, true) ? 'USD' : ($currencyChoices[0] ?? '')));
        if (! in_array($currency, $currencyChoices, true)) {
            $currency = in_array('USD', $currencyChoices, true) ? 'USD' : ($currencyChoices[0] ?? '');
        }

        try {
            $renewalQuote = $currency !== '' ? $renewals->quote($registration, $currency) : null;
            $renewalError = null;
        } catch (RuntimeException $exception) {
            $renewalQuote = null;
            $renewalError = $exception->getMessage();
        }

        return view('user.services.domain-management', [
            'service' => $service,
            'registration' => $registration,
            'domainResult' => $domainResult,
            'nameservers' => $this->nameserverList($nameserversResult),
            'nameserversError' => $nameserversResult['successful'] ? null : $this->providerError('Nameservers could not be loaded.'),
            'records' => $this->recordList($recordsResult, $domain),
            'recordsError' => $recordsResult['successful'] ? null : $this->providerError('DNS records could not be loaded.'),
            'renewalQuote' => $renewalQuote,
            'renewalError' => $renewalError,
            'currencyChoices' => $currencyChoices,
            'currency' => $currency,
        ]);
    }

    public function createDnsRecord(UserService $service, Request $request, PorkbunClient $porkbun)
    {
        $this->authorizeDomain($service, $request);
        $data = $this->validateRecord($request, true);
        $record = [
            'name' => (string) ($data['name'] ?? ''),
            'type' => strtoupper($data['type']),
            'content' => trim($data['content']),
        ];
        $this->appendOptionalRecordFields($record, $data);
        $result = $porkbun->createDnsRecord(
            strtolower((string) $service->identifier),
            $record,
            $this->idempotencyKey($service, 'dns-create', $record)
        );

        return $this->writeResponse($result, 'DNS record created.', 'DNS record could not be created.');
    }

    public function updateDnsRecord(UserService $service, string $recordId, Request $request, PorkbunClient $porkbun)
    {
        $this->authorizeDomain($service, $request);
        $data = $this->validateRecord($request, false);
        $domain = strtolower((string) $service->identifier);
        try {
            $existingRecord = $this->findRecord($porkbun, $domain, $recordId);
            if (! $existingRecord) {
                abort(404);
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors(['domain' => $exception->getMessage()]);
        }
        if (strtoupper((string) ($existingRecord['type'] ?? '')) !== strtoupper($data['type'])) {
            return back()->withErrors(['domain' => 'The DNS record type cannot be changed. Create a new record with the desired type instead.']);
        }
        $record = [
            'name' => (string) ($data['name'] ?? ''),
            'type' => strtoupper($data['type']),
            'content' => trim($data['content']),
        ];
        $this->appendOptionalRecordFields($record, $data);
        $result = $porkbun->updateDnsRecord(
            $domain,
            $recordId,
            $record,
            $this->idempotencyKey($service, 'dns-edit-'.$recordId, $record)
        );

        return $this->writeResponse($result, 'DNS record updated.', 'DNS record could not be updated.');
    }

    public function deleteDnsRecord(UserService $service, string $recordId, Request $request, PorkbunClient $porkbun)
    {
        $this->authorizeDomain($service, $request);
        $request->validate([
            'confirm' => ['accepted'],
        ]);
        $domain = strtolower((string) $service->identifier);
        try {
            if (! $this->findRecord($porkbun, $domain, $recordId)) {
                abort(404);
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors(['domain' => $exception->getMessage()]);
        }
        $result = $porkbun->deleteDnsRecord(
            $domain,
            $recordId,
            $this->idempotencyKey($service, 'dns-delete-'.$recordId)
        );

        return $this->writeResponse($result, 'DNS record deleted.', 'DNS record could not be deleted.');
    }

    public function updateNameservers(UserService $service, Request $request, PorkbunClient $porkbun)
    {
        $this->authorizeDomain($service, $request);
        $data = $request->validate([
            'nameservers' => ['required', 'array', 'min:2', 'max:12'],
            'nameservers.*' => ['nullable', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\\.)+[a-z]{2,63}$/i'],
            'confirm' => ['accepted'],
        ]);
        $nameservers = array_values(array_unique(array_map(
            fn (string $nameserver) => strtolower(trim($nameserver)),
            array_filter($data['nameservers'], fn ($nameserver) => is_string($nameserver) && trim($nameserver) !== '')
        )));
        if (count($nameservers) < 2) {
            return back()->withErrors(['nameservers' => 'Enter at least two unique nameservers.']);
        }

        $result = $porkbun->updateNameservers(
            strtolower((string) $service->identifier),
            $nameservers,
            $this->idempotencyKey($service, 'nameservers', $nameservers)
        );

        return $this->writeResponse($result, 'Nameservers updated.', 'Nameservers could not be updated.');
    }

    public function renew(
        UserService $service,
        Request $request,
        PorkbunRenewalService $renewals,
        CartService $carts,
        TransactionalNotificationService $notifications
    ) {
        $registration = $this->authorizeDomain($service, $request);
        $supportedCurrencies = $carts->supportedCurrencies();
        $data = $request->validate([
            'currency' => ['required', Rule::in($supportedCurrencies)],
            'consent' => ['accepted'],
        ]);

        try {
            $quote = $renewals->quote($registration, $data['currency']);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['renewal' => $exception->getMessage()]);
        }
        if (! $quote['renewal_available']) {
            return back()->withErrors([
                'renewal' => 'The registrar does not allow this domain to be renewed before '.$quote['renewal_available_at']->format('d M Y').'.',
            ]);
        }

        try {
            $order = DB::transaction(function () use ($service, $registration, $quote) {
                $lockedRegistration = DomainRegistration::query()
                    ->whereKey($registration->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($lockedRegistration->status !== 'registered') {
                    throw new RuntimeException('This domain is no longer available for renewal.');
                }

                $pendingOrder = ServiceOrder::query()
                    ->where('user_id', $service->user_id)
                    ->where('domain_name', $service->identifier)
                    ->where('service_type', 'domain_renewal')
                    ->where('status', 'awaiting_payment')
                    ->where('expires_at', '>', now())
                    ->latest('id')
                    ->first();
                if ($pendingOrder) {
                    return $pendingOrder;
                }

                $currency = $quote['currency'];
                $total = $quote['selling_price'];
                $order = ServiceOrder::create([
                    'user_id' => $service->user_id,
                    'order_number' => 'DRY-'.Str::upper(Str::random(10)),
                    'service_type' => 'domain_renewal',
                    'domain_name' => $quote['domain'],
                    'amount_ngn' => $currency === 'NGN' ? (int) round($total) : 0,
                    'amount' => $total,
                    'currency' => $currency,
                    'status' => 'awaiting_payment',
                    'expires_at' => now()->addMinutes(max(1, (int) config('services.paystack.order_expiry_minutes', 30))),
                    'metadata' => [
                        'checkout_source' => 'domain_renewal',
                        'domain_registration_id' => $lockedRegistration->id,
                        'price_snapshot' => [
                            'base_currency' => 'USD',
                            'base_total' => $quote['base_price_usd'],
                            'selling_total' => $total,
                            'currency' => $currency,
                            'exchange_rate' => $quote['exchange_rate'],
                            'quoted_at' => now()->toIso8601String(),
                        ],
                    ],
                ]);
                $item = ServiceOrderItem::create([
                    'service_order_id' => $order->id,
                    'item_type' => 'domain_renewal',
                    'domain_name' => $quote['domain'],
                    'provider' => 'porkbun',
                    'quantity' => 1,
                    'billing_period' => 'yearly',
                    'unit_price' => $total,
                    'line_total' => $total,
                    'currency' => $currency,
                    'item_metadata' => [
                        'base_price' => $quote['base_price_usd'],
                        'base_price_usd' => $quote['base_price_usd'],
                        'base_currency' => 'USD',
                        'selling_price' => $total,
                        'currency' => $currency,
                        'exchange_rate' => $quote['exchange_rate'],
                        'quoted_at' => now()->toIso8601String(),
                        'renewal_of_service_id' => $service->id,
                        'pricing' => [
                            'registrar' => 'porkbun',
                            'base_renewal_usd' => $quote['base_price_usd'],
                            'markup_percent' => $quote['markup_percent'],
                            'provider_quote' => $quote['provider_quote'],
                            'premium' => false,
                        ],
                        'renewal' => [
                            'domain_registration_id' => $lockedRegistration->id,
                            'old_expires_at' => $quote['expires_at']->toIso8601String(),
                        ],
                    ],
                    'fulfillment_status' => 'awaiting_payment',
                ]);

                DomainRenewal::create([
                    'service_order_item_id' => $item->id,
                    'domain_registration_id' => $lockedRegistration->id,
                    'user_id' => $service->user_id,
                    'status' => 'awaiting_payment',
                    'old_expires_at' => $quote['expires_at'],
                ]);
                $lockedRegistration->update(['expires_at' => $quote['expires_at']]);
                UserService::query()->whereKey($service->id)->update(['expires_at' => $quote['expires_at']]);

                return $order;
            });
        } catch (RuntimeException $exception) {
            return back()->withErrors(['renewal' => $exception->getMessage()]);
        }

        $notifications->queue(
            $request->user(),
            'order-created:'.$order->id,
            'order_created',
            'Domain renewal order created — '.$order->order_number,
            [
                "Renewal order {$order->order_number} was created for {$order->domain_name}.",
                'Total: '.$order->formattedAmount(),
                'The registrar will renew the domain only after payment is verified.',
            ],
            'Review and pay',
            route('checkout.show', $order),
        );

        return redirect()->route('checkout.show', $order)
            ->with('status', 'Review and pay for this renewal through Paystack. Porkbun will renew the domain only after payment is verified.');
    }

    private function authorizeDomain(UserService $service, Request $request): DomainRegistration
    {
        abort_unless($service->user_id === $request->user()->id
            && $service->service_type === 'domain'
            && $service->status === 'active'
            && $service->orderItem?->item_type === 'domain_registration', 404);

        $registration = $service->domainRegistration;
        abort_unless($registration && $registration->status === 'registered', 404);

        return $registration;
    }

    private function validateRecord(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['nullable', 'string', 'max:253', 'regex:/^(?:\\*|[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)(?:\\.(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?))*$/i'],
            'type' => $creating
                ? ['required', Rule::in(['A', 'AAAA', 'CNAME', 'ALIAS', 'MX', 'TXT', 'SRV', 'CAA'])]
                : ['required', 'string', 'max:20', 'regex:/^[A-Z]+$/i'],
            'content' => ['required', 'string', 'max:2048'],
            'ttl' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'prio' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'notes' => ['nullable', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ]);
    }

    private function appendOptionalRecordFields(array &$record, array $data): void
    {
        foreach (['ttl', 'prio', 'notes'] as $field) {
            if (array_key_exists($field, $data) && $data[$field] !== null && $data[$field] !== '') {
                $record[$field] = $data[$field];
            }
        }
    }

    private function findRecord(PorkbunClient $porkbun, string $domain, string $recordId): ?array
    {
        $result = $porkbun->retrieveDnsRecords($domain);
        if (! $result['successful']) {
            throw new RuntimeException('DNS records could not be checked. Please try again later.');
        }

        foreach ($this->recordList($result, $domain) as $record) {
            if ((string) data_get($record, 'id') === $recordId) {
                return $record;
            }
        }

        return null;
    }

    private function recordList(array $result, string $domain): array
    {
        $records = data_get($result, 'json.records', data_get($result, 'json.response.records', data_get($result, 'json.response', [])));
        if (! is_array($records) || ! array_is_list($records)) {
            return [];
        }

        foreach ($records as &$record) {
            if (! is_array($record)) {
                continue;
            }
            $name = trim((string) ($record['name'] ?? ''));
            if ($name !== '' && $domain !== '' && strtolower($name) === strtolower($domain)) {
                $record['name'] = '';
            } elseif ($name !== '' && $domain !== '' && str_ends_with(strtolower($name), '.'.strtolower($domain))) {
                $record['name'] = substr($name, 0, -strlen($domain) - 1);
            }
        }
        unset($record);

        return array_values(array_filter($records, 'is_array'));
    }

    private function nameserverList(array $result): array
    {
        $nameservers = data_get($result, 'json.ns', data_get($result, 'json.response.ns', data_get($result, 'json.response', [])));

        return is_array($nameservers) ? array_values(array_filter($nameservers, 'is_string')) : [];
    }

    private function idempotencyKey(UserService $service, string $operation, array $payload = []): string
    {
        return 'drypp-domain-'.$service->service_order_item_id.'-'.$operation.'-'.substr(hash('sha256', json_encode($payload)), 0, 48);
    }

    private function writeResponse(array $result, string $successMessage, string $failureMessage)
    {
        if (! $result['successful']) {
            return back()->withErrors(['domain' => $failureMessage.' Please retry or contact support if the issue continues.']);
        }

        $warnings = data_get($result, 'json.warnings', []);
        $message = $successMessage;
        if (is_array($warnings) && $warnings !== []) {
            $message .= ' Provider warning: '.implode(' ', array_map('strval', $warnings));
        }

        return back()->with('status', $message);
    }

    private function providerError(string $message): string
    {
        return $message.' Please refresh or contact support if the issue continues.';
    }
}
