<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

use App\Entity\Tenant;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * The only door to Microsoft (roadmap 7): fixed hosts, read only, one report.
 *
 *  - Token: client credentials grant at login.microsoftonline.com/{directory}/oauth2/v2.0/token, scope
 *    https://graph.microsoft.com/.default (permissions are granted at the app registration, read-only, one per statement:
 *    AuditLog.Read.All, Policy.Read.All, RoleManagement.Read.Directory).
 *  - Data: GET one of ENDPOINTS (MFA registration report, Conditional Access policies, directory role assignments),
 *    paged through @odata.nextLink while that link stays on graph.microsoft.com. Nothing else is ever requested, nothing is written.
 *
 * Sources (read 2026-12-26): learn.microsoft.com "Get userRegistrationDetails" (AuditLog.Read.All), "List policies"
 * of Conditional Access (Policy.Read.All), "List roleAssignments" (RoleManagement.Read.Directory) — all application
 * permissions — and "OAuth 2.0 client credentials grant flow".
 */
class GraphClient
{
    public const string BASE_URL = 'https://graph.microsoft.com/v1.0/';

    public const string REPORT_URL = self::BASE_URL . 'reports/authenticationMethods/userRegistrationDetails';

    /** One object, not a list: `isEnabled` says whether Security Defaults are on (permission Policy.Read.All). */
    public const string SECURITY_DEFAULTS_URL = self::BASE_URL . 'policies/identitySecurityDefaultsEnforcementPolicy';

    /** Throttling (HTTP 429): wait for Retry-After, at most this often and this long per wait (Graph throttling guidance). */
    public const int MAX_RETRIES = 4;

    public const int MAX_WAIT_SECONDS = 30;

    /** Read-only endpoints of the adapter; nothing else is ever requested. */
    public const array ENDPOINTS = [
        self::REPORT_URL,
        self::BASE_URL . 'identity/conditionalAccess/policies',
        self::SECURITY_DEFAULTS_URL,
        self::BASE_URL . 'roleManagement/directory/roleAssignments',
    ];

    /** @var array<int, array{string, int}> token and its expiry per organisation */
    private array $tokens = [];

    /** Hard stop for runaway paging (about 100 rows a page at Microsoft's default). */
    public const int MAX_PAGES = 2000;

    public function __construct(
        private readonly HttpClientInterface $http,
        private readonly EntraSettings $settings,
    ) {
    }

    /**
     * One array of report rows per page. The caller keeps counts only, never the rows.
     *
     * @return \Generator<int, list<array<string, mixed>>>
     */
    public function registrationPages(Tenant $tenant): \Generator
    {
        return $this->pages($tenant, self::REPORT_URL);
    }

    /**
     * A single object of one of the fixed endpoints (no `value` list).
     *
     * @return array<string, mixed>
     */
    public function object(Tenant $tenant, string $url): array
    {
        if (!in_array($url, self::ENDPOINTS, true)) {
            throw new EntraFetchException('graph: endpoint not allowed');
        }

        return $this->json($this->request('GET', $url, ['headers' => ['Authorization' => 'Bearer ' . $this->token($tenant), 'Accept' => 'application/json']]), 'graph');
    }

    /**
     * Pages of one of the fixed read-only endpoints (a query string may be added).
     *
     * @return \Generator<int, list<array<string, mixed>>>
     */
    public function pages(Tenant $tenant, string $url): \Generator
    {
        if (!in_array(explode('?', $url)[0], self::ENDPOINTS, true)) {
            throw new EntraFetchException('graph: endpoint not allowed');
        }
        $token = $this->token($tenant);
        for ($page = 0; $url !== null; ++$page) {
            if ($page >= self::MAX_PAGES) {
                throw new EntraFetchException('graph: too many pages');
            }
            $body = $this->json($this->request('GET', $url, ['headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json']]), 'graph');
            $rows = $body['value'] ?? null;
            if (!is_array($rows)) {
                throw new EntraFetchException('graph: unexpected answer');
            }
            yield array_values(array_filter($rows, 'is_array'));
            $next = $body['@odata.nextLink'] ?? null;
            $url = is_string($next) && str_starts_with($next, 'https://graph.microsoft.com/') ? $next : null;
        }
    }

    private function token(Tenant $tenant): string
    {
        $cached = $this->tokens[(int) $tenant->getId()] ?? null;
        if ($cached !== null && $cached[1] > time() + 60) {
            return $cached[0];
        }
        $cfg = $this->settings->get($tenant);
        if (!EntraSettings::isGuid($cfg['directory_id']) || !EntraSettings::isGuid($cfg['client_id'])) {
            throw new EntraFetchException('token: directory or application id is not a GUID');
        }
        $secret = $this->settings->secret($tenant);
        if ($secret === '') {
            throw new EntraFetchException('token: no client secret stored');
        }
        $body = $this->json($this->request('POST', 'https://login.microsoftonline.com/' . $cfg['directory_id'] . '/oauth2/v2.0/token', [
            'body' => [
                'client_id' => $cfg['client_id'],
                'scope' => 'https://graph.microsoft.com/.default',
                'client_secret' => $secret,
                'grant_type' => 'client_credentials',
            ],
        ]), 'token');
        $token = $body['access_token'] ?? null;
        if (!is_string($token) || $token === '') {
            throw new EntraFetchException('token: no access token in the answer');
        }

        $this->tokens[(int) $tenant->getId()] = [$token, time() + (is_int($body['expires_in'] ?? null) ? $body['expires_in'] : 600)];

        return $token;
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $url, array $options): ResponseInterface
    {
        try {
            for ($attempt = 0;; ++$attempt) {
                $response = $this->http->request($method, $url, $options + ['timeout' => 20, 'max_duration' => 60, 'max_redirects' => 0]);
                if ($response->getStatusCode() !== 429 || $attempt >= self::MAX_RETRIES) {
                    return $response;
                }
                // Same URL again after the suggested wait; without the header an exponential backoff (Graph throttling guidance).
                $header = $response->getHeaders(false)['retry-after'][0] ?? null;
                $wait = is_numeric($header) ? (int) $header : 2 ** $attempt;
                $this->sleep(min(max($wait, 0), self::MAX_WAIT_SECONDS));
            }
        } catch (ExceptionInterface $e) {
            throw new EntraFetchException('request failed: ' . $e::class, 0, $e);
        }
    }

    protected function sleep(int $seconds): void
    {
        if ($seconds > 0) {
            sleep($seconds);
        }
    }

    /** @return array<string, mixed> */
    private function json(ResponseInterface $response, string $step): array
    {
        try {
            $status = $response->getStatusCode();
            $data = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface $e) {
            throw new EntraFetchException($step . ': transport error', 0, $e);
        }
        $data = is_array($data) ? $data : [];
        if ($status !== 200) {
            // Microsoft's error code only (e.g. "invalid_client", "Authorization_RequestDenied"), no description: it carries ids.
            $error = $data['error'] ?? null;
            $code = is_array($error) ? ($error['code'] ?? null) : $error;
            throw new EntraFetchException(sprintf('%s: HTTP %d %s', $step, $status, is_string($code) ? preg_replace('/[^A-Za-z0-9_.-]/', '', $code) : ''));
        }

        return $data;
    }
}
