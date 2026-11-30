<?php

namespace App\Services\Hosting;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class WhmApiClient
{
    private function baseUrl(): string
    {
        $host = trim((string) config('services.verpex.whm_host'));
        if ($host === '') {
            throw new RuntimeException('Verpex WHM hostname is not configured.');
        }

        if (! str_starts_with($host, 'https://') && ! str_starts_with($host, 'http://')) {
            $host = 'https://'.$host;
        }

        $parts = parse_url($host);
        if (! is_array($parts) || empty($parts['host'])) {
            throw new RuntimeException('The configured Verpex WHM hostname is invalid.');
        }

        // WHM API tokens must be sent over TLS. Port 2087 is the standard secure WHM API port.
        $hostname = $parts['host'];
        $port = $parts['port'] ?? 2087;

        return 'https://'.$hostname.':'.$port;
    }

    private function username(): string
    {
        $username = trim((string) config('services.verpex.whm_username'));
        if ($username === '') {
            throw new RuntimeException('Verpex WHM username is not configured.');
        }
        return $username;
    }

    private function token(): string
    {
        $token = trim((string) config('services.verpex.whm_api_token'));
        if ($token === '') {
            throw new RuntimeException('Verpex WHM API token is not configured.');
        }
        return $token;
    }

    private function request(string $function, array $parameters = [], string $method = 'get'): array
    {
        $url = $this->baseUrl().'/json-api/'.$function;
        try {
            $http = Http::acceptJson()
                ->withHeaders(['Authorization' => 'whm '.$this->username().':'.$this->token()])
                ->timeout(35);

            $response = $method === 'post'
                ? $http->asForm()->post($url.'?api.version=1', $parameters)
                : $http->get($url, array_merge(['api.version' => 1], $parameters));
        } catch (ConnectionException $exception) {
            throw new WhmApiException('network_error', 'The WHM service could not be reached.', $exception);
        }

        if ($response->status() === 401) {
            throw new WhmApiException('authentication_failed', 'WHM authentication failed.');
        }
        if ($response->status() === 403) {
            throw new WhmApiException('permission_denied', 'WHM denied permission for the requested operation.');
        }
        if ($response->status() === 429) {
            throw new WhmApiException('service_busy', 'WHM is temporarily rate limiting requests.');
        }
        if ($response->status() === 404 && $function === 'accountsummary') {
            $reason = strtolower((string) data_get($response->json(), 'metadata.reason', data_get($response->json(), 'error', '')));
            if ($this->explicitlyReportsMissingAccount($reason)) {
                throw new WhmApiException('account_not_found', 'WHM explicitly confirmed that the account is absent.');
            }
        }
        if ($function === 'createacct' && in_array($response->status(), [400, 409], true)) {
            $reason = strtolower((string) data_get($response->json(), 'metadata.reason', data_get($response->json(), 'error', '')));
            if ($this->reportsExistingDomain($reason)) {
                throw new WhmApiException('domain_exists', 'WHM reports that the domain already has an account.');
            }
            if ($this->reportsMissingPackage($reason)) {
                throw new WhmApiException('package_unavailable', 'WHM reports that the mapped package is unavailable.');
            }
        }
        if ($response->serverError()) {
            throw new WhmApiException('service_outage', 'The WHM service is temporarily unavailable.');
        }
        if (! $response->successful()) {
            throw new WhmApiException('http_error', 'WHM returned an unsuccessful HTTP response.');
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new WhmApiException('invalid_response', 'WHM returned an unreadable response.');
        }

        $result = data_get($payload, 'metadata.result');
        if ((string) $result !== '1') {
            $reason = strtolower((string) data_get($payload, 'metadata.reason', data_get($payload, 'error', '')));
            if (preg_match('/unauthori[sz]ed|authentication failed|invalid token/', $reason)) {
                throw new WhmApiException('authentication_failed', 'WHM authentication failed.');
            }
            if (preg_match('/permission denied|not authorized|access denied/', $reason)) {
                throw new WhmApiException('permission_denied', 'WHM denied permission for the requested operation.');
            }
            if ($function === 'accountsummary' && $this->explicitlyReportsMissingAccount($reason)) {
                throw new WhmApiException('account_not_found', 'WHM explicitly confirmed that the account is absent.');
            }
            if ($function === 'createacct' && $this->reportsExistingDomain($reason)) {
                throw new WhmApiException('domain_exists', 'WHM reports that the domain already has an account.');
            }
            if ($function === 'createacct' && $this->reportsMissingPackage($reason)) {
                throw new WhmApiException('package_unavailable', 'WHM reports that the mapped package is unavailable.');
            }

            throw new WhmApiException('api_error', 'WHM did not complete the requested operation.');
        }

        return $payload;
    }

    public function accountSummary(string $username): array
    {
        return $this->request('accountsummary', ['user' => $username]);
    }

    public function accountSummaryByDomain(string $domain): array
    {
        return $this->request('accountsummary', ['domain' => $domain]);
    }

    public function createCpanelUserSession(string $username, ?string $app = null, ?string $preferredDomain = null): array
    {
        $username = $this->validateCpanelUsername($username);
        $parameters = ['service' => 'cpaneld', 'user' => $username];
        if ($app !== null && $app !== '') {
            $parameters['app'] = $app;
        }
        if ($preferredDomain !== null) {
            $parameters['preferred_domain'] = $preferredDomain;
        }

        return $this->request('create_user_session', $parameters);
    }

    public function cpanelUsage(string $username): array
    {
        $username = $this->validateCpanelUsername($username);
        $payload = $this->request('uapi_cpanel', [
            'cpanel.user' => $username,
            'cpanel.module' => 'StatsBar',
            'cpanel.function' => 'get_stats',
            'display' => 'bandwidthusage|diskusage',
        ]);
        $uapi = data_get($payload, 'data.uapi');
        if (! is_array($uapi)) {
            throw new WhmApiException('invalid_response', 'WHM returned an unreadable cPanel usage response.');
        }
        if ((string) data_get($uapi, 'status') !== '1') {
            $errors = data_get($uapi, 'errors', []);
            $reason = is_array($errors) ? implode(' ', array_map('strval', $errors)) : (string) $errors;
            $category = preg_match('/permission denied|not authorized|access denied/i', $reason)
                ? 'permission_denied'
                : 'api_error';

            throw new WhmApiException($category, 'WHM could not retrieve cPanel usage statistics.');
        }

        $data = data_get($uapi, 'data', []);

        return is_array($data) ? $data : [];
    }

    public function createAccount(array $details): array
    {
        return $this->request('createacct', $details, 'post');
    }

    public function suspendAccount(string $username, string $reason = 'Suspended by account owner'): array
    {
        return $this->request('suspendacct', ['user' => $username, 'reason' => $reason], 'post');
    }

    public function unsuspendAccount(string $username): array
    {
        return $this->request('unsuspendacct', ['user' => $username], 'post');
    }

    public function terminateAccount(string $username): array
    {
        return $this->request('removeacct', ['user' => $username, 'keepdns' => 1], 'post');
    }

    private function validateCpanelUsername(string $username): string
    {
        $username = strtolower(trim($username));
        if (! preg_match('/^[a-z0-9]{1,16}$/', $username)) {
            throw new WhmApiException('invalid_account', 'The cPanel account username is invalid.');
        }

        return $username;
    }

    private function explicitlyReportsMissingAccount(string $reason): bool
    {
        return preg_match('/could not find (a )?(user|account)|no such (user|account)|((user|account).{0,30}not found)|(user|account).{0,30}does not exist/', $reason) === 1;
    }

    private function reportsExistingDomain(string $reason): bool
    {
        return preg_match('/domain.{0,50}(already|exists|configured|in use)|already.{0,50}domain/', $reason) === 1;
    }

    private function reportsMissingPackage(string $reason): bool
    {
        return preg_match('/(package|pkgname).{0,40}(not found|does not exist|invalid|unavailable)|(invalid|unavailable).{0,40}(package|pkgname)/', $reason) === 1;
    }
}
