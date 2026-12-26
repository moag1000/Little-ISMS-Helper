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
 *    https://graph.microsoft.com/.default (the permission is granted at the app registration: AuditLog.Read.All).
 *  - Data: GET https://graph.microsoft.com/v1.0/reports/authenticationMethods/userRegistrationDetails, paged through
 *    @odata.nextLink while that link stays on graph.microsoft.com. Nothing else is ever requested, nothing is written.
 *
 * Sources (read 2026-12-26): learn.microsoft.com "Get userRegistrationDetails" (application permission
 * AuditLog.Read.All) and "OAuth 2.0 client credentials grant flow".
 */
class GraphClient
{
    public const string REPORT_URL = 'https://graph.microsoft.com/v1.0/reports/authenticationMethods/userRegistrationDetails';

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
        $token = $this->token($tenant);
        $url = self::REPORT_URL;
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

        return $token;
    }

    /** @param array<string, mixed> $options */
    private function request(string $method, string $url, array $options): ResponseInterface
    {
        try {
            return $this->http->request($method, $url, $options + ['timeout' => 20, 'max_duration' => 60, 'max_redirects' => 0]);
        } catch (ExceptionInterface $e) {
            throw new EntraFetchException('request failed: ' . $e::class, 0, $e);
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
