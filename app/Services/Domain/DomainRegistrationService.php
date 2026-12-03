<?php

namespace App\Services\Domain;

use App\Models\DomainRegistration;
use App\Models\ServiceOrderItem;
use App\Models\UserService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class DomainRegistrationService
{
    public function __construct(private readonly PorkbunClient $porkbun)
    {
    }

    public function register(int $registrationId, bool $reconcileOnly = false): void
    {
        $registration = DomainRegistration::query()
            ->with(['orderItem.order.user'])
            ->findOrFail($registrationId);
        $item = $registration->orderItem;

        if (! $item || $item->item_type !== 'domain_registration'
            || ! in_array($item->order?->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled'], true)
            || ! $item->order?->paid_at) {
            $this->fail($registration, 'payment_not_verified', 'Domain registration requires a verified paid order.');

            return;
        }

        if ($registration->status === 'registered') {
            $this->retryPostRegistrationTasks($registration, $item);

            return;
        }

        if (! is_array($registration->contact_data) || empty($registration->contact_data)) {
            $this->fail($registration, 'registrant_details_missing', 'Submit the required registrant details before registration.');

            return;
        }

        if ($registration->status === 'processing' && $registration->updated_at?->gt(now()->subMinutes(10))) {
            return;
        }

        $registration = DB::transaction(function () use ($registrationId) {
            $locked = DomainRegistration::query()->lockForUpdate()->findOrFail($registrationId);
            if ($locked->status === 'registered') {
                return $locked;
            }
            if ($locked->status === 'processing' && $locked->updated_at?->gt(now()->subMinutes(10))) {
                return null;
            }

            $locked->update(['status' => 'processing']);

            return $locked->fresh();
        });

        if (! $registration || $registration->status === 'registered') {
            return;
        }

        $domain = strtolower((string) $item->domain_name);
        $attemptedBefore = $registration->attempted_at !== null;

        $registrarState = $this->porkbun->getDomain($domain);
        if ($registrarState['successful']) {
            if (! $attemptedBefore) {
                $this->fail($registration, 'domain_already_in_registrar_account', 'The domain is already present in the registrar account and requires manual review.');

                return;
            }

            $this->completeRegistration($registration, $item, $registrarState['json']);
            return;
        }

        if (! $this->isConfirmedNotFound($registrarState)) {
            $this->markUnknown($registration, 'registrar_lookup_uncertain', 'Registrar state could not be confirmed. Reconcile before another registration attempt.');

            return;
        }

        if ($reconcileOnly) {
            $this->fail($registration, 'not_found_after_reconciliation', 'The registrar account does not currently show this domain. Review the order before requesting another attempt.');

            return;
        }

        $pricing = $this->porkbun->pricing();
        if (! $pricing['successful']) {
            $this->fail($registration, 'pricing_unavailable', 'Current registrar pricing could not be verified.');

            return;
        }
        $pricingData = data_get($pricing, 'json.response', []);
        $tld = $this->tld($domain, array_keys($pricingData));
        $tldPricing = data_get($pricingData, $tld);
        $currentTldPrice = data_get($tldPricing, 'registration.price', data_get($tldPricing, 'registration'));
        if (! is_numeric($currentTldPrice)) {
            $this->fail($registration, 'tld_pricing_unavailable', 'A current registration price was not returned for this extension.');

            return;
        }

        $requirements = $this->porkbun->registrationRequirements($tld);
        if (! $requirements['successful']) {
            $this->fail($registration, 'requirements_unavailable', 'Registrar requirements could not be verified.');

            return;
        }

        $requirementData = $requirements['json'];
        $requirementResponse = data_get($requirementData, 'response', []);
        if (! is_array($requirementResponse)) {
            $requirementResponse = [];
        }
        $apiRegisterable = data_get(
            $requirementData,
            'apiRegisterable',
            data_get($requirementResponse, 'apiRegisterable')
        );
        if (! in_array($apiRegisterable, [true, 'true', 'yes'], true)) {
            $code = in_array($apiRegisterable, [false, 'false', 'no'], true)
                ? 'tld_not_supported'
                : 'registration_eligibility_unknown';
            $message = $code === 'tld_not_supported'
                ? 'This domain extension cannot be registered through the registrar API.'
                : 'The registrar did not confirm that this extension is eligible for API registration.';
            $this->fail($registration, $code, $message);

            return;
        }

        if (! $this->hasSupportedRequirements($requirementData)) {
            $this->fail($registration, 'additional_requirements_unsupported', 'This domain extension requires information not supported by the current registration form.');

            return;
        }

        $availability = $this->porkbun->checkAvailability($domain);
        $availabilityData = data_get($availability, 'json.response', []);
        $available = strtolower((string) data_get($availabilityData, 'avail', data_get($availabilityData, 'availability', '')));
        $sandboxResponse = filter_var(data_get($availabilityData, 'sandbox', false), FILTER_VALIDATE_BOOLEAN);
        $sandboxConfigured = (bool) config('services.porkbun.sandbox', true);
        $sandboxMismatch = is_array($availabilityData) && array_key_exists('sandbox', $availabilityData)
            && $sandboxResponse !== $sandboxConfigured;
        if (! $availability['successful'] || ! in_array($available, ['yes', 'available'], true)
            || $sandboxMismatch) {
            $this->fail($registration, 'domain_unavailable', 'The domain is no longer available for registration.');

            return;
        }

        if ((bool) data_get($availabilityData, 'premium', false)) {
            $this->fail($registration, 'premium_domain', 'Premium domain registrations are not supported through this checkout.');

            return;
        }

        $quotedPrice = data_get($item->item_metadata, 'pricing.base_registration_usd');
        $currentPrice = data_get($availabilityData, 'price');
        if (data_get($item->item_metadata, 'pricing.registrar') !== 'porkbun'
            || (bool) data_get($item->item_metadata, 'pricing.premium', true)
            || ! is_numeric($quotedPrice) || ! is_numeric($currentPrice) || (float) $currentPrice <= 0
            || abs((float) $quotedPrice - (float) $currentPrice) >= 0.01
            || abs((float) $quotedPrice - (float) $currentTldPrice) >= 0.01) {
            $this->fail($registration, 'price_changed', 'The registrar price changed after checkout. Contact support before proceeding.');

            return;
        }

        $registration->update([
            'attempted_at' => now(),
            'last_error_code' => null,
            'last_error_message' => null,
        ]);
        $result = $this->porkbun->registerDomain(
            $domain,
            (int) round((float) $currentPrice * 100),
            'drypp-domain-registration-'.$item->id
        );

        if (! $result['successful']) {
            if (isset($result['error']) || (int) ($result['http_status'] ?? 0) >= 500
                || in_array((int) ($result['http_status'] ?? 0), [408, 429], true)) {
                $this->markUnknown($registration, 'registration_response_unknown', 'The registrar response was inconclusive. Reconcile registrar account state before retrying.');
            } else {
                $this->fail(
                    $registration,
                    (string) data_get($result, 'json.code', 'registration_rejected'),
                    'The registrar did not accept the domain registration request.'
                );
            }

            return;
        }

        $response = $result['json'];
        $registration->update([
            'registrar_order_id' => data_get($response, 'orderId', data_get($response, 'order_id')),
            'registrar_request_id' => data_get($response, 'requestId', data_get($response, 'request_id')),
            'registrar_metadata' => [
                'registration_response_status' => data_get($response, 'status'),
            ],
        ]);

        $domainState = $this->porkbun->getDomain($domain);
        if (! $domainState['successful']) {
            $this->markUnknown($registration, 'registration_details_pending', 'Registration was accepted, but the registrar has not confirmed domain details yet.');

            return;
        }

        $this->completeRegistration($registration, $item, $domainState['json']);
    }

    public function registrationJobFailed(int $registrationId, Throwable $exception): void
    {
        $registration = DomainRegistration::query()
            ->with(['orderItem.order.user'])
            ->findOrFail($registrationId);
        if ($registration->status === 'registered') {
            return;
        }

        report($exception);
        $this->markUnknown(
            $registration,
            'registration_job_failed',
            'The registrar response could not be confirmed. Reconcile before another registration attempt.'
        );
    }

    public function reconcile(int $registrationId): void
    {
        $this->register($registrationId, true);
    }

    private function completeRegistration(DomainRegistration $registration, ServiceOrderItem $item, array $registrarData): void
    {
        $details = data_get($registrarData, 'response', $registrarData);
        $registeredAt = $this->date(data_get($details, 'createDate', data_get($details, 'createdAt')));
        $expiresAt = $this->date(data_get($details, 'expireDate', data_get($details, 'expiresAt')));
        $domain = strtolower((string) $item->domain_name);

        if (! $expiresAt) {
            $this->markUnknown($registration, 'expiry_date_unavailable', 'Registrar confirmed the domain but has not returned its expiry date yet.');

            return;
        }

        DB::transaction(function () use ($registration, $item, $details, $registeredAt, $expiresAt): void {
            $locked = DomainRegistration::query()->lockForUpdate()->findOrFail($registration->id);
            $metadata = $locked->registrar_metadata ?? [];
            $metadata['contacts_synchronized'] = false;
            $metadata['registrar_domain_status'] = data_get($details, 'status');
            $locked->update([
                'status' => 'registered',
                'registered_at' => $registeredAt ?? now(),
                'expires_at' => $expiresAt,
                'last_error_code' => 'contact_sync_pending',
                'last_error_message' => 'Domain is registered; registrar contact synchronization is pending.',
                'registrar_metadata' => $metadata,
            ]);

            UserService::query()->where('service_order_item_id', $item->id)->update([
                'status' => 'pending_contact_sync',
                'started_at' => $registeredAt ?? now(),
                'expires_at' => $expiresAt,
            ]);
            $item->setFulfillmentStatus('contact_sync_pending');
        });

        $this->retryPostRegistrationTasks($registration->fresh(), $item);
    }

    private function retryPostRegistrationTasks(DomainRegistration $registration, ServiceOrderItem $item): void
    {
        $metadata = $registration->registrar_metadata ?? [];
        if (! is_array($registration->contact_data) || empty($registration->contact_data)) {
            $registration->update([
                'last_error_code' => 'registrant_details_missing',
                'last_error_message' => 'Domain is registered; submit registrant details to complete contact synchronization.',
            ]);

            return;
        }
        if (! ($metadata['contacts_synchronized'] ?? false)) {
            $contactSync = $this->porkbun->updateDomainContacts(
                strtolower((string) $item->domain_name),
                $this->registrarContacts($registration->contact_data),
                'drypp-domain-contacts-'.$item->id
            );
            $metadata['contacts_synchronized'] = (bool) $contactSync['successful'];
            $registration->update([
                'registrar_metadata' => $metadata,
                'last_error_code' => $contactSync['successful'] ? null : 'contact_sync_pending',
                'last_error_message' => $contactSync['successful']
                    ? null
                    : 'Domain is registered; registrar contact synchronization is pending. Contact support if this message remains.',
            ]);
            if ($contactSync['successful']) {
                UserService::query()->where('service_order_item_id', $item->id)->update([
                    'status' => 'active',
                    'started_at' => $registration->registered_at,
                    'expires_at' => $registration->expires_at,
                ]);
                $item->setFulfillmentStatus('fulfilled');
            }
        }

        if (! $registration->fresh()->notification_sent_at) {
            try {
                $user = $item->order->user;
                app(\App\Services\TransactionalNotificationService::class)->queue(
                    $user,
                    'domain-registration-success:'.$registration->id,
                    'domain_registration_success',
                    'Domain registered: '.$item->domain_name,
                    [
                        "Your domain {$item->domain_name} has been registered successfully.",
                        'Expiry date: '.$registration->expires_at->format('d M Y'),
                    ],
                    'Manage your services',
                    route('my-services.index'),
                    ['domain_registration_id' => $registration->id],
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    private function fail(DomainRegistration $registration, string $code, string $message): void
    {
        $registration->update([
            'status' => 'registration_failed',
            'last_error_code' => substr($code, 0, 100),
            'last_error_message' => $message,
        ]);
        $registration->orderItem?->setFulfillmentStatus('registration_failed');
        UserService::query()->where('service_order_item_id', $registration->service_order_item_id)
            ->update(['status' => 'registration_failed']);
        $this->queueRegistrationStatusNotification($registration, 'registration_failed');
    }

    private function markUnknown(DomainRegistration $registration, string $code, string $message): void
    {
        $registration->update([
            'status' => 'unknown',
            'last_error_code' => $code,
            'last_error_message' => $message,
        ]);
        $registration->orderItem?->setFulfillmentStatus('registration_unknown');
        UserService::query()->where('service_order_item_id', $registration->service_order_item_id)
            ->update(['status' => 'registration_unknown']);
        $this->queueRegistrationStatusNotification($registration, 'unknown');
    }

    private function queueRegistrationStatusNotification(DomainRegistration $registration, string $status): void
    {
        $item = $registration->orderItem;
        $order = $item?->order;
        $user = $order?->user;
        if (! $user || ! $order->paid_at) {
            return;
        }

        $errorCode = $registration->last_error_code ?: 'status_update';
        $isUnknown = $status === 'unknown';
        $lines = $isUnknown
            ? [
                "We could not yet confirm the registrar status for {$item->domain_name}. Our team will reconcile it.",
                'Your payment is recorded. Do not place another order or payment while this is being checked.',
            ]
            : [
                "We could not complete registration for {$item->domain_name}. Our team will review the issue.",
                'Your payment is recorded. Do not place another order or payment; contact support if you need help.',
            ];
        if (config('services.support_email')) {
            $lines[] = 'Support: '.config('services.support_email');
        }

        try {
            app(\App\Services\TransactionalNotificationService::class)->queue(
                $user,
                "domain-registration-{$status}:{$registration->id}:{$errorCode}",
                $isUnknown ? 'domain_registration_unknown' : 'domain_registration_failure',
                $isUnknown ? 'Domain registration update: '.$item->domain_name : 'Domain registration needs attention: '.$item->domain_name,
                $lines,
                'View My Services',
                route('my-services.index'),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function isConfirmedNotFound(array $result): bool
    {
        return (int) ($result['http_status'] ?? 0) === 404
            || in_array(strtoupper((string) data_get($result, 'json.code')), ['DOMAIN_NOT_FOUND', 'NOT_FOUND'], true);
    }

    private function hasSupportedRequirements(array $requirements): bool
    {
        $registryProperties = data_get($requirements, 'registryRequirements.properties', []);
        if (is_array($registryProperties) && $registryProperties !== []) {
            return false;
        }

        $required = data_get($requirements, 'registryRequirements.required', data_get($requirements, 'response.requiredFields', []));
        if (! is_array($required)) {
            return true;
        }

        $supported = ['name', 'email', 'phone', 'street', 'street2', 'city', 'state', 'zip', 'country'];
        foreach ($required as $field) {
            $name = is_array($field) ? (string) ($field['name'] ?? $field['field'] ?? '') : (string) $field;
            if ($name !== '' && ! in_array($name, $supported, true)) {
                return false;
            }
        }

        return true;
    }

    private function registrarContacts(array $contact): array
    {
        $registrant = [
            'name' => trim($contact['first_name'].' '.$contact['last_name']),
            'email' => $contact['email'],
            'phone' => $contact['phone'],
            'street' => $contact['address_1'],
            'city' => $contact['city'],
            'state' => $contact['state'],
            'zip' => $contact['postal_code'],
            'country' => strtoupper($contact['country']),
        ];
        if (! empty($contact['address_2'])) {
            $registrant['street2'] = $contact['address_2'];
        }
        if (! empty($contact['organization'])) {
            $registrant['organization'] = $contact['organization'];
        }

        return array_fill_keys(['registrant', 'admin', 'billing', 'technical'], $registrant);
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

    private function tld(string $domain, array $supportedTlds = []): string
    {
        $domain = strtolower($domain);
        $matchedTlds = array_values(array_filter(
            $supportedTlds,
            fn ($candidate) => is_string($candidate) && str_ends_with($domain, '.'.strtolower($candidate))
        ));
        if ($matchedTlds !== []) {
            usort($matchedTlds, fn (string $left, string $right) => strlen($right) <=> strlen($left));

            return strtolower($matchedTlds[0]);
        }

        $position = strrpos($domain, '.');
        if ($position === false || $position === strlen($domain) - 1) {
            throw new RuntimeException('The purchased domain has an invalid extension.');
        }

        return substr($domain, $position + 1);
    }
}
