<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\RateLimiter\RateLimiterFactory;

/**
 * Throttles every path an anonymous visitor can reach, per client IP (no user exists
 * there yet). The bearer tokens of the Trust Center and the supplier questionnaire are
 * 192/256 bit and cannot be guessed, but without a limit a leaked link could be hammered
 * (the posture page builds a snapshot per hit, the questionnaire accepts every POST);
 * the probes query the database, SSO start fetches the IdP discovery document and opens
 * a session, Quick-Fix runs schema checks (S25).
 *
 * Which anonymous routes exist is pinned by `tests/Security/PublicRoutesInventoryTest`:
 * each one is covered by a pattern below or names its own throttle there (the login
 * form: the firewall's `login_throttling`).
 */
#[AsEventListener(event: KernelEvents::REQUEST, method: 'onKernelRequest', priority: 10)]
final class PublicPathRateLimitSubscriber
{
    private const string TOKEN = 'token';
    private const string PROBE = 'probe';
    private const string SSO = 'sso';
    private const string QUICK_FIX = 'quick_fix';
    private const string OAUTH_REGISTER = 'oauth_register';

    /** Path pattern => limiter, first match wins. */
    public const array PATTERNS = [
        '#^/trust/#' => self::TOKEN,
        '#^/supplier-questionnaire/#' => self::TOKEN,
        '#^/(de|en)/password/#' => self::TOKEN,
        '#^/(health|readyz|metrics)$#' => self::PROBE,
        '#^/oauth/register$#' => self::OAUTH_REGISTER,
        '#^/\.well-known/#' => self::PROBE,
        '#^/(sso|saml|oauth)/#' => self::SSO,
        '#^/(de|en)/(sso|saml|oauth)/#' => self::SSO,
        '#^/quick-fix#' => self::QUICK_FIX,
    ];

    /** @var array<string, RateLimiterFactory> */
    private readonly array $limiters;

    public function __construct(
        RateLimiterFactory $publicTokenLimiter,
        RateLimiterFactory $publicProbeLimiter,
        RateLimiterFactory $publicSsoLimiter,
        RateLimiterFactory $publicQuickFixLimiter,
        RateLimiterFactory $publicOauthRegisterLimiter,
    ) {
        $this->limiters = [
            self::TOKEN => $publicTokenLimiter,
            self::PROBE => $publicProbeLimiter,
            self::SSO => $publicSsoLimiter,
            self::QUICK_FIX => $publicQuickFixLimiter,
            self::OAUTH_REGISTER => $publicOauthRegisterLimiter,
        ];
    }

    /** The limiter key for a path, null when the path is not throttled here. */
    public static function limiterFor(string $path): ?string
    {
        foreach (self::PATTERNS as $pattern => $limiter) {
            if (preg_match($pattern, $path) === 1) {
                return $limiter;
            }
        }

        return null;
    }

    public function onKernelRequest(RequestEvent $requestEvent): void
    {
        if (!$requestEvent->isMainRequest()) {
            return;
        }

        $request = $requestEvent->getRequest();
        $key = self::limiterFor($request->getPathInfo());
        if ($key === null) {
            return;
        }

        $limit = $this->limiters[$key]
            ->create('public-' . $key . '-' . self::clientKey($request->getClientIp()))
            ->consume(1);
        if ($limit->isAccepted()) {
            return;
        }

        $response = new Response('Too many requests.', Response::HTTP_TOO_MANY_REQUESTS, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Retry-After' => (string) max(1, $limit->getRetryAfter()->getTimestamp() - time()),
        ]);
        $requestEvent->setResponse($response);
    }

    /**
     * The bucket of a client. An IPv6 address is cut to its /64: one subscriber holds 2^64 of them, so a
     * per-address limit would cost an attacker nothing (S41).
     */
    public static function clientKey(?string $ip): string
    {
        if ($ip === null || !str_contains($ip, ':')) {
            return $ip ?? 'unknown';
        }
        $packed = @inet_pton($ip);
        if ($packed === false || strlen($packed) !== 16) {
            return $ip;
        }
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return implode('.', array_map('ord', str_split(substr($packed, 12)))); // IPv4-mapped: the client's IPv4 address
        }
        if ($packed === str_repeat("\0", 15) . "\x01") {
            return $ip; // ::1 — its /64 is every other address of the loopback net, not a subscriber
        }

        return bin2hex(substr($packed, 0, 8)) . '/64';
    }
}
