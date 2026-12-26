<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\Cache\Adapter\AdapterInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Request;

/**
 * Notices `X-Forwarded-*` / `Forwarded` headers that arrive from a sender the
 * application does not trust as proxy, so the health page can tell the operator
 * to set SYMFONY_TRUSTED_PROXIES (the default trusts only the local machine).
 *
 * Symfony ignores such headers, so nothing is lost for anyone behind no proxy; the
 * note only helps an operator whose proxy sits on another machine and who would
 * otherwise see the proxy address in the audit log and the login throttle.
 *
 * Remembers at most a flag per sender class: peers in private/loopback networks by
 * address (candidate proxies, at most {@see self::MAX_PEERS}), all other senders only
 * as "public" without their address (a public sender is either a CDN or someone forging
 * the header; the address of an internet visitor is not kept). Writes to the cache only
 * the first time a sender is seen (again after the note faded), never on every request.
 */
final class ForwardedHeaderMonitor
{
    private const string KEY = 'proxy_trust.untrusted_forwarded';
    private const int MAX_PEERS = 5;
    /** The note fades a week after the sender was last recorded, so a fixed setting clears itself. */
    private const int TTL = 7 * 86400;
    private const array HEADERS = [
        'X-Forwarded-For', 'X-Forwarded-Proto', 'X-Forwarded-Host', 'X-Forwarded-Port', 'X-Forwarded-Prefix', 'Forwarded',
    ];

    public function __construct(
        #[Autowire(service: 'cache.app')]
        private readonly AdapterInterface $cache,
    ) {
    }

    public function observe(Request $request): void
    {
        if ($request->isFromTrustedProxy() || !$this->hasForwardedHeader($request)) {
            return;
        }
        $peer = (string) $request->server->get('REMOTE_ADDR', '');
        $label = $this->isLocalNetwork($peer) ? $peer : 'public';

        $item = $this->cache->getItem(self::KEY);
        /** @var list<string> $seen */
        $seen = $item->isHit() ? (array) $item->get() : [];
        if (\in_array($label, $seen, true) || \count($seen) >= self::MAX_PEERS) {
            return;
        }
        $seen[] = $label;
        $this->cache->save($item->set($seen)->expiresAfter(self::TTL));
    }

    /**
     * Health-page issues as translation keys of the `monitoring` domain with parameters.
     *
     * @return list<array{key: string, params: array<string, string>}>
     */
    public function issues(): array
    {
        $item = $this->cache->getItem(self::KEY);
        if (!$item->isHit()) {
            return [];
        }
        $issues = [];
        foreach ((array) $item->get() as $label) {
            $issues[] = $label === 'public'
                ? ['key' => 'monitoring.proxy_trust.public_sender', 'params' => []]
                : ['key' => 'monitoring.proxy_trust.private_sender', 'params' => ['%peer%' => (string) $label]];
        }

        return $issues;
    }

    private function hasForwardedHeader(Request $request): bool
    {
        foreach (self::HEADERS as $header) {
            if ($request->headers->has($header)) {
                return true;
            }
        }

        return false;
    }

    private function isLocalNetwork(string $ip): bool
    {
        return IpUtils::checkIp($ip, ['127.0.0.0/8', '::1', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', 'fc00::/7']);
    }
}
