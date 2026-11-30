<?php

namespace App\Jobs;

use App\Models\HostingAccount;
use App\Models\ServiceOrderItem;
use App\Models\UserService;
use App\Services\Hosting\WhmApiClient;
use App\Services\Hosting\WhmApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ProvisionHostingAccount implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public array $backoff = [60, 300, 900, 1800];

    public int $timeout = 90;

    public function __construct(
        public int $hostingAccountId,
        public bool $reconcileOnly = false
    ) {}

    public function middleware(): array
    {
        return [(new WithoutOverlapping('hosting-account-'.$this->hostingAccountId))->expireAfter(180)];
    }

    public function handle(WhmApiClient $whm): void
    {
        $account = HostingAccount::with(['user', 'package', 'server', 'order', 'orderItem'])
            ->findOrFail($this->hostingAccountId);

        if ($account->status === 'active' && $account->cpanel_username) {
            $this->syncLocalActivation($account);
            $this->notifyCustomer($account);

            return;
        }

        $this->assertPaidOrder($account);
        $this->assertProvisioningConfiguration($account);
        $account = $this->reserveUsername($account);

        $existing = $this->lookupByUsername($whm, $account->cpanel_username);
        if ($existing) {
            $this->assertMatchingAccount($existing, $account);
            $this->markProvisioned($account, $existing, ['reconciled_existing_account' => true]);

            return;
        }

        $existing = $this->lookupByDomain($whm, $account->domain_name);
        if ($existing) {
            $this->assertMatchingAccount($existing, $account);
            $this->markProvisioned($account, $existing, ['reconciled_existing_account' => true]);

            return;
        }

        if ($this->reconcileOnly) {
            $this->recordConfirmedAbsence($account);

            return;
        }

        $packageName = trim((string) $account->package->whm_package_name);
        try {
            $created = $whm->createAccount([
                'username' => $account->cpanel_username,
                'domain' => $account->domain_name,
                'password' => Str::random(40),
                'contactemail' => $account->user->email,
                'pkgname' => $packageName,
            ]);
        } catch (WhmApiException $exception) {
            if ($exception->category === 'domain_exists') {
                $existing = $this->lookupByDomain($whm, $account->domain_name);
                if ($existing) {
                    $this->assertMatchingAccount($existing, $account);
                    $this->markProvisioned($account, $existing, ['reconciled_after_domain_conflict' => true]);

                    return;
                }
            }

            throw $exception;
        }

        $createdAccount = data_get($created, 'data', []);
        $createdAccount = is_array($createdAccount) ? $createdAccount : [];
        $createdAccount['user'] = $createdAccount['user'] ?? $account->cpanel_username;
        $createdAccount['domain'] = $createdAccount['domain'] ?? $account->domain_name;
        $this->markProvisioned($account, $createdAccount, [
            'whm_package' => $packageName,
            'created_at' => now()->toIso8601String(),
        ]);
    }

    private function assertPaidOrder(HostingAccount $account): void
    {
        if (! $account->user || ! $account->package || ! $account->order
            || ! in_array($account->order->status, ['paid', 'processing', 'partially_fulfilled', 'fulfilled'], true)) {
            throw new RuntimeException('Hosting account provisioning requires a verified paid order and valid customer/package records.');
        }

        if ($account->orderItem
            && ($account->orderItem->item_type !== 'hosting'
                || $account->orderItem->service_order_id !== $account->service_order_id
                || $account->orderItem->hosting_package_id !== $account->hosting_package_id
                || strtolower((string) $account->orderItem->domain_name) !== strtolower((string) $account->domain_name))) {
            throw new RuntimeException('The hosting account does not match its paid order item.');
        }
    }

    private function assertProvisioningConfiguration(HostingAccount $account): void
    {
        $domain = strtolower(trim((string) $account->domain_name));
        if (strlen($domain) > 253 || ! filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || ! str_contains($domain, '.')) {
            throw new RuntimeException('The hosting domain is invalid.');
        }
        if (! preg_match('/^[a-z0-9_-]{1,100}$/i', trim((string) $account->package->whm_package_name))) {
            throw new WhmApiException('package_unavailable', 'This hosting package does not have an exact WHM package mapping.');
        }
        if (! $account->server || ! $account->server->is_active || $account->server->provider !== 'verpex') {
            throw new RuntimeException('The assigned Verpex hosting server is unavailable.');
        }

        $countedStatuses = ['pending_provisioning', 'active', 'suspended'];
        $isCurrentlyCounted = in_array($account->status, $countedStatuses, true);
        $totalAccounts = HostingAccount::query()
            ->where('hosting_server_id', $account->server->id)
            ->whereIn('status', $countedStatuses)
            ->count() + ($isCurrentlyCounted ? 0 : 1);
        $packageAccounts = HostingAccount::query()
            ->where('hosting_server_id', $account->server->id)
            ->where('hosting_package_id', $account->package->id)
            ->whereIn('status', $countedStatuses)
            ->count() + ($isCurrentlyCounted ? 0 : 1);
        $packageLimit = (int) data_get(
            $account->server->package_capacity,
            $account->package->slug,
            $account->package->max_accounts_per_server
        );
        if ($totalAccounts > (int) $account->server->max_accounts || $packageAccounts > $packageLimit) {
            throw new RuntimeException('The assigned hosting server or package is over its configured account capacity.');
        }
    }

    private function reserveUsername(HostingAccount $account): HostingAccount
    {
        if ($account->cpanel_username) {
            return $account;
        }

        return DB::transaction(function () use ($account): HostingAccount {
            $locked = HostingAccount::query()->lockForUpdate()->findOrFail($account->id);
            if ($locked->cpanel_username) {
                return $locked->fresh(['user', 'package', 'server', 'order', 'orderItem']);
            }

            do {
                $username = 'dr'.Str::lower(Str::random(8));
            } while (HostingAccount::query()->where('cpanel_username', $username)->exists());

            $locked->update([
                'cpanel_username' => $username,
                'provisioning_mode' => 'automatic',
                'status' => 'pending_provisioning',
            ]);

            return $locked->fresh(['user', 'package', 'server', 'order', 'orderItem']);
        });
    }

    private function lookupByUsername(WhmApiClient $whm, string $username): ?array
    {
        try {
            return $this->accountFromSummary($whm->accountSummary($username));
        } catch (WhmApiException $exception) {
            if ($exception->category === 'account_not_found') {
                return null;
            }

            throw $exception;
        }
    }

    private function lookupByDomain(WhmApiClient $whm, string $domain): ?array
    {
        try {
            return $this->accountFromSummary($whm->accountSummaryByDomain($domain));
        } catch (WhmApiException $exception) {
            if ($exception->category === 'account_not_found') {
                return null;
            }

            throw $exception;
        }
    }

    private function accountFromSummary(array $summary): ?array
    {
        $accounts = data_get($summary, 'data.acct', data_get($summary, 'acct'));
        if (! is_array($accounts) || ! array_is_list($accounts) || count($accounts) !== 1 || ! is_array($accounts[0])) {
            throw new WhmApiException('invalid_response', 'WHM account summary did not identify one account.');
        }

        return $accounts[0];
    }

    private function assertMatchingAccount(array $providerAccount, HostingAccount $account): void
    {
        $providerUsername = strtolower((string) data_get($providerAccount, 'user', ''));
        $providerDomain = strtolower((string) data_get($providerAccount, 'domain', ''));
        if ($providerUsername !== strtolower((string) $account->cpanel_username)
            || $providerDomain !== strtolower((string) $account->domain_name)) {
            throw new RuntimeException('WHM found an account that does not match the reserved username and domain.');
        }
    }

    private function recordConfirmedAbsence(HostingAccount $account): void
    {
        $metadata = $account->provider_metadata ?? [];
        $metadata['reconciliation'] = [
            'result' => 'account_absent_confirmed',
            'checked_at' => now()->toIso8601String(),
        ];
        $metadata['last_error_code'] = 'account_not_found';
        $metadata['last_error'] = 'WHM confirmed no account exists. A retry can safely attempt creation.';
        $account->update([
            'status' => 'provisioning_failed',
            'provider_metadata' => $metadata,
        ]);
        UserService::query()
            ->where('service_order_id', $account->service_order_id)
            ->where('service_type', 'hosting')
            ->when(
                $account->service_order_item_id,
                fn ($query) => $query->where('service_order_item_id', $account->service_order_item_id),
                fn ($query) => $query->where('identifier', $account->domain_name)
            )
            ->update(['status' => 'provisioning_failed', 'updated_at' => now()]);
        if ($account->service_order_item_id) {
            ServiceOrderItem::find($account->service_order_item_id)?->setFulfillmentStatus('provisioning_failed');
        }
    }

    private function markProvisioned(HostingAccount $account, array $whmData, array $extra = []): void
    {
        $safeProviderData = array_filter([
            'ip_address' => $this->safeString(data_get($whmData, 'ip')),
            'nameserver' => $this->safeString(data_get($whmData, 'nameserver')),
        ]);
        $usage = array_filter([
            'disk_used_mib' => $this->safeUsageValue(data_get($whmData, 'diskused')),
            'disk_limit_mib' => $this->safeUsageValue(data_get($whmData, 'disklimit'), true),
        ], fn ($value) => $value !== null);
        if ($usage !== []) {
            $safeProviderData['usage'] = $usage;
        }
        $billingPeriod = $account->orderItem?->billing_period ?: $account->package?->billing_cycle;

        DB::transaction(function () use ($account, $whmData, $extra, $safeProviderData, $billingPeriod): void {
            $lockedAccount = HostingAccount::query()->lockForUpdate()->findOrFail($account->id);
            $metadata = $lockedAccount->provider_metadata ?? [];
            $activatedAt = $lockedAccount->activated_at ?: now();
            $expiresAt = $lockedAccount->expires_at ?: $this->expiryFromBillingPeriod($activatedAt, $billingPeriod);
            $metadata = array_merge($metadata, $safeProviderData, $extra, [
                'provider' => 'verpex_whm',
                'activated_at' => $metadata['activated_at'] ?? $activatedAt->toIso8601String(),
            ]);
            unset(
                $metadata['last_error'],
                $metadata['last_error_code'],
                $metadata['failed_at'],
                $metadata['whm_result'],
                $metadata['password'],
                $metadata['cpanel_password'],
                $metadata['root_password'],
                $metadata['api_token'],
                $metadata['reconciliation']
            );

            $lockedAccount->forceFill([
                'status' => 'active',
                'provisioning_mode' => 'automatic',
                'external_account_id' => (string) (data_get($whmData, 'user') ?: $lockedAccount->cpanel_username),
                'activated_at' => $activatedAt,
                'expires_at' => $expiresAt,
                'provider_metadata' => $metadata,
            ])->save();
        });

        $account->refresh();
        $this->syncLocalActivation($account);
        $this->notifyCustomer($account);
    }

    private function syncLocalActivation(HostingAccount $account): void
    {
        $activatedAt = $account->activated_at ?: now();
        $billingPeriod = $account->orderItem?->billing_period ?: $account->package?->billing_cycle;
        $expiresAt = $account->expires_at ?: $this->expiryFromBillingPeriod($activatedAt, $billingPeriod);
        if (! $account->activated_at || (! $account->expires_at && $expiresAt)) {
            $account->update([
                'activated_at' => $activatedAt,
                'expires_at' => $expiresAt,
            ]);
            $account->refresh();
        }
        if (! $account->expires_at) {
            Log::warning('Active hosting account has no expiry date because its billing period is unknown.', [
                'hosting_account_id' => $account->id,
                'service_order_item_id' => $account->service_order_item_id,
            ]);
        }

        $serviceQuery = UserService::query()
            ->where('user_id', $account->user_id)
            ->where('service_order_id', $account->service_order_id)
            ->where('service_type', 'hosting');
        if ($account->service_order_item_id) {
            $serviceQuery->where('service_order_item_id', $account->service_order_item_id);
        } else {
            $serviceQuery->where('identifier', $account->domain_name);
        }
        foreach ($serviceQuery->get() as $service) {
            $metadata = $service->metadata ?? [];
            $metadata['cpanel_username'] = $account->cpanel_username;
            $attributes = [
                'status' => 'active',
                'started_at' => $service->started_at ?: $account->activated_at ?: now(),
                'metadata' => $metadata,
            ];
            if ($account->expires_at) {
                $attributes['expires_at'] = $account->expires_at;
            }
            $service->update($attributes);
        }

        if ($account->service_order_item_id) {
            ServiceOrderItem::find($account->service_order_item_id)?->setFulfillmentStatus('fulfilled');
        } elseif ($account->order && ! $account->order->items()->exists()) {
            $account->order->update(['status' => 'fulfilled']);
        }
    }

    private function expiryFromBillingPeriod(Carbon $activatedAt, ?string $billingPeriod): ?Carbon
    {
        return match ($billingPeriod) {
            'monthly' => $activatedAt->copy()->addMonthNoOverflow(),
            'quarterly' => $activatedAt->copy()->addMonthsNoOverflow(3),
            'yearly' => $activatedAt->copy()->addYearNoOverflow(),
            default => null,
        };
    }

    private function notifyCustomer(HostingAccount $account): void
    {
        if ($account->activation_notified_at || ! $account->user) {
            return;
        }

        app(\App\Services\TransactionalNotificationService::class)->queue(
            $account->user,
            'hosting-provisioned:'.$account->id,
            'hosting_provisioned',
            'Hosting activated: '.$account->domain_name,
            [
                "Your hosting account for {$account->domain_name} is active.",
                'cPanel username: '.$account->cpanel_username,
                'For security, the generated cPanel password is never sent by email. Sign in to Drypp and open My Services to launch secure cPanel access.',
            ],
            'Open My Services',
            route('my-services.index'),
            ['hosting_account_id' => $account->id],
        );
    }

    private function safeString(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        return Str::limit(trim($value), 255, '');
    }

    private function safeUsageValue(mixed $value, bool $allowUnlimited = false): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);
        if ($allowUnlimited && strtolower($value) === 'unlimited') {
            return 'unlimited';
        }
        if (! preg_match('/^\d+(?:\.\d+)?(?:\s*(?:mib|mb|m))?$/i', $value)) {
            return null;
        }

        return preg_replace('/\s*(?:mib|mb|m)$/i', '', $value);
    }

    public function failed(Throwable $exception): void
    {
        $account = HostingAccount::find($this->hostingAccountId);
        if (! $account || $account->status === 'active') {
            return;
        }
        $account->loadMissing(['user', 'order']);

        $category = $exception instanceof WhmApiException ? $exception->category : 'provisioning_error';
        $metadata = $account->provider_metadata ?? [];
        $metadata['last_error_code'] = $category;
        $metadata['last_error'] = match ($category) {
            'authentication_failed' => 'WHM authentication failed. Verify the server credentials.',
            'permission_denied' => 'The WHM API token does not have permission for this operation.',
            'network_error', 'service_outage', 'service_busy' => 'WHM could not be reached. Reconcile before retrying.',
            'domain_exists' => 'The domain already exists on the WHM server. Reconcile the account before retrying.',
            'package_unavailable' => 'The mapped WHM package is unavailable or not configured.',
            default => 'Hosting provisioning failed. Check the WHM configuration and reconcile the account.',
        };
        $metadata['failed_at'] = now()->toIso8601String();
        unset($metadata['dispatch_error']);
        $account->update([
            'status' => 'provisioning_failed',
            'provisioning_mode' => 'automatic',
            'provider_metadata' => $metadata,
        ]);

        $serviceQuery = UserService::query()
            ->where('user_id', $account->user_id)
            ->where('service_order_id', $account->service_order_id)
            ->where('service_type', 'hosting');
        if ($account->service_order_item_id) {
            $serviceQuery->where('service_order_item_id', $account->service_order_item_id);
        } else {
            $serviceQuery->where('identifier', $account->domain_name);
        }
        $serviceQuery->update(['status' => 'provisioning_failed', 'updated_at' => now()]);

        if ($account->service_order_item_id) {
            ServiceOrderItem::find($account->service_order_item_id)?->setFulfillmentStatus('provisioning_failed');
        } elseif ($account->order && ! $account->order->items()->exists()) {
            $account->order->update(['status' => 'processing']);
        }

        if ($account->user && $account->order?->paid_at) {
            app(\App\Services\TransactionalNotificationService::class)->queue(
                $account->user,
                'hosting-provisioning-failure:'.$account->id.':'.$metadata['failed_at'],
                'hosting_provisioning_failure',
                'Hosting setup needs attention: '.$account->domain_name,
                [
                    "We could not complete hosting setup for {$account->domain_name} yet.",
                    'Your payment is confirmed. Our team will review the issue; you do not need to pay again.',
                    'Contact support if you need help.',
                ],
                'View My Services',
                route('my-services.index'),
            );
        }
    }
}
