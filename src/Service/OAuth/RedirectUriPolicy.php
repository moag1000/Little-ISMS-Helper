<?php

declare(strict_types=1);

namespace App\Service\OAuth;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Which redirect URIs an OAuth client may register and when a requested one counts as
 * registered. The only place that decides it.
 *
 * Allowed: https on a host of the allow list (default claude.ai and claude.com, there only the path
 * /api/mcp/auth_callback; extendable with OAUTH_ALLOWED_REDIRECT_HOSTS, comma separated, any path) and loopback http (localhost,
 * 127.0.0.1, [::1]) for desktop clients. Never userinfo, never a fragment, never another
 * scheme. At the authorization request the URI must equal a registered one exactly; only
 * for loopback the port may differ (RFC 8252 section 7.3).
 */
final class RedirectUriPolicy
{
    private const array DEFAULT_HOSTS = ['claude.ai', 'claude.com'];
    private const array LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];
    public const int MAX_LENGTH = 255;
    private const string CLAUDE_CALLBACK = '/api/mcp/auth_callback';

    /** @var list<string> */
    private readonly array $hosts;

    public function __construct(
        #[Autowire('%env(string:default::OAUTH_ALLOWED_REDIRECT_HOSTS)%')]
        string $extraHosts = '',
    ) {
        $hosts = self::DEFAULT_HOSTS;
        foreach (explode(',', $extraHosts) as $host) {
            $host = strtolower(trim($host));
            if ($host !== '' && !in_array($host, $hosts, true)) {
                $hosts[] = $host;
            }
        }
        $this->hosts = $hosts;
    }

    public function isRegistrable(string $uri): bool
    {
        $parts = self::parse($uri);
        if ($parts === null) {
            return false;
        }

        if ($parts['scheme'] === 'https') {
            if (in_array($parts['host'], self::DEFAULT_HOSTS, true)) {
                // Claude's connector callback, nothing else on these hosts, default port.
                return $parts['path'] === self::CLAUDE_CALLBACK && $parts['query'] === '' && !$parts['port'];
            }

            return in_array($parts['host'], $this->hosts, true);
        }

        return $parts['scheme'] === 'http' && in_array($parts['host'], self::LOOPBACK, true);
    }

    /** @param list<string> $registered */
    public function matches(array $registered, string $requested): bool
    {
        if (strlen($requested) > self::MAX_LENGTH) {
            return false;
        }
        $req = self::parse($requested);
        foreach ($registered as $uri) {
            if (hash_equals($uri, $requested)) {
                return true;
            }
            $reg = self::parse($uri);
            if ($req !== null && $reg !== null
                && $req['scheme'] === 'http' && $reg['scheme'] === 'http'
                && in_array($req['host'], self::LOOPBACK, true) && $req['host'] === $reg['host']
                && $req['path'] === $reg['path'] && $req['query'] === $reg['query']) {
                return true;
            }
        }

        return false;
    }

    /** Host of the target, for the consent page. */
    public static function hostOf(string $uri): string
    {
        return self::parse($uri)['host'] ?? '';
    }

    /** @return array{scheme: string, host: string, path: string, query: string, port: bool}|null */
    private static function parse(string $uri): ?array
    {
        if ($uri === '' || strlen($uri) > self::MAX_LENGTH || preg_match('/[\x00-\x20\\\\]/', $uri) === 1) {
            return null;
        }
        $p = parse_url($uri);
        if ($p === false || !isset($p['scheme'], $p['host']) || isset($p['user']) || isset($p['pass']) || str_contains($uri, '#')) {
            return null;
        }
        $scheme = strtolower($p['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        return [
            'scheme' => $scheme,
            'host' => strtolower($p['host']),
            'path' => $p['path'] ?? '',
            'query' => $p['query'] ?? '',
            'port' => isset($p['port']),
        ];
    }
}
