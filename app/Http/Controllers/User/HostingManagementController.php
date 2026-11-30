<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\HostingAccount;
use App\Models\HostingManagementActivity;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\UserService;
use App\Services\Hosting\WhmApiClient;
use App\Services\Hosting\WhmApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class HostingManagementController extends Controller
{
    private const CPANEL_FEATURES = [
        'domains' => [
            'title' => 'Domains and subdomains',
            'description' => 'Add, remove, and manage domains in cPanel.',
            'app' => 'Domains_SubDomains',
        ],
        'addon-domains' => [
            'title' => 'Addon domains',
            'description' => 'Manage additional hosted domains.',
            'app' => 'Domains_AddonDomains',
        ],
        'email' => [
            'title' => 'Email accounts',
            'description' => 'Manage mailboxes, storage, and email passwords.',
            'app' => 'Email_Accounts',
        ],
        'databases' => [
            'title' => 'MySQL databases',
            'description' => 'Create and manage databases.',
            'app' => 'Database_MySQL',
        ],
        'database-users' => [
            'title' => 'Database users',
            'description' => 'Manage database users and their permissions.',
            'app' => 'Database_MySQL',
        ],
        'ftp' => [
            'title' => 'FTP accounts',
            'description' => 'Manage FTP accounts and access.',
            'app' => null,
        ],
        'file-manager' => [
            'title' => 'File Manager',
            'description' => 'Browse and manage your hosting files.',
            'app' => 'FileManager_Home',
        ],
        'ssl' => [
            'title' => 'SSL status and activation',
            'description' => 'Review SSL status and available activation options.',
            'app' => null,
        ],
        'backups' => [
            'title' => 'Backups',
            'description' => 'Review and manage available backups.',
            'app' => 'Backups_Home',
        ],
        'password' => [
            'title' => 'Password management',
            'description' => 'Change the cPanel account password securely in cPanel.',
            'app' => 'Password_Change',
        ],
    ];

    public function show(UserService $service, Request $request, WhmApiClient $whm)
    {
        $account = $this->ownedAccount($service, $request);
        $usage = ['diskusage' => null, 'bandwidthusage' => null];
        $usageError = null;
        $cpanelHost = $this->cpanelHost($account->server?->hostname);

        if ($this->isActive($service, $account)) {
            try {
                $usage = $this->normalizeUsage($whm->cpanelUsage($account->cpanel_username));
            } catch (WhmApiException $exception) {
                $usageError = 'Usage statistics are temporarily unavailable. Please try again or contact support.';
                Log::warning('Customer cPanel usage lookup failed.', [
                    'hosting_account_id' => $account->id,
                    'user_id' => $request->user()->id,
                    'error_code' => $exception->category,
                ]);
            } catch (\RuntimeException $exception) {
                $usageError = 'Usage statistics are temporarily unavailable. Please try again or contact support.';
                Log::error('Customer cPanel usage lookup could not be configured.', [
                    'hosting_account_id' => $account->id,
                    'user_id' => $request->user()->id,
                ]);
            }
        }

        return view('user.services.hosting-management', [
            'service' => $service,
            'account' => $account,
            'cpanelHost' => $cpanelHost,
            'cpanelReady' => $this->isActive($service, $account) && $cpanelHost !== null,
            'features' => self::CPANEL_FEATURES,
            'usage' => $usage,
            'usageError' => $usageError,
            'supportEmail' => config('services.support_email'),
        ]);
    }

    public function sso(
        UserService $service,
        string $feature,
        Request $request,
        WhmApiClient $whm
    ) {
        $account = $this->ownedAccount($service, $request);
        abort_unless($this->isActive($service, $account), 404);
        abort_unless(isset(self::CPANEL_FEATURES[$feature]), 404);

        $expectedHost = $this->cpanelHost($account->server?->hostname);
        abort_unless($expectedHost !== null, 404);

        $activity = HostingManagementActivity::create([
            'user_id' => $request->user()->id,
            'hosting_account_id' => $account->id,
            'action' => 'cpanel_sso',
            'result' => 'started',
            'metadata' => ['feature' => $feature],
        ]);

        try {
            $app = self::CPANEL_FEATURES[$feature]['app'];
            $session = $whm->createCpanelUserSession(
                $account->cpanel_username,
                $app,
                $expectedHost
            );
            $url = $this->verifiedSsoUrl($session, $expectedHost);
            $activity->update(['result' => 'success']);

            $response = redirect()->away($url);
            $response->headers->set('Cache-Control', 'private, no-store, no-cache, max-age=0');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Referrer-Policy', 'no-referrer');

            return $response;
        } catch (\RuntimeException $exception) {
            $errorCode = $exception instanceof WhmApiException
                ? $exception->category
                : 'configuration_error';
            $activity->update([
                'result' => 'failed',
                'metadata' => ['feature' => $feature, 'error_code' => $errorCode],
            ]);
            Log::warning('Customer cPanel SSO session creation failed.', [
                'hosting_account_id' => $account->id,
                'user_id' => $request->user()->id,
                'feature' => $feature,
                'error_code' => $errorCode,
            ]);

            return back()->withErrors([
                'hosting' => 'We could not start a secure cPanel session. Please try again or contact support.',
            ]);
        }
    }

    private function ownedAccount(UserService $service, Request $request): HostingAccount
    {
        abort_unless(
            (int) $service->user_id === (int) $request->user()->id
                && $service->service_type === 'hosting'
                && $service->service_order_item_id,
            404
        );

        $order = ServiceOrder::query()
            ->whereKey($service->service_order_id)
            ->where('user_id', $request->user()->id)
            ->whereIn('status', ['paid', 'processing', 'partially_fulfilled', 'fulfilled'])
            ->firstOrFail();

        ServiceOrderItem::query()
            ->whereKey($service->service_order_item_id)
            ->where('service_order_id', $order->id)
            ->where('item_type', 'hosting')
            ->firstOrFail();

        return HostingAccount::query()
            ->where('user_id', $request->user()->id)
            ->where('service_order_id', $order->id)
            ->where('service_order_item_id', $service->service_order_item_id)
            ->with(['package:id,name', 'server:id,name,hostname'])
            ->firstOrFail();
    }

    private function isActive(UserService $service, HostingAccount $account): bool
    {
        return $service->status === 'active'
            && $account->status === 'active'
            && is_string($account->cpanel_username)
            && $account->cpanel_username !== '';
    }

    private function cpanelHost(?string $hostname): ?string
    {
        $hostname = trim((string) $hostname);
        if ($hostname === '') {
            return null;
        }

        $parts = parse_url(str_contains($hostname, '://') ? $hostname : 'https://'.$hostname);
        $host = $parts['host'] ?? null;
        if (! is_string($host)
            || (! filter_var($host, FILTER_VALIDATE_IP)
                && ! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME))) {
            return null;
        }

        return strtolower($host);
    }

    private function verifiedSsoUrl(array $session, string $expectedHost): string
    {
        $url = data_get($session, 'data.url');
        $expires = data_get($session, 'data.expires');
        $parts = is_string($url) ? parse_url($url) : false;
        $sessionPath = is_array($parts) ? (string) ($parts['path'] ?? '') : '';
        $query = [];
        if (is_array($parts)) {
            parse_str((string) ($parts['query'] ?? ''), $query);
        }

        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $expectedHost
            || (int) ($parts['port'] ?? 0) !== 2083
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['fragment'])
            || ! preg_match('~/cpsess[0-9]+/login/?$~', $sessionPath)
            || ! is_string($query['session'] ?? null)
            || $query['session'] === ''
            || ! is_numeric($expires)
            || (int) $expires <= time()) {
            throw new WhmApiException('invalid_response', 'WHM returned an invalid cPanel session URL.');
        }

        return $url;
    }

    private function normalizeUsage(array $rows): array
    {
        $usage = ['diskusage' => null, 'bandwidthusage' => null];
        foreach ($rows as $key => $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = strtolower((string) data_get($row, 'id', data_get($row, 'name', is_string($key) ? $key : '')));
            if (! array_key_exists($id, $usage)) {
                continue;
            }

            $usage[$id] = [
                'used' => $this->safeUsageText(data_get($row, 'count', data_get($row, '_count', data_get($row, 'value')))),
                'limit' => $this->safeUsageText(data_get($row, 'max', data_get($row, '_max', data_get($row, 'limit')))),
                'percent' => is_numeric(data_get($row, 'percent')) ? (float) data_get($row, 'percent') : null,
            ];
        }

        return $usage;
    }

    private function safeUsageText(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = preg_replace('/[\x00-\x1F\x7F]/u', ' ', strip_tags((string) $value));
        $text = trim(preg_replace('/\s+/', ' ', (string) $text));

        return $text === '' ? null : mb_substr($text, 0, 100);
    }
}
