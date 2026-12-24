<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Repository\TenantRepository;
use App\Service\PostureSnapshotService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * F43 Trust-Center — HTTP-level tests for PublicPostureController.
 *
 * Two variants:
 *  A. Pure unit tests (no kernel) — validate controller guard logic.
 *  B. WebTestCase HTTP tests — validate routing + security.yaml gate.
 *     These tests require a DB connection; when not available they are
 *     skipped with a clear infra message so CI can distinguish test failures
 *     from infra failures.
 */
final class PublicPostureControllerTest extends WebTestCase
{
    // ── WebTestCase HTTP tests ─────────────────────────────────────────────────

    #[Test]
    public function invalidTokenReturns404(): void
    {
        $client = static::createClient();
        $this->skipIfNoDatabaseConnection($client);

        $client->request('GET', '/trust/this-token-does-not-exist-at-all-99999');

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function routeHasNoLocalePrefix(): void
    {
        $client = static::createClient();
        $this->skipIfNoDatabaseConnection($client);

        // A locale-prefixed variant must NOT match (would redirect to login or 404 for wrong locale)
        // The un-prefixed /trust/... path must not redirect to a /{locale}/... path
        $client->request('GET', '/trust/nonexistent-token-xyz');

        // Should be 404 (no such token) and NOT a 302 redirect to /de/trust/...
        $response = $client->getResponse();
        self::assertNotSame(
            302,
            $response->getStatusCode(),
            'Route must not redirect to a locale-prefixed URL. Got: ' . $response->headers->get('Location')
        );
        self::assertSame(404, $response->getStatusCode());
    }

    #[Test]
    public function storedHashIsNotAWorkingToken(): void
    {
        // S37b (T18): the table holds only the hash; presenting the stored value must not open the page.
        $client = static::createClient();
        $this->skipIfNoDatabaseConnection($client);

        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('pp', true));
        $tenant = (new Tenant())->setName('Posture ' . $uid)->setCode('pp_' . $uid);
        $tenant->issuePublicPostureToken();
        $em->persist($tenant);
        $em->flush();

        $client->request('GET', '/trust/' . $tenant->getPublicPostureToken());
        self::assertResponseStatusCodeSame(404);
    }

    /** S48 (Z-06): a link of a switched-off organisation answers like an unknown one. */
    #[Test]
    public function linkOfASwitchedOffOrganisationReturns404AndOfAnActiveOneStillWorks(): void
    {
        $client = static::createClient();
        $this->skipIfNoDatabaseConnection($client);

        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('pq', true));
        $tenant = (new Tenant())->setName('Posture ' . $uid)->setCode('pq_' . $uid)->setIsActive(true);
        $token = $tenant->issuePublicPostureToken();
        $tenant->setPublicPostureEnabled(true);
        $em->persist($tenant);
        $em->flush();

        $client->request('GET', '/trust/' . $token);
        self::assertResponseIsSuccessful();

        $tenant->setIsActive(false);
        $em->flush();
        $client->request('GET', '/trust/' . $token);
        self::assertResponseStatusCodeSame(404);
    }

    // ── Guard-logic unit tests (no kernel) ────────────────────────────────────

    #[Test]
    public function controllerGuard_issuedTokenIsStoredAsHashOnly(): void
    {
        $tenant = new Tenant();
        $token = $tenant->issuePublicPostureToken();

        self::assertNotSame($token, $tenant->getPublicPostureToken(), 'the clear token is not stored');
        self::assertSame(hash('sha256', $token), $tenant->getPublicPostureToken());
        self::assertTrue($tenant->matchesPublicPostureToken($token));
        self::assertFalse($tenant->matchesPublicPostureToken((string) $tenant->getPublicPostureToken()), 'the hash is no token');
    }

    #[Test]
    public function controllerGuard_tokenExpires(): void
    {
        $tenant = new Tenant();
        $issued = new DateTimeImmutable('2026-01-01');
        $tenant->issuePublicPostureToken($issued);

        self::assertFalse($tenant->isPublicPostureTokenExpired($issued->modify('+364 days')));
        self::assertTrue($tenant->isPublicPostureTokenExpired($issued->modify('+365 days')));
        self::assertTrue((new Tenant())->isPublicPostureTokenExpired(), 'a token without expiry date counts as expired');
    }

    #[Test]
    public function controllerGuard_extendMovesTheExpiryNotTheToken(): void
    {
        $tenant = new Tenant();
        $token = $tenant->issuePublicPostureToken(new DateTimeImmutable('2026-01-01'));
        $tenant->extendPublicPostureToken(new DateTimeImmutable('2026-06-01'));

        self::assertTrue($tenant->matchesPublicPostureToken($token));
        self::assertSame('2027-06-01', $tenant->getPublicPostureTokenExpiresAt()?->format('Y-m-d'));
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function skipIfNoDatabaseConnection(KernelBrowser $client): void
    {
        try {
            // Use the client's already-booted container — calling static::getContainer()
            // before createClient() would boot the kernel twice (LogicException in CI
            // where the DB is present so the skip-branch is not taken).
            $em = $client->getContainer()->get('doctrine.orm.entity_manager');
            // executeQuery() is public + forces a real connection (connect() is
            // protected in DBAL 4.x). Throws if the DB is unreachable.
            $em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Database not available: ' . $e->getMessage());
        }
    }
}
