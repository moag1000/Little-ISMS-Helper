<?php

declare(strict_types=1);

namespace App\Service\OAuth;

use App\Entity\ApiToken;
use App\Entity\OAuthAuthorizationCode;
use App\Entity\OAuthClient;
use App\Entity\Tenant;
use App\Entity\User;
use App\Mcp\McpSettings;
use App\Security\UserChecker;
use App\Service\AuditLogger;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The authorization server of the assistant connection (OAuth 2.1 profile MCP clients speak:
 * authorization code + PKCE S256, public clients, refresh token rotation). It issues ordinary
 * {@see ApiToken} rows — the bearer path after authentication is the same as for a token a
 * person made by hand: same hash storage, same user checker, same role/MCP/tenant checks.
 *
 * What only this class decides: client registration (limits, redirect URIs), the single use of
 * a code, PKCE, refresh rotation with replay detection (a replayed code or refresh token
 * revokes every token of the grant), and the re-check of person and organisation at every
 * exchange. Tokens are hashed with SHA-256 and found by hash; a 256-bit random secret is not
 * guessable, so the lookup needs no constant-time compare, PKCE uses hash_equals.
 */
final class OAuthServer
{
    public const int ACCESS_LIFETIME_SECONDS = 3600;
    public const int REFRESH_LIFETIME_DAYS = 90;
    /** Absolute age of a grant: rotating the refresh token never stretches it; after this the person consents again. */
    public const int MAX_GRANT_AGE_DAYS = 365;
    public const int MAX_UNUSED_CLIENTS = 500;
    public const int MAX_REDIRECT_URIS = 5;
    /** A client nobody consented to within this time is deleted: an anonymous flood cannot hold the cap for long. */
    public const int UNUSED_CLIENT_TTL_MINUTES = 60;
    public const string SCOPE_READ = 'mcp:read';
    public const string SCOPE_WRITE = 'mcp:write';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RedirectUriPolicy $redirects,
        private readonly McpSettings $settings,
        private readonly AuditLogger $audit,
    ) {
    }

    /**
     * Dynamic client registration (RFC 7591). No rights come with it.
     *
     * @param array<string, mixed> $metadata
     */
    public function register(array $metadata): OAuthClient
    {
        $uris = $metadata['redirect_uris'] ?? null;
        if (!is_array($uris) || $uris === [] || count($uris) > self::MAX_REDIRECT_URIS || !array_is_list($uris)) {
            throw new OAuthException('invalid_redirect_uri', 'redirect_uris must be a list of 1 to ' . self::MAX_REDIRECT_URIS . ' URIs.');
        }
        foreach ($uris as $uri) {
            if (!is_string($uri) || !$this->redirects->isRegistrable($uri)) {
                throw new OAuthException('invalid_redirect_uri', 'A redirect URI is not allowed (https on an allowed host, or loopback http).');
            }
        }
        $method = $metadata['token_endpoint_auth_method'] ?? 'none';
        if ($method !== 'none') {
            throw new OAuthException('invalid_client_metadata', 'Only public clients (token_endpoint_auth_method "none") are supported.');
        }
        foreach ((array) ($metadata['grant_types'] ?? ['authorization_code']) as $grant) {
            if (!in_array($grant, ['authorization_code', 'refresh_token'], true)) {
                throw new OAuthException('invalid_client_metadata', 'Unsupported grant type.');
            }
        }
        foreach ((array) ($metadata['response_types'] ?? ['code']) as $type) {
            if ($type !== 'code') {
                throw new OAuthException('invalid_client_metadata', 'Only response type "code" is supported.');
            }
        }

        $this->prune();
        $this->makeRoomForRegistration();

        $name = is_string($metadata['client_name'] ?? null) ? trim($metadata['client_name']) : '';
        // control, bidi and zero-width characters out: the name is self-chosen text shown on the consent page
        $name = mb_substr(trim(preg_replace('/[\x00-\x1F\x7F\p{Cf}]+/u', ' ', $name) ?? ''), 0, 100);
        $client = new OAuthClient($name !== '' ? $name : 'MCP client', $uris);
        $this->em->persist($client);
        $this->em->flush();

        $this->audit->logCustom(
            action: 'oauth.client_registered',
            entityType: 'OAuthClient',
            entityId: $client->getId(),
            description: sprintf('OAuth client "%s" registered (redirect host %s)', $client->getName(), RedirectUriPolicy::hostOf($uris[0])),
            userName: 'anonymous',
        );

        return $client;
    }

    public function findClient(string $clientId): ?OAuthClient
    {
        return preg_match('/^[0-9a-f]{32}$/', $clientId) === 1
            ? $this->em->getRepository(OAuthClient::class)->findOneBy(['clientId' => $clientId])
            : null;
    }

    public function isRedirectRegistered(OAuthClient $client, string $redirectUri): bool
    {
        return $this->redirects->matches($client->getRedirectUris(), $redirectUri);
    }

    /** Why the organisation of $user cannot use OAuth connections, or null. */
    public function refusalFor(User $user): ?string
    {
        $tenant = $user->getTenant();
        if ($tenant === null) {
            return 'no_organisation';
        }
        if (!$this->settings->isOauthEnabled($tenant)) {
            return 'oauth_off';
        }

        return null;
    }

    /** Consent given: returns the plaintext code to hand to the client. */
    public function issueCode(
        OAuthClient $client,
        User $user,
        string $redirectUri,
        string $codeChallenge,
        bool $canWrite,
    ): string {
        $tenant = $user->getTenant();
        if (!$tenant instanceof Tenant || $this->refusalFor($user) !== null) {
            throw new OAuthException('access_denied', 'OAuth connections are not enabled for this organisation.', 403);
        }
        $plain = bin2hex(random_bytes(32));
        $code = new OAuthAuthorizationCode(hash('sha256', $plain), $client, $user, $tenant, $redirectUri, $codeChallenge, $canWrite);
        $client->markUsed();
        $this->em->persist($code);
        $this->em->flush();

        $this->audit->logCustom(
            action: 'oauth.consent_granted',
            entityType: 'OAuthClient',
            entityId: $client->getId(),
            description: sprintf('%s consented to "%s" (%s, %s)', $user->getUserIdentifier(), $client->getName(), RedirectUriPolicy::hostOf($redirectUri), $canWrite ? self::SCOPE_WRITE : self::SCOPE_READ),
        );

        return $plain;
    }

    /**
     * Code → tokens.
     *
     * @return array{access_token: string, refresh_token: string, scope: string}
     */
    public function exchangeCode(string $clientId, string $code, string $redirectUri, string $verifier): array
    {
        $client = $this->findClient($clientId) ?? throw new OAuthException('invalid_client', 'Unknown client.', 401);
        $entity = $this->em->getRepository(OAuthAuthorizationCode::class)->findOneBy(['codeHash' => hash('sha256', $code)]);
        if (!$entity instanceof OAuthAuthorizationCode || $entity->getClient()->getId() !== $client->getId()) {
            throw new OAuthException('invalid_grant', 'Invalid authorization code.');
        }

        // Atomic claim: of two parallel requests with the same code exactly one gets the row.
        $claimed = (int) $this->em->createQuery(
            'UPDATE ' . OAuthAuthorizationCode::class . ' c SET c.usedAt = :now WHERE c.id = :id AND c.usedAt IS NULL',
        )->setParameter('now', new DateTimeImmutable())->setParameter('id', $entity->getId())->execute();
        if ($claimed !== 1) {
            $this->revokeGrant($entity->getGrantId(), 'authorization code replayed');
            throw new OAuthException('invalid_grant', 'Authorization code already used.');
        }

        // From here the code is spent whatever the result: a wrong verifier cannot be retried.
        if ($entity->getExpiresAt() < new DateTimeImmutable()
            || !hash_equals($entity->getRedirectUri(), $redirectUri)
            || preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $verifier) !== 1
            || !hash_equals($entity->getCodeChallenge(), self::s256($verifier))) {
            // The token endpoint is anonymous: stamp the organisation of the code, or the entry has none (S41).
            $this->audit->withTenant($entity->getTenant(), fn () => $this->audit->logCustom(
                action: 'oauth.exchange_failed',
                entityType: 'OAuthClient',
                entityId: $client->getId(),
                description: sprintf('Authorization code of %s refused (expired, redirect URI or PKCE verifier wrong)', $entity->getUser()->getUserIdentifier()),
                userName: 'oauth',
            ));

            throw new OAuthException('invalid_grant', 'Code expired, redirect URI or PKCE verifier does not match.');
        }
        $user = $entity->getUser();
        $this->assertStillAllowed($user, $entity->getTenant());

        return $this->mint($client, $user, $entity->getGrantId(), $entity->canWrite(), 'oauth.token_issued', new DateTimeImmutable());
    }

    /**
     * Refresh token → new pair; the presented one is spent (rotation).
     *
     * @return array{access_token: string, refresh_token: string, scope: string}
     */
    public function refresh(string $clientId, string $refreshToken): array
    {
        $client = $this->findClient($clientId) ?? throw new OAuthException('invalid_client', 'Unknown client.', 401);
        $token = $this->em->getRepository(ApiToken::class)->findOneBy(['refreshHash' => hash('sha256', $refreshToken)]);
        if (!$token instanceof ApiToken || $token->getOauthClient()?->getId() !== $client->getId() || $token->getGrantId() === null) {
            throw new OAuthException('invalid_grant', 'Invalid refresh token.');
        }
        $grantId = $token->getGrantId();
        $now = new DateTimeImmutable();

        if ($token->isRefreshConsumed()) {
            $this->revokeGrant($grantId, 'refresh token replayed');
            throw new OAuthException('invalid_grant', 'Refresh token already used.');
        }
        $claimed = (int) $this->em->createQuery(
            'UPDATE ' . ApiToken::class . ' t SET t.refreshConsumed = true, t.revoked = true WHERE t.id = :id AND t.refreshConsumed = false AND t.revoked = false',
        )->setParameter('id', $token->getId())->execute();
        if ($claimed !== 1) {
            $this->revokeGrant($grantId, 'refresh token used twice');
            throw new OAuthException('invalid_grant', 'Refresh token already used or revoked.');
        }
        $user = $token->getUser();
        $tenant = $token->getTenant();
        if ($token->getRefreshExpiresAt() === null || $token->getRefreshExpiresAt() < $now || $user === null || $tenant === null) {
            throw new OAuthException('invalid_grant', 'Refresh token expired.');
        }
        $grantStarted = $token->getGrantStartedAt() ?? $now;
        if ($grantStarted->modify('+' . self::MAX_GRANT_AGE_DAYS . ' days') < $now) {
            $this->revokeGrant($grantId, 'grant reached its maximum age');
            throw new OAuthException('invalid_grant', 'The connection reached its maximum age, connect again.');
        }
        $this->assertStillAllowed($user, $tenant);

        return $this->mint($client, $user, $grantId, $token->canWrite(), 'oauth.token_refreshed', $grantStarted);
    }

    /** Revokes every token of a grant (disconnect, replay). Returns how many were live. */
    public function revokeGrant(string $grantId, string $reason): int
    {
        $sample = $this->em->getRepository(ApiToken::class)->findOneBy(['grantId' => $grantId]);
        $count = (int) $this->em->createQuery(
            'UPDATE ' . ApiToken::class . ' t SET t.revoked = true WHERE t.grantId = :g AND t.revoked = false',
        )->setParameter('g', $grantId)->execute();
        // Stamped with the organisation of the grant, so its admins see a replay in their own audit log.
        $this->audit->withTenant($sample?->getTenant(), fn () => $this->audit->logCustom(
            action: 'oauth.grant_revoked',
            entityType: 'ApiToken',
            entityId: $sample?->getId(),
            description: sprintf(
                'OAuth grant of %s (%s) revoked: %s, %d token(s)',
                $sample?->getUser()?->getUserIdentifier() ?? '?',
                $sample?->getOauthClient()?->getName() ?? '?',
                $reason,
                $count,
            ),
            userName: 'oauth',
        ));

        return $count;
    }

    public static function s256(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** The person and organisation are checked again at every exchange, not only at consent. */
    private function assertStillAllowed(User $user, Tenant $tenant): void
    {
        if (UserChecker::refusal($user) !== null
            || $user->getTenant()?->getId() !== $tenant->getId()
            || !$this->settings->isOauthEnabled($tenant)) {
            throw new OAuthException('invalid_grant', 'The account or the organisation does not allow this connection any more.');
        }
    }

    /** @return array{access_token: string, refresh_token: string, scope: string} */
    private function mint(OAuthClient $client, User $user, string $grantId, bool $canWrite, string $action, DateTimeImmutable $grantStarted): array
    {
        $access = bin2hex(random_bytes(32));
        $refresh = bin2hex(random_bytes(32));
        $now = new DateTimeImmutable();

        $token = (new ApiToken())
            ->setUser($user)
            ->setTenant($user->getTenant())
            ->setTokenHash(hash('sha256', $access))
            ->setLabel(mb_substr($client->getName(), 0, 80) . ' (OAuth)')
            ->setCanWrite($canWrite)
            ->setExpiresAt($now->modify('+' . self::ACCESS_LIFETIME_SECONDS . ' seconds'))
            ->bindToOAuthGrant($client, $grantId, hash('sha256', $refresh), self::refreshExpiry($now, $grantStarted), $grantStarted);
        $this->em->persist($token);
        $this->em->flush();

        $this->audit->withTenant($user->getTenant(), fn () => $this->audit->logCustom(
            action: $action,
            entityType: 'ApiToken',
            entityId: $token->getId(),
            description: sprintf('OAuth token for "%s" (%s) of %s', $client->getName(), $canWrite ? self::SCOPE_WRITE : self::SCOPE_READ, $user->getUserIdentifier()),
            userName: $user->getUserIdentifier(),
        ));

        return [
            'access_token' => $access,
            'refresh_token' => $refresh,
            'scope' => $canWrite ? self::SCOPE_READ . ' ' . self::SCOPE_WRITE : self::SCOPE_READ,
        ];
    }

    /** 90 days from now, never past the absolute end of the grant. */
    private static function refreshExpiry(DateTimeImmutable $now, DateTimeImmutable $grantStarted): DateTimeImmutable
    {
        $end = $grantStarted->modify('+' . self::MAX_GRANT_AGE_DAYS . ' days');
        $window = $now->modify('+' . self::REFRESH_LIFETIME_DAYS . ' days');

        return $window < $end ? $window : $end;
    }

    /**
     * The cap on clients nobody consented to yet. A flood must not shut the set-up out for everybody
     * (S41): at the cap the oldest unused clients make room, so a newcomer always gets a slot and
     * an attacker has to keep pace with the whole flow of a real person to push one out.
     */
    private function makeRoomForRegistration(): void
    {
        $unused = (int) $this->em->createQuery('SELECT COUNT(c.id) FROM ' . OAuthClient::class . ' c WHERE c.usedAt IS NULL')->getSingleScalarResult();
        $excess = $unused - (self::MAX_UNUSED_CLIENTS - 1);
        if ($excess <= 0) {
            return;
        }
        $oldest = $this->em->createQuery('SELECT c.id FROM ' . OAuthClient::class . ' c WHERE c.usedAt IS NULL ORDER BY c.createdAt ASC, c.id ASC')
            ->setMaxResults($excess)->getSingleColumnResult();
        $this->em->createQuery('DELETE ' . OAuthClient::class . ' c WHERE c.id IN (:ids) AND c.usedAt IS NULL')->setParameter('ids', $oldest)->execute();
    }

    /** Unused clients after an hour, spent codes after a day, long-dead OAuth tokens after the refresh window. */
    private function prune(): void
    {
        $day = new DateTimeImmutable('-1 day');
        $this->em->createQuery('DELETE ' . OAuthClient::class . ' c WHERE c.usedAt IS NULL AND c.createdAt < :d')
            ->setParameter('d', new DateTimeImmutable('-' . self::UNUSED_CLIENT_TTL_MINUTES . ' minutes'))->execute();
        $this->em->createQuery('DELETE ' . OAuthAuthorizationCode::class . ' c WHERE c.expiresAt < :d')->setParameter('d', $day)->execute();
        $this->em->createQuery('DELETE ' . ApiToken::class . ' t WHERE t.oauthClient IS NOT NULL AND t.refreshExpiresAt < :d')
            ->setParameter('d', new DateTimeImmutable('-30 days'))->execute();
    }
}
