<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests for ComplianceWizardController
 *
 * Phase 7E: Compliance Wizards & Module-Aware KPIs
 */
class ComplianceWizardControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?User $managerUser = null;
    private ?User $adminUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();

        // Ensure setup-complete lock exists — without it SetupRequiredSubscriber
        // redirects every authenticated request to /de/setup. The lock may be
        // missing when a prior test (DeploymentWizardControllerTest) removes it
        // and its tearDown never runs (test crash / early abort).
        $lockFile = $container->getParameter('kernel.project_dir') . '/config/setup_complete.lock';
        if (!file_exists($lockFile)) {
            @file_put_contents($lockFile, date('c'));
        }

        try {
            $this->entityManager = $container->get(EntityManagerInterface::class);
            $this->entityManager->getConnection()->executeQuery('SELECT 1');
            $this->createTestData();
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'Access denied') ||
                str_contains($e->getMessage(), 'Connection refused') ||
                str_contains($e->getMessage(), 'SQLSTATE')) {
                $this->markTestSkipped('Database not available: ' . $e->getMessage());
            }
            throw $e;
        }
    }

    protected function tearDown(): void
    {
        if (!isset($this->entityManager)) {
            parent::tearDown();
            return;
        }

        if ($this->testUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->testUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
            }
        }

        if ($this->managerUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->managerUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
            }
        }

        if ($this->adminUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->adminUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
            }
        }

        if ($this->testTenant) {
            try {
                $tenant = $this->entityManager->find(Tenant::class, $this->testTenant->getId());
                if ($tenant) {
                    $this->entityManager->remove($tenant);
                }
            } catch (\Exception $e) {
            }
        }

        try {
            $this->entityManager->flush();
        } catch (\Exception $e) {
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uniqueId = uniqid('test_wizard_', true);

        $this->testTenant = new Tenant();
        $this->testTenant->setName('Test Tenant Wizard ' . $uniqueId);
        $this->testTenant->setCode('test_wizard_' . substr($uniqueId, 0, 18));
        $this->entityManager->persist($this->testTenant);

        $this->testUser = new User();
        $this->testUser->setEmail('testuser_wizard_' . $uniqueId . '@example.com');
        $this->testUser->setFirstName('Test');
        $this->testUser->setLastName('User');
        $this->testUser->setRoles(['ROLE_USER']);
        $this->testUser->setPassword('hashed_password');
        $this->testUser->setTenant($this->testTenant);
        $this->testUser->setIsActive(true);
        $this->entityManager->persist($this->testUser);

        $this->managerUser = new User();
        $this->managerUser->setEmail('manager_wizard_' . $uniqueId . '@example.com');
        $this->managerUser->setFirstName('Manager');
        $this->managerUser->setLastName('User');
        $this->managerUser->setRoles(['ROLE_MANAGER']);
        $this->managerUser->setPassword('hashed_password');
        $this->managerUser->setTenant($this->testTenant);
        $this->managerUser->setIsActive(true);
        $this->entityManager->persist($this->managerUser);

        $this->adminUser = new User();
        $this->adminUser->setEmail('admin_wizard_' . $uniqueId . '@example.com');
        $this->adminUser->setFirstName('Admin');
        $this->adminUser->setLastName('User');
        $this->adminUser->setRoles(['ROLE_ADMIN']);
        $this->adminUser->setPassword('hashed_password');
        $this->adminUser->setTenant($this->testTenant);
        $this->adminUser->setIsActive(true);
        $this->entityManager->persist($this->adminUser);

        $this->entityManager->flush();
    }

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/compliance-wizard');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexRequiresManagerRole(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/compliance-wizard');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testIndexDisplaysForManager(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/compliance-wizard');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexDisplaysForAdmin(): void
    {
        $this->client->loginUser($this->adminUser);
        $this->client->request('GET', '/en/compliance-wizard');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testStartWizardWithInvalidWizard(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/compliance-wizard/invalid-wizard/start');
        // Either 404 or redirect with error flash
        $response = $this->client->getResponse();
        $this->assertTrue(
            $response->getStatusCode() === Response::HTTP_NOT_FOUND || $response->isRedirect(),
            'Expected 404 or redirect for invalid wizard'
        );
    }

    #[Test]
    public function testConfirmManualCheckCreatesAndRemovesConfirmation(): void
    {
        $this->client->loginUser($this->managerUser);
        $token = $this->generateCsrfToken('wizard_manual_confirm');

        // Confirm a genuinely-manual clause (EU AI Act Art. 5, no backing entity).
        $this->client->request('POST', '/en/compliance-wizard/eu_ai_act/check/eu_ai_act_prohibited/confirm', [
            '_token' => $token,
            'category' => 'prohibited_practices',
            'confirmed' => '1',
        ]);
        $this->assertResponseRedirects();

        $repo = $this->entityManager->getRepository(\App\Entity\WizardManualConfirmation::class);
        $row = $repo->findOneBy([
            'tenant' => $this->testTenant,
            'wizardKey' => 'eu_ai_act',
            'checkKey' => 'eu_ai_act_prohibited',
        ]);
        $this->assertNotNull($row, 'Confirmation row should be created');
        $this->assertTrue($row->isConfirmed());

        // Un-confirm removes the row again.
        $this->client->request('POST', '/en/compliance-wizard/eu_ai_act/check/eu_ai_act_prohibited/confirm', [
            '_token' => $token,
            'category' => 'prohibited_practices',
            'confirmed' => '0',
        ]);
        $this->assertResponseRedirects();

        $this->entityManager->clear();
        $gone = $repo->findOneBy([
            'tenant' => $this->testTenant,
            'wizardKey' => 'eu_ai_act',
            'checkKey' => 'eu_ai_act_prohibited',
        ]);
        $this->assertNull($gone, 'Confirmation row should be removed after un-confirm');
    }

    #[Test]
    public function testConfirmManualCheckRequiresManagerRole(): void
    {
        $this->client->loginUser($this->testUser);
        $token = $this->generateCsrfToken('wizard_manual_confirm');
        $this->client->request('POST', '/en/compliance-wizard/eu_ai_act/check/eu_ai_act_prohibited/confirm', [
            '_token' => $token,
            'category' => 'prohibited_practices',
            'confirmed' => '1',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testIndexShowsAvailableWizards(): void
    {
        $this->client->loginUser($this->managerUser);
        $crawler = $this->client->request('GET', '/en/compliance-wizard');

        $this->assertResponseIsSuccessful();
        // Page should have wizard content or show no wizards available message
        $content = $this->client->getResponse()->getContent();
        $this->assertNotEmpty($content);
    }

    #[Test]
    public function testIso22301WizardStartPageRendersOrSkipsCleanly(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/iso22301');
    }

    #[Test]
    public function testIso27701WizardStartPageRendersOrSkipsCleanly(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/iso27701');
    }

    #[Test]
    public function testIso27017WizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/iso27017');
    }

    #[Test]
    public function testIso27018WizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/iso27018');
    }

    #[Test]
    public function testIso42001WizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/iso42001');
    }

    #[Test]
    public function testBsiGrundschutzWizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/bsi_grundschutz');
    }

    #[Test]
    public function testBsiC5WizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/bsi_c5');
    }

    #[Test]
    public function testBsiGrundschutzStandardWizardStartPageReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/bsi_grundschutz_standard');
    }

    #[Test]
    public function testBsiGrundschutzKernWizardStartReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/bsi_grundschutz_kern');
    }

    #[Test]
    public function testNistCsfWizardStartReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/nist_csf');
    }

    #[Test]
    public function testKritisWizardStartReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/kritis');
    }

    #[Test]
    public function testPciDssWizardStartReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/pci_dss');
    }

    #[Test]
    public function testSoc2WizardStartReachable(): void
    {
        $this->assertStartPageRendersOrReturnsToIndex('/de/compliance-wizard/soc2');
    }

    /**
     * A wizard start page either renders (200) or sends a logged-in manager back to the
     * wizard index because its module is off. A redirect to the login page or anywhere
     * else is a failure, and so is a 500.
     */
    private function assertStartPageRendersOrReturnsToIndex(string $path): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', $path);
        $response = $this->client->getResponse();

        if ($response->isRedirection()) {
            $this->assertMatchesRegularExpression(
                '#/compliance-wizard/?$#',
                (string) $response->headers->get('Location'),
                sprintf('%s redirected somewhere other than the wizard index.', $path),
            );

            return;
        }

        $this->assertResponseIsSuccessful(sprintf('%s must render or return to the index.', $path));
    }

    /**
     * Bootstrap the client's session via a GET, write the CSRF token into THAT
     * same session, then save+close — so the subsequent POST sees it. Mirrors
     * the established pattern in AssetControllerTest. Call after loginUser().
     */
    private function generateCsrfToken(string $tokenId): string
    {
        $this->client->request('GET', '/en/compliance-wizard');
        $session = $this->client->getRequest()->getSession();

        $tokenGenerator = new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator();
        $tokenValue = $tokenGenerator->generateToken();
        $session->set('_csrf/' . $tokenId, $tokenValue);
        $session->save();

        return $tokenValue;
    }
}
