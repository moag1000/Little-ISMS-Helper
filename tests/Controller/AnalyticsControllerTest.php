<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\KpiSnapshot;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\Test;

/**
 * Functional tests for AnalyticsController
 *
 * Tests analytics dashboard and API including:
 * - Dashboard view
 * - Heat map data
 * - Compliance radar data
 * - Trend data
 * - Export functionality (risks, assets, compliance)
 */
class AnalyticsControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        if ($this->testUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->testUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        if ($this->testTenant) {
            try {
                $tenant = $this->entityManager->find(Tenant::class, $this->testTenant->getId());
                if ($tenant) {
                    $this->entityManager->remove($tenant);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        try {
            $this->entityManager->flush();
        } catch (\Exception $e) {
            // Ignore
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uniqueId = uniqid('test_', true);

        $this->testTenant = new Tenant();
        $this->testTenant->setName('Test Tenant ' . $uniqueId);
        $this->testTenant->setCode('test_tenant_' . $uniqueId);
        $this->entityManager->persist($this->testTenant);

        $this->testUser = new User();
        $this->testUser->setEmail('testuser_' . $uniqueId . '@example.com');
        $this->testUser->setFirstName('Test');
        $this->testUser->setLastName('User');
        $this->testUser->setRoles(['ROLE_USER']);
        $this->testUser->setPassword('hashed_password');
        $this->testUser->setTenant($this->testTenant);
        $this->testUser->setIsActive(true);
        $this->entityManager->persist($this->testUser);

        $this->entityManager->flush();
    }

    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);
    }

    private function loginAsManager(): void
    {
        $this->testUser->setRoles(['ROLE_MANAGER']);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);
    }

    // ========== DASHBOARD TESTS ==========

    #[Test]
    public function testDashboardRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDashboardDisplaysForUser(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics');
        $this->assertResponseIsSuccessful();
    }

    // ========== HEAT MAP TESTS ==========

    #[Test]
    public function testHeatMapRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/heat-map');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testHeatMapReturnsJsonForUser(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/heat-map');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function testHeatMapContainsExpectedFields(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/heat-map');

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('matrix', $response);
        $this->assertArrayHasKey('total_risks', $response);
    }

    // ========== COMPLIANCE RADAR TESTS ==========

    #[Test]
    public function testComplianceRadarRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/compliance-radar');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testComplianceRadarReturnsJsonForUser(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/compliance-radar');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function testComplianceRadarContainsExpectedFields(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/compliance-radar');

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('data', $response);
        $this->assertArrayHasKey('overall_compliance', $response);
    }

    // ========== TRENDS TESTS ==========

    #[Test]
    public function testTrendsRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/trends');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testTrendsReturnsJsonForUser(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/trends');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function testTrendsContainsExpectedFields(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/trends');

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('risks', $response);
        $this->assertArrayHasKey('assets', $response);
        $this->assertArrayHasKey('incidents', $response);
    }

    #[Test]
    public function testTrendsAcceptsPeriodParameter(): void
    {
        // The risk trend is now sourced from real KpiSnapshot history (one
        // point per month that has a snapshot), not from a fabricated recount
        // of today's risks. Seed 6 monthly snapshots → expect 6 data points.
        for ($i = 0; $i < 6; $i++) {
            $snapshot = new KpiSnapshot();
            $snapshot->setTenant($this->testTenant);
            $snapshot->setSnapshotDate(new \DateTimeImmutable("first day of -{$i} months"));
            $snapshot->setKpiData([
                'total_risks' => 10 + $i,
                'high_risks' => 3,
                'critical_risks' => 1,
            ]);
            $this->entityManager->persist($snapshot);
        }
        $this->entityManager->flush();

        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/trends?period=6');
        $this->assertResponseIsSuccessful();

        $response = json_decode($this->client->getResponse()->getContent(), true);
        // One data point per month with a snapshot.
        $this->assertCount(6, $response['risks']);
        $this->assertSame(1, $response['risks'][0]['critical']);
        $this->assertSame(3, $response['risks'][0]['high']);
    }

    // ========== EXPORT TESTS ==========

    #[Test]
    public function testExportIsForbiddenForPlainUser(): void
    {
        // CSV exports are read-only: auditors (and above) may export, plain users not.
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/analytics/api/export/risks');
        $this->assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function testAsyncExportEndpointsRequireAuditorRole(): void
    {
        // The async dispatch is CSRF-protected (CSRF runs before IsGranted),
        // so assert the role gate on the attributes directly. ROLE_AUDITOR is
        // inherited by ROLE_MANAGER and the holding ROLE_KONZERN_AUDITOR.
        foreach (['exportDataDispatch', 'exportDownload', 'exportData'] as $method) {
            $attributes = (new \ReflectionMethod(\App\Controller\AnalyticsController::class, $method))
                ->getAttributes(\Symfony\Component\Security\Http\Attribute\IsGranted::class);
            $roles = array_map(static fn (\ReflectionAttribute $a): mixed => $a->newInstance()->attribute, $attributes);
            self::assertContains('ROLE_AUDITOR', $roles, $method . ' must carry #[IsGranted(\'ROLE_AUDITOR\')]');
            self::assertNotContains('ROLE_MANAGER', $roles, $method . ' must not lock auditors out of read-only exports');
        }
    }

    #[Test]
    public function testExportRisksReturnsCsvForAuditor(): void
    {
        $this->testUser->setRoles(['ROLE_AUDITOR']);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $this->client->request('GET', '/en/analytics/api/export/risks');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function testExportAssetsReturnsCsvForHoldingAuditor(): void
    {
        $this->testUser->setRoles(['ROLE_KONZERN_AUDITOR']);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $this->client->request('GET', '/en/analytics/api/export/assets');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function testDashboardOffersCsvExportsToAuditor(): void
    {
        $this->testUser->setRoles(['ROLE_AUDITOR']);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/analytics');

        $this->assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('form[action*="/analytics/export/"]'));
    }

    #[Test]
    public function testSyncExportIsDeniedForAnAuditorWithoutOrganisation(): void
    {
        // Restoring auditor access must not widen the organisation scope.
        $this->testUser->setRoles(['ROLE_AUDITOR'])->setTenant(null);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $this->client->request('GET', '/en/analytics/api/export/risks');

        $this->assertResponseStatusCodeSame(403);
    }

    #[Test]
    public function testExportRisksRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/export/risks');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportRisksReturnsCsvForManager(): void
    {
        $this->loginAsManager();
        $this->client->request('GET', '/en/analytics/api/export/risks');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function testExportAssetsRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/export/assets');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportAssetsReturnsCsvForManager(): void
    {
        $this->loginAsManager();
        $this->client->request('GET', '/en/analytics/api/export/assets');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function testExportComplianceRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/analytics/api/export/compliance');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportComplianceReturnsCsvForManager(): void
    {
        $this->loginAsManager();
        $this->client->request('GET', '/en/analytics/api/export/compliance');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'text/csv; charset=UTF-8');
    }

    #[Test]
    public function testExportHasCorrectFilenameHeader(): void
    {
        $this->loginAsManager();
        $this->client->request('GET', '/en/analytics/api/export/risks');

        $contentDisposition = $this->client->getResponse()->headers->get('content-disposition');
        $this->assertStringContainsString('attachment', $contentDisposition);
        $this->assertStringContainsString('analytics_risks_', $contentDisposition);
        $this->assertStringContainsString('.csv', $contentDisposition);
    }

    #[Test]
    public function testSyncExportIsDeniedForAManagerWithoutOrganisation(): void
    {
        $this->testUser->setRoles(['ROLE_MANAGER'])->setTenant(null);
        $this->entityManager->flush();
        $this->client->loginUser($this->testUser);

        $this->client->request('GET', '/en/analytics/api/export/risks');

        $this->assertResponseStatusCodeSame(403);
    }
}
