<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\ApiToken;
use App\Entity\MfaToken;
use App\Entity\OAuthClient;
use App\Entity\Tenant;
use App\Entity\User;
use App\Mcp\McpSettings;
use App\Service\ApiTokenManager;
use App\Service\OAuth\OAuthServer;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * O1: the OAuth connector (claude.ai). Every protection has a test that fails without it:
 * redirect URI, PKCE, single-use code, replay revokes the grant, refresh rotation, token valid
 * on /mcp only, person / organisation re-checked at every exchange, consent needs CSRF.
 */
final class OAuthFlowTest extends WebTestCase
{
    private const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';
    private const string VERIFIER = 'a-very-long-code-verifier-0123456789-ABCDEFGHIJKLMNOP';

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot(); // one entity manager across requests: settings written here are what the app reads
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $id = uniqid('oa_', true);
        $this->tenant = (new Tenant())->setName('OAuth Org ' . $id)->setCode('oa_' . str_replace('.', '', $id));
        $this->em->persist($this->tenant);
        $this->user = $this->makeUser($id, ['ROLE_ISB']);
        $settings = static::getContainer()->get(McpSettings::class);
        $settings->setEnabled($this->tenant, true);
        $settings->setWriteEnabled($this->tenant, true);
        $settings->setOauthEnabled($this->tenant, true);
    }

    /** The app clears the entity manager after a request, so a Tenant held by the test is detached. */
    private function freshTenant(): Tenant
    {
        return $this->em->find(Tenant::class, $this->tenant->getId());
    }

    private function makeUser(string $id, array $roles): User
    {
        $user = (new User())->setEmail($id . '@example.test')->setFirstName('Olga')->setLastName('Auth')
            ->setRoles($roles)->setPassword('hashed')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    // ---- discovery -------------------------------------------------------------------------

    #[Test]
    public function discoveryDocumentsPointAtEachOtherAndDemandPkce(): void
    {
        $this->client->request('GET', '/.well-known/oauth-protected-resource');
        self::assertResponseIsSuccessful();
        $resource = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertStringEndsWith('/mcp', $resource['resource']);

        $this->client->request('GET', '/.well-known/oauth-protected-resource/mcp');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/.well-known/oauth-authorization-server');
        $meta = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([$meta['issuer']], $resource['authorization_servers']);
        self::assertSame(['S256'], $meta['code_challenge_methods_supported']);
        self::assertSame(['none'], $meta['token_endpoint_auth_methods_supported']);
        self::assertSame($meta['issuer'] . '/oauth/token', $meta['token_endpoint']);
        self::assertStringEndsWith('/oauth/register', $meta['registration_endpoint']);
    }

    #[Test]
    public function mcpAnswers401WithThePointerToTheMetadata(): void
    {
        $this->client->request('POST', '/mcp', content: '{}');
        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('resource_metadata="', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));

        $this->client->request('POST', '/mcp', server: ['HTTP_AUTHORIZATION' => 'Bearer nope'], content: '{}');
        self::assertResponseStatusCodeSame(401);
        self::assertStringContainsString('resource_metadata="', (string) $this->client->getResponse()->headers->get('WWW-Authenticate'));
    }

    // ---- registration ----------------------------------------------------------------------

    #[Test]
    public function registrationNeedsAnAllowedRedirectAndAPublicClient(): void
    {
        foreach ([
            ['redirect_uris' => ['https://evil.example/cb']],
            ['redirect_uris' => ['http://claude.ai/cb']],
            ['redirect_uris' => []],
            ['redirect_uris' => 'https://claude.ai/cb'],
            ['redirect_uris' => array_fill(0, 6, self::REDIRECT)],
            ['redirect_uris' => [self::REDIRECT], 'token_endpoint_auth_method' => 'client_secret_basic'],
            ['redirect_uris' => [self::REDIRECT], 'grant_types' => ['client_credentials']],
            [],
        ] as $bad) {
            $this->client->jsonRequest('POST', '/oauth/register', $bad);
            self::assertResponseStatusCodeSame(400, json_encode($bad));
        }

        $client = $this->register();
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $client['client_id']);
        self::assertSame('none', $client['token_endpoint_auth_method']);
        self::assertArrayNotHasKey('client_secret', $client);
    }

    #[Test]
    public function aRegisteredClientHasNoRightsAndAnUnusedOneIsPruned(): void
    {
        $client = $this->register();
        $old = $this->em->getConnection();
        $old->executeStatement('UPDATE oauth_clients SET created_at = ? WHERE client_id = ?', ['2000-01-01 00:00:00', $client['client_id']]);
        $this->register();
        self::assertNull(static::getContainer()->get(OAuthServer::class)->findClient($client['client_id']));
    }

    // ---- authorization endpoint --------------------------------------------------------------

    #[Test]
    public function anAnonymousVisitorIsSentToTheLogin(): void
    {
        $c = $this->register();
        $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        self::assertResponseRedirects();
        self::assertStringContainsString('login', (string) $this->client->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function anUnregisteredRedirectIsShownNeverFollowed(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        foreach (['https://evil.example/cb', self::REDIRECT . '/', self::REDIRECT . '?x=1', ''] as $uri) {
            $this->client->request('GET', '/oauth/authorize?' . http_build_query(['redirect_uri' => $uri] + $this->params($c['client_id'])));
            self::assertResponseStatusCodeSame(400, $uri);
            self::assertFalse($this->client->getResponse()->headers->has('Location'), 'no redirect to ' . $uri);
        }
        $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params('0123456789abcdef0123456789abcdef')));
        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function pkceWithS256IsMandatory(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $good = $this->params($c['client_id']);
        foreach ([
            ['code_challenge' => null], ['code_challenge_method' => null], ['code_challenge_method' => 'plain'],
            ['code_challenge' => 'short'], ['response_type' => 'token'], ['resource' => 'https://other.example/mcp'],
        ] as $override) {
            $this->client->request('GET', '/oauth/authorize?' . http_build_query(array_filter($override + $good, static fn ($v) => $v !== null)));
            self::assertResponseRedirects(null, 302, json_encode($override));
            $location = (string) $this->client->getResponse()->headers->get('Location');
            self::assertStringStartsWith(self::REDIRECT . '?', $location);
            self::assertStringContainsString('error=', $location);
            self::assertStringNotContainsString('code=', $location);
            self::assertStringContainsString('state=xyz', $location);
        }
    }

    #[Test]
    public function theConsentPageNamesTheTargetHostAndOffersWriteOnlyWhenAllowed(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('claude.ai', $crawler->filter('.user-select-all')->text());
        self::assertCount(1, $crawler->filter('input[name=can_write]'));
        self::assertStringContainsString(
            'form-action \'self\' https://claude.ai',
            (string) $this->client->getResponse()->headers->get('Content-Security-Policy'),
            'the redirect after the consent POST must be allowed by the page CSP',
        );

        static::getContainer()->get(McpSettings::class)->setWriteEnabled($this->freshTenant(), false);
        $crawler = $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        self::assertCount(0, $crawler->filter('input[name=can_write]'));
    }

    #[Test]
    public function aReviewerRoleGetsNoWriteScopeEvenWhenForced(): void
    {
        $auditor = $this->makeUser(uniqid('aud_', true), ['ROLE_AUDITOR']);
        $c = $this->register();
        $this->client->loginUser($auditor);
        $tokens = $this->consentAndExchange($c['client_id'], write: true);
        self::assertSame('mcp:read', $tokens['scope']);
    }

    #[Test]
    public function theConsentPostNeedsACsrfToken(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        $this->client->request('POST', '/oauth/authorize', $this->params($c['client_id']) + ['decision' => 'approve', '_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->client->getResponse()->headers->has('Location'));
    }

    #[Test]
    public function declineSendsAccessDeniedAndNoCode(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        $this->client->request('POST', '/oauth/authorize', $this->params($c['client_id']) + ['decision' => 'deny', '_token' => $this->csrf($crawler)]);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('error=access_denied', $location);
        self::assertStringNotContainsString('code=', $location);
    }

    #[Test]
    public function anOrganisationWithoutTheOauthSwitchRefusesConsent(): void
    {
        static::getContainer()->get(McpSettings::class)->setOauthEnabled($this->freshTenant(), false);
        $c = $this->register();
        $this->client->loginUser($this->user);
        $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        self::assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function aClientNameCannotCarryControlOrBidiCharacters(): void
    {
        $this->client->jsonRequest('POST', '/oauth/register', ['client_name' => "Cl\u{202E}aude\u{200B}\n", 'redirect_uris' => [self::REDIRECT]]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('Cl aude', json_decode((string) $this->client->getResponse()->getContent(), true)['client_name']);
    }

    #[Test]
    public function anUnusedClientIsPrunedAfterAnHour(): void
    {
        $client = $this->register();
        $this->em->getConnection()->executeStatement('UPDATE oauth_clients SET created_at = ? WHERE client_id = ?', [gmdate('Y-m-d H:i:s', time() - 2 * 3600), $client['client_id']]);
        $this->register();
        self::assertNull(static::getContainer()->get(OAuthServer::class)->findClient($client['client_id']));
    }

    #[Test]
    public function noConsentWhileImpersonating(): void
    {
        $admin = $this->makeUser(uniqid('adm_', true), ['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);
        $c = $this->register();
        $this->client->loginUser($admin);
        $this->client->request('GET', '/oauth/authorize?_switch_user=' . urlencode($this->user->getUserIdentifier()));
        $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($c['client_id'])));
        self::assertResponseStatusCodeSame(403);
    }

    // ---- token endpoint ----------------------------------------------------------------------

    #[Test]
    public function theTokenWorksOnMcpAndOnNothingElse(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $tokens = $this->consentAndExchange($c['client_id']);
        self::assertSame('mcp:read', $tokens['scope']);

        $this->mcp($tokens['access_token']);
        self::assertResponseIsSuccessful();
        foreach (['/api', '/de/dashboard'] as $path) {
            $this->client->request('GET', $path, server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $tokens['access_token']]);
            self::assertResponseStatusCodeSame(401, $path);
        }
        // Only hashes are stored.
        $row = $this->em->getRepository(ApiToken::class)->findOneBy(['tokenHash' => hash('sha256', $tokens['access_token'])]);
        self::assertInstanceOf(ApiToken::class, $row);
        self::assertSame(hash('sha256', $tokens['refresh_token']), $row->getRefreshHash());
        self::assertLessThanOrEqual(OAuthServer::ACCESS_LIFETIME_SECONDS + 5, $row->getExpiresAt()->getTimestamp() - time());
    }

    #[Test]
    public function aWrongVerifierBurnsTheCode(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $code = $this->consent($c['client_id']);
        $this->token(['grant_type' => 'authorization_code', 'client_id' => $c['client_id'], 'code' => $code, 'redirect_uri' => self::REDIRECT, 'code_verifier' => str_repeat('x', 50)]);
        self::assertResponseStatusCodeSame(400);
        $this->token($this->codeForm($c['client_id'], $code));
        self::assertResponseStatusCodeSame(400, 'the right verifier does not revive a code that saw a wrong one');
    }

    #[Test]
    public function aCodeIsBoundToItsClientAndRedirect(): void
    {
        $a = $this->register();
        $b = $this->register();
        $this->client->loginUser($this->user);
        $code = $this->consent($a['client_id']);
        $this->token($this->codeForm($b['client_id'], $code));
        self::assertResponseStatusCodeSame(400, 'another client');

        $code = $this->consent($a['client_id']);
        $this->token(['redirect_uri' => 'https://claude.ai/other'] + $this->codeForm($a['client_id'], $code));
        self::assertResponseStatusCodeSame(400, 'another redirect URI');
    }

    #[Test]
    public function aCodeExpiresAfterAMinute(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $code = $this->consent($c['client_id']);
        $this->em->getConnection()->executeStatement('UPDATE oauth_authorization_codes SET expires_at = ? WHERE code_hash = ?', ['2000-01-01 00:00:00', hash('sha256', $code)]);
        $this->token($this->codeForm($c['client_id'], $code));
        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function aReplayedCodeRevokesTheTokensMadeFromIt(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $code = $this->consent($c['client_id']);
        $this->token($this->codeForm($c['client_id'], $code));
        $first = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->mcp($first['access_token']);
        self::assertResponseIsSuccessful();

        $this->token($this->codeForm($c['client_id'], $code));
        self::assertResponseStatusCodeSame(400);

        $this->mcp($first['access_token']);
        self::assertResponseStatusCodeSame(401, 'the replay must take the first tokens down');
    }

    #[Test]
    public function refreshRotatesAndAReplayRevokesTheWholeChain(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t1 = $this->consentAndExchange($c['client_id']);

        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        self::assertResponseIsSuccessful();
        $t2 = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertNotSame($t1['refresh_token'], $t2['refresh_token']);
        $this->mcp($t2['access_token']);
        self::assertResponseIsSuccessful();
        $this->mcp($t1['access_token']);
        self::assertResponseStatusCodeSame(401, 'the old access token ends with the rotation');

        // The spent refresh token comes back: somebody copied it. Everything of the grant goes.
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_grant', json_decode((string) $this->client->getResponse()->getContent(), true)['error']);
        $this->mcp($t2['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t2['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function aRefreshTokenBelongsToItsClient(): void
    {
        $a = $this->register();
        $b = $this->register();
        $this->client->loginUser($this->user);
        $t = $this->consentAndExchange($a['client_id']);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $b['client_id'], 'refresh_token' => $t['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $a['client_id'], 'refresh_token' => $t['refresh_token']]);
        self::assertResponseIsSuccessful('a wrong-client attempt must not spend the token');
    }

    #[Test]
    public function aDeactivatedPersonCannotRefreshNorUseTheToken(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t = $this->consentAndExchange($c['client_id']);
        $this->em->getConnection()->executeStatement('UPDATE users SET is_active = FALSE WHERE id = ?', [$this->user->getId()]);
        $this->em->clear();

        $this->client->getCookieJar()->clear(); // the app server has no browser session
        $this->mcp($t['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function switchingOauthOffCutsExistingConnectionsAndRefresh(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t = $this->consentAndExchange($c['client_id']);

        static::getContainer()->get(McpSettings::class)->setOauthEnabled($this->freshTenant(), false);

        $this->mcp($t['access_token']);
        self::assertResponseStatusCodeSame(403);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t['refresh_token']]);
        self::assertResponseStatusCodeSame(400);

        // A hand-made token of the same person keeps working: it is another switch.
        $plain = static::getContainer()->get(ApiTokenManager::class)->mint($this->em->find(User::class, $this->user->getId()), 'manual');
        $this->mcp($plain);
        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function aRoleChangeRevokesTheOauthTokens(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t = $this->consentAndExchange($c['client_id']);

        $user = $this->em->find(User::class, $this->user->getId());
        $user->setRoles(['ROLE_ADMIN']);
        $this->em->flush();
        $this->em->clear();

        $this->mcp($t['access_token']);
        self::assertResponseStatusCodeSame(401);
    }

    #[Test]
    public function disconnectingTheAppRevokesTheWholeGrant(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t1 = $this->consentAndExchange($c['client_id']);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        $t2 = json_decode((string) $this->client->getResponse()->getContent(), true);

        $row = $this->em->getRepository(ApiToken::class)->findOneBy(['tokenHash' => hash('sha256', $t2['access_token'])]);
        static::getContainer()->get(ApiTokenManager::class)->revoke($row);

        $this->mcp($t2['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t2['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
    }

    #[Test]
    public function theTokenEndpointRefusesUnknownGrantsAndLeavesNoCache(): void
    {
        $this->token(['grant_type' => 'client_credentials']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('unsupported_grant_type', json_decode((string) $this->client->getResponse()->getContent(), true)['error']);
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    // ---- S41: lifecycle of a grant -----------------------------------------------------------

    private function liveOauthTokens(): int
    {
        return (int) $this->em->createQuery('SELECT COUNT(t.id) FROM ' . ApiToken::class . ' t WHERE t.user = :u AND t.oauthClient IS NOT NULL AND t.revoked = false')
            ->setParameter('u', $this->em->find(User::class, $this->user->getId()))->getSingleScalarResult();
    }

    private function backdateGrant(int $days): void
    {
        $this->em->createQuery('UPDATE ' . ApiToken::class . ' t SET t.grantStartedAt = :d WHERE t.grantId IS NOT NULL')
            ->setParameter('d', new \DateTimeImmutable('-' . $days . ' days'))->execute();
        $this->em->clear();
    }

    #[Test]
    public function aGrantEndsAtItsAbsoluteAgeHoweverOftenItWasRefreshed(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t1 = $this->consentAndExchange($c['client_id']);
        $this->backdateGrant(OAuthServer::MAX_GRANT_AGE_DAYS + 1);

        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
        self::assertSame('invalid_grant', json_decode((string) $this->client->getResponse()->getContent(), true)['error']);
        $this->mcp($t1['access_token']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, $this->liveOauthTokens(), 'an expired grant leaves no live token');
    }

    #[Test]
    public function theRefreshWindowNeverReachesPastTheEndOfTheGrant(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t1 = $this->consentAndExchange($c['client_id']);
        $this->backdateGrant(OAuthServer::MAX_GRANT_AGE_DAYS - 10);

        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        self::assertResponseIsSuccessful();
        $t2 = json_decode((string) $this->client->getResponse()->getContent(), true);
        $row = $this->em->getRepository(ApiToken::class)->findOneBy(['refreshHash' => hash('sha256', $t2['refresh_token'])]);
        $end = $row->getGrantStartedAt()->modify('+' . OAuthServer::MAX_GRANT_AGE_DAYS . ' days');
        self::assertLessThanOrEqual($end->getTimestamp(), $row->getRefreshExpiresAt()->getTimestamp());
        self::assertSame(
            $this->em->getRepository(ApiToken::class)->findOneBy(['refreshHash' => hash('sha256', $t2['refresh_token'])])->getGrantStartedAt()->getTimestamp(),
            $row->getGrantStartedAt()->getTimestamp(),
        );
    }

    #[Test]
    public function aNewPasswordEndsEveryTokenOfTheAccountButALoginRehashDoesNot(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t = $this->consentAndExchange($c['client_id']);
        $manager = static::getContainer()->get(ApiTokenManager::class);
        $manager->mint($this->em->find(User::class, $this->user->getId()), 'hand', 30);
        self::assertSame(1, $this->liveOauthTokens());

        // the same password in a stronger hash (login re-hash) ends nothing
        $user = $this->em->find(User::class, $this->user->getId());
        $user->upgradePasswordHash('stronger-hash-of-the-same-password');
        $this->em->flush();
        self::assertSame(1, $this->liveOauthTokens(), 'a re-hash keeps the OAuth grant');
        self::assertFalse($this->em->getRepository(ApiToken::class)->findOneBy(['user' => $user, 'oauthClient' => null])->isRevoked(), 'a re-hash keeps the hand-made token');

        // a new password (profile, administrator, reset link, import) ends all of them
        $user->setPassword('another-hash');
        $this->em->flush();

        self::assertSame(0, $this->liveOauthTokens(), 'password change ends the OAuth grant');
        $this->mcp($t['access_token']);
        self::assertResponseStatusCodeSame(401);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t['refresh_token']]);
        self::assertResponseStatusCodeSame(400);
        $handRow = $this->em->getRepository(ApiToken::class)->findOneBy(['user' => $user, 'oauthClient' => null]);
        self::assertTrue($handRow->isRevoked(), 'a hand-made token ends with the old password too');
    }

    #[Test]
    public function aChangedSecondFactorEndsTheOauthGrantsButItsUseDoesNot(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $this->consentAndExchange($c['client_id']);
        $user = $this->em->find(User::class, $this->user->getId());

        // use of a factor: counters and stamps change on every login
        $factor = (new MfaToken())->setUser($user)->setTokenType('totp')->setSecret('s3cret')->setIsActive(true);
        $this->em->persist($factor);
        $this->em->flush(); // enrolment is a change of the factor: grants are gone
        self::assertSame(0, $this->liveOauthTokens(), 'enrolling a factor ends the grants');

        $c2 = $this->register();
        $this->consentAndExchange($c2['client_id']);
        $factor = $this->em->getRepository(MfaToken::class)->findOneBy(['user' => $user]);
        $factor->setCounter(($factor->getCounter() ?? 0) + 1);
        $factor->recordUsage();
        $this->em->flush();
        self::assertSame(1, $this->liveOauthTokens(), 'a login with the factor keeps the grants');

        $this->em->remove($factor);
        $this->em->flush();
        self::assertSame(0, $this->liveOauthTokens(), 'removing the factor ends the grants');

        // an unconfirmed draft (GET set-up page) touches nothing
        $this->consentAndExchange($this->register()['client_id']);
        $draft = (new MfaToken())->setUser($this->em->find(User::class, $this->user->getId()))->setTokenType('totp')->setSecret('d')->setIsActive(false);
        $this->em->persist($draft);
        $this->em->flush();
        $this->em->remove($draft);
        $this->em->flush();
        self::assertSame(1, $this->liveOauthTokens(), 'a pending draft is no factor');
    }

    #[Test]
    public function aRefreshDoesNotRefillTheRateLimitBucket(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $t1 = $this->consentAndExchange($c['client_id']);
        $this->token(['grant_type' => 'refresh_token', 'client_id' => $c['client_id'], 'refresh_token' => $t1['refresh_token']]);
        $t2 = json_decode((string) $this->client->getResponse()->getContent(), true);
        $rows = $this->em->getRepository(ApiToken::class)->findBy(['user' => $this->em->find(User::class, $this->user->getId())]);
        self::assertGreaterThanOrEqual(2, count($rows));

        $subscriber = static::getContainer()->get(\App\EventSubscriber\ApiRateLimitSubscriber::class);
        $key = new \ReflectionMethod($subscriber, 'keyFor');
        $keys = [];
        foreach ($rows as $row) {
            $request = new \Symfony\Component\HttpFoundation\Request();
            $request->attributes->set(\App\Security\ApiTokenAuthenticator::TOKEN_ATTRIBUTE, $row);
            $keys[] = $key->invoke($subscriber, $request);
        }
        self::assertCount(1, array_unique($keys), 'all tokens of one grant share one bucket');
        self::assertStringStartsWith('grant:', $keys[0]);
        unset($t2);
    }

    #[Test]
    public function aFloodOfRegistrationsCannotShutTheSetupOut(): void
    {
        $this->client->loginUser($this->user);
        for ($i = 0; $i < OAuthServer::MAX_UNUSED_CLIENTS; ++$i) {
            $this->em->persist(new OAuthClient('flood ' . $i, [self::REDIRECT]));
        }
        $this->em->flush();

        $c = $this->register(); // a real person still gets a slot
        $unused = (int) $this->em->createQuery('SELECT COUNT(c.id) FROM ' . OAuthClient::class . ' c WHERE c.usedAt IS NULL')->getSingleScalarResult();
        self::assertLessThanOrEqual(OAuthServer::MAX_UNUSED_CLIENTS, $unused);
        self::assertNotNull(static::getContainer()->get(OAuthServer::class)->findClient($c['client_id']));
    }

    #[Test]
    public function anIpv6AddressIsCutToItsSlash64ForPublicRateLimits(): void
    {
        $a = \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('2001:db8:1:2:aaaa:bbbb:cccc:dddd');
        $b = \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('2001:db8:1:2:1::1');
        $other = \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('2001:db8:1:3::1');
        self::assertSame($a, $b);
        self::assertNotSame($a, $other);
        self::assertSame('203.0.113.5', \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('::ffff:203.0.113.5'));
        self::assertSame('::1', \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('::1'));
        self::assertSame('203.0.113.7', \App\EventSubscriber\PublicPathRateLimitSubscriber::clientKey('203.0.113.7'));
    }

    #[Test]
    public function tokenIssueAndFailedExchangeAreInTheAuditLogOfTheOrganisation(): void
    {
        $c = $this->register();
        $this->client->loginUser($this->user);
        $first = $this->consent($c['client_id']);
        $code = $this->consent($c['client_id']);
        $this->client->getCookieJar()->clear(); // the token endpoint is anonymous: no person, no organisation in the context
        $this->token($this->codeForm($c['client_id'], $first));
        self::assertResponseIsSuccessful();
        $form = $this->codeForm($c['client_id'], $code);
        $form['code_verifier'] = str_repeat('x', 50); // wrong verifier
        $this->token($form);
        self::assertResponseStatusCodeSame(400);

        foreach (['oauth.token_issued', 'oauth.exchange_failed'] as $action) {
            $row = $this->em->getRepository(\App\Entity\AuditLog::class)->findOneBy(['action' => $action], ['id' => 'DESC']);
            self::assertNotNull($row, $action);
            self::assertSame($this->tenant->getId(), $row->getTenant()?->getId(), $action . ' must carry the organisation of the grant');
        }
    }

    // ---- helpers -------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function register(): array
    {
        $this->client->jsonRequest('POST', '/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [self::REDIRECT], 'token_endpoint_auth_method' => 'none']);
        self::assertResponseStatusCodeSame(201);

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /** @return array<string, string> */
    private function params(string $clientId): array
    {
        return [
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => self::REDIRECT,
            'code_challenge' => OAuthServer::s256(self::VERIFIER), 'code_challenge_method' => 'S256', 'state' => 'xyz',
        ];
    }

    private function csrf(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return $crawler->filter('form[action$="/oauth/authorize"] input[name=_token]')->attr('value');
    }

    /** Consent as the logged-in client user; returns the plaintext code. */
    private function consent(string $clientId, bool $write = false): string
    {
        $crawler = $this->client->request('GET', '/oauth/authorize?' . http_build_query($this->params($clientId)));
        self::assertResponseIsSuccessful();
        $form = $this->params($clientId) + ['decision' => 'approve', '_token' => $this->csrf($crawler)];
        if ($write) {
            $form['can_write'] = '1';
        }
        $this->client->request('POST', '/oauth/authorize', $form);
        self::assertResponseRedirects();
        parse_str((string) parse_url((string) $this->client->getResponse()->headers->get('Location'), PHP_URL_QUERY), $query);
        self::assertSame('xyz', $query['state']);
        self::assertArrayHasKey('code', $query);

        return $query['code'];
    }

    /** @return array<string, string> */
    private function codeForm(string $clientId, string $code): array
    {
        return ['grant_type' => 'authorization_code', 'client_id' => $clientId, 'code' => $code, 'redirect_uri' => self::REDIRECT, 'code_verifier' => self::VERIFIER];
    }

    /** @return array<string, mixed> */
    private function consentAndExchange(string $clientId, bool $write = false): array
    {
        $code = $this->consent($clientId, $write);
        $this->token($this->codeForm($clientId, $code));
        self::assertResponseIsSuccessful();

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    /** @param array<string, string> $form */
    private function token(array $form): void
    {
        $this->client->request('POST', '/oauth/token', $form);
    }

    private function mcp(string $token): void
    {
        $this->client->request('POST', '/mcp', server: ['HTTP_AUTHORIZATION' => 'Bearer ' . $token, 'CONTENT_TYPE' => 'application/json'], content: '{"jsonrpc":"2.0","id":1,"method":"ping"}');
    }
}
