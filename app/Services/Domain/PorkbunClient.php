<?php

namespace App\Services\Domain;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PorkbunClient
{
    private function request(
        string $method,
        string $path,
        array $payload = [],
        ?string $idempotencyKey = null
    ): array {
        $key = config('services.porkbun.api_key');
        $secret = config('services.porkbun.secret_key');
        if (blank($key) || blank($secret)) {
            return ['successful' => false, 'json' => [], 'error' => 'Porkbun credentials are not configured.'];
        }

        $sandboxConfigured = (bool) config('services.porkbun.sandbox', true);
        if (config('app.env') === 'production' && $sandboxConfigured) {
            return [
                'successful' => false,
                'json' => [],
                'error' => 'Porkbun sandbox mode is not allowed in production.',
            ];
        }

        if (config('app.env') !== 'testing') {
            $sandboxKey = str_starts_with((string) $key, 'pk1_sb_');
            if ($sandboxConfigured !== $sandboxKey) {
                return [
                    'successful' => false,
                    'json' => [],
                    'error' => 'Porkbun API key mode does not match the configured sandbox mode.',
                ];
            }
        }

        $base = rtrim(config('services.porkbun.base_url', 'https://api.porkbun.com/api/json/v3'), '/');
        $request = Http::acceptJson()
            ->asJson()
            ->timeout(20)
            ->withHeaders([
                'X-API-Key' => $key,
                'X-Secret-API-Key' => $secret,
            ]);

        if ($idempotencyKey) {
            $request = $request->withHeaders(['Idempotency-Key' => $idempotencyKey]);
        }

        try {
            $response = match (strtoupper($method)) {
                'GET' => $request->get($base.$path, $payload),
                'POST' => $request->post($base.$path, $payload),
                default => throw new \InvalidArgumentException('Unsupported Porkbun HTTP method.'),
            };
            $json = $response->json();
            $json = is_array($json) ? $json : [];
            $successful = $response->successful()
                && strtoupper((string) ($json['status'] ?? '')) === 'SUCCESS';

            if (! $successful) {
                Log::warning('Porkbun API request failed.', [
                    'path' => $path,
                    'http_status' => $response->status(),
                    'api_status' => $json['status'] ?? null,
                    'api_code' => $json['code'] ?? null,
                ]);
            }

            return [
                'successful' => $successful,
                'json' => $json,
                'http_status' => $response->status(),
            ];
        } catch (\Throwable $exception) {
            Log::error('Porkbun API request failed before a response was received.', [
                'path' => $path,
                'exception' => $exception->getMessage(),
            ]);

            return [
                'successful' => false,
                'json' => [],
                'error' => $exception->getMessage(),
            ];
        }
    }

    public function checkAvailability(string $domain): array
    {
        return $this->request('POST', '/domain/checkDomain/'.rawurlencode(strtolower(trim($domain))));
    }

    public function pricing(): array
    {
        $result = $this->request('POST', '/pricing/get');
        if ($result['successful']) {
            $result['json']['response'] = $result['json']['pricing'] ?? $result['json']['response'] ?? [];
        }

        return $result;
    }

    public function registrationRequirements(string $tld): array
    {
        return $this->request('GET', '/domain/getRegistrationRequirements/'.rawurlencode(ltrim(strtolower($tld), '.')));
    }

    public function registerDomain(string $domain, int $costCents, string $idempotencyKey, array $options = []): array
    {
        return $this->request('POST', '/domain/create/'.rawurlencode(strtolower(trim($domain))), array_merge([
            'cost' => $costCents,
            'agreeToTerms' => 'yes',
        ], $options), $idempotencyKey);
    }

    public function renewDomain(string $domain, int $costCents, string $idempotencyKey): array
    {
        return $this->request('POST', '/domain/renew/'.rawurlencode(strtolower(trim($domain))), [
            'cost' => $costCents,
        ], $idempotencyKey);
    }

    public function getDomain(string $domain): array
    {
        return $this->request('GET', '/domain/get/'.rawurlencode(strtolower(trim($domain))));
    }

    public function getDomainContacts(string $domain): array
    {
        return $this->request('GET', '/domain/getContacts/'.rawurlencode(strtolower(trim($domain))));
    }

    public function updateDomainContacts(string $domain, array $contacts, string $idempotencyKey): array
    {
        return $this->request('POST', '/domain/updateContacts/'.rawurlencode(strtolower(trim($domain))), [
            'contacts' => $contacts,
        ], $idempotencyKey);
    }

    public function getNameservers(string $domain): array
    {
        return $this->request('GET', '/domain/getNs/'.rawurlencode(strtolower(trim($domain))));
    }

    public function updateNameservers(string $domain, array $nameservers, string $idempotencyKey): array
    {
        return $this->request('POST', '/domain/updateNs/'.rawurlencode(strtolower(trim($domain))), [
            'ns' => array_values($nameservers),
        ], $idempotencyKey);
    }

    public function retrieveDnsRecords(string $domain): array
    {
        return $this->request('GET', '/dns/retrieve/'.rawurlencode(strtolower(trim($domain))));
    }

    public function createDnsRecord(string $domain, array $record, string $idempotencyKey): array
    {
        return $this->request('POST', '/dns/create/'.rawurlencode(strtolower(trim($domain))), $record, $idempotencyKey);
    }

    public function updateDnsRecord(string $domain, string $recordId, array $record, string $idempotencyKey): array
    {
        return $this->request(
            'POST',
            '/dns/edit/'.rawurlencode(strtolower(trim($domain))).'/'.rawurlencode($recordId),
            $record,
            $idempotencyKey
        );
    }

    public function deleteDnsRecord(string $domain, string $recordId, string $idempotencyKey): array
    {
        return $this->request(
            'POST',
            '/dns/delete/'.rawurlencode(strtolower(trim($domain))).'/'.rawurlencode($recordId),
            [],
            $idempotencyKey
        );
    }

    public function transferDomain(
        string $domain,
        string $authCode,
        int $costCents,
        string $idempotencyKey,
        bool $customerApproved
    ): array {
        if (! config('services.porkbun.transfers_enabled', false) || ! $customerApproved) {
            return [
                'successful' => false,
                'json' => [],
                'error' => 'Transfers require explicit feature and customer approval.',
            ];
        }

        return $this->request('POST', '/domain/transfer/'.rawurlencode(strtolower(trim($domain))), [
            'authCode' => $authCode,
            'cost' => $costCents,
        ], $idempotencyKey);
    }

    public function getTransferStatus(string $domain): array
    {
        return $this->request('GET', '/domain/getTransfer/'.rawurlencode(strtolower(trim($domain))));
    }

    public function connectivity(): array
    {
        $startedAt = microtime(true);
        $response = Http::acceptJson()->timeout(10)->get(
            rtrim(config('services.porkbun.base_url', 'https://api.porkbun.com/api/json/v3'), '/').'/ping'
        );

        return [
            'successful' => $response->successful(),
            'http_status' => $response->status(),
            'elapsed_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'json' => $response->json(),
            'raw' => $response->body(),
        ];
    }
}
