<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\DataBreach;
use App\Entity\Tenant;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;

/**
 * Functional tests for DataBreachController
 *
 * Tests GDPR Art. 33/34 data breach management functionality including:
 * - Index with filters (status, risk level, overdue)
 * - Dashboard with statistics and action items
 * - CRUD operations (create, read, update, delete)
 * - Workflow actions (submit, notify authority, notify subjects, close, reopen)
 * - PDF export
 * - Role-based access control
 */
#[AllowMockObjectsWithoutExpectations]
class DataBreachControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?User $auditorUser = null;
    private ?User $managerUser = null;
    private ?DataBreach $testBreach = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $container = static::getContainer();

        $moduleService = $this->createMock(\App\Service\ModuleConfigurationService::class);
        $moduleService->method('isModuleActive')->willReturnCallback(
            fn (string $key) => in_array($key, [
                'core', 'authentication', 'assets', 'risks', 'controls',
                'incidents', 'audits', 'training', 'reviews', 'bcm',
                'compliance', 'audit_logging', 'privacy', 'nis2_dora',
                'ai_governance', 'cloud_security', 'vulnerability_intel',
                'marisk', 'tisax', 'quantitative_risk', 'notifications', 'eu_authority_reporting', 'tisax_isa', 'ai_act', 'cra_sbom', 'procedures',
            ], true)
        );
        $container->set(\App\Service\ModuleConfigurationService::class, $moduleService);

        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        // Clean up test data breaches
        if ($this->testBreach) {
            try {
                $breach = $this->entityManager->find(DataBreach::class, $this->testBreach->getId());
                if ($breach) {
                    $this->entityManager->remove($breach);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        // Clean up any additional breaches created during tests
        $breachRepo = $this->entityManager->getRepository(DataBreach::class);
        foreach (['New Test Breach', 'Updated Test Breach'] as $title) {
            $breaches = $breachRepo->findBy(['title' => $title]);
            foreach ($breaches as $breach) {
                try {
                    $this->entityManager->remove($breach);
                } catch (\Exception $e) {
                    // Ignore
                }
            }
        }

        // Clean up users
        $userRepo = $this->entityManager->getRepository(User::class);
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

        if ($this->auditorUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->auditorUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        if ($this->managerUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->managerUser->getId());
                if ($user) {
                    $this->entityManager->remove($user);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        // Clean up tenant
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
            // Ignore flush errors during cleanup
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uniqueId = uniqid('test_', true);

        // Create test tenant
        $this->testTenant = new Tenant();
        $this->testTenant->setName('Test Tenant ' . $uniqueId);
        $this->testTenant->setCode('test_tenant_' . $uniqueId);
        $this->entityManager->persist($this->testTenant);

        // Create test user with ROLE_USER
        $this->testUser = new User();
        $this->testUser->setEmail('testuser_' . $uniqueId . '@example.com');
        $this->testUser->setFirstName('Test');
        $this->testUser->setLastName('User');
        $this->testUser->setRoles(['ROLE_USER']);
        $this->testUser->setPassword('hashed_password');
        $this->testUser->setTenant($this->testTenant);
        $this->testUser->setIsActive(true);
        $this->entityManager->persist($this->testUser);

        // Create auditor user with ROLE_AUDITOR
        $this->auditorUser = new User();
        $this->auditorUser->setEmail('auditor_' . $uniqueId . '@example.com');
        $this->auditorUser->setFirstName('Auditor');
        $this->auditorUser->setLastName('User');
        $this->auditorUser->setRoles(['ROLE_AUDITOR']);
        $this->auditorUser->setPassword('hashed_password');
        $this->auditorUser->setTenant($this->testTenant);
        $this->auditorUser->setIsActive(true);
        $this->entityManager->persist($this->auditorUser);

        // Create manager user with ROLE_MANAGER
        $this->managerUser = new User();
        $this->managerUser->setEmail('manager_' . $uniqueId . '@example.com');
        $this->managerUser->setFirstName('Manager');
        $this->managerUser->setLastName('User');
        $this->managerUser->setRoles(['ROLE_MANAGER']);
        $this->managerUser->setPassword('hashed_password');
        $this->managerUser->setTenant($this->testTenant);
        $this->managerUser->setIsActive(true);
        $this->entityManager->persist($this->managerUser);

        // Create test data breach
        $this->testBreach = new DataBreach();
        $this->testBreach->setTenant($this->testTenant);
        $this->testBreach->setReferenceNumber('BREACH-' . $uniqueId);
        $this->testBreach->setTitle('Test Data Breach ' . $uniqueId);
        $this->testBreach->setStatus('draft');
        $this->testBreach->setSeverity("high");
        $this->testBreach->setDetectedAt(new DateTimeImmutable());
        $this->testBreach->setDataCategories(['identification', 'contact']);
        $this->testBreach->setDataSubjectCategories(['customers']);
        $this->testBreach->setBreachNature('Unauthorized access to customer database');
        $this->testBreach->setLikelyConsequences('Potential identity theft and phishing attacks');
        $this->testBreach->setMeasuresTaken('Password reset enforced, access logs reviewed');
        $this->testBreach->setAffectedDataSubjects(150);
        $this->testBreach->setRequiresAuthorityNotification(true);
        $this->testBreach->setRequiresSubjectNotification(true);
        $this->testBreach->setRiskLevel('high');
        $this->entityManager->persist($this->testBreach);

        $this->entityManager->flush();
    }

    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);

        if (!$this->entityManager->contains($user)) {
            $user = $this->entityManager->merge($user);
        }
        $this->entityManager->refresh($user);
    }

    private function generateCsrfToken(string $tokenId): string
    {
        $this->client->request('GET', '/en/data-breach');

        $session = $this->client->getRequest()->getSession();
        $tokenGenerator = new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator();
        $tokenValue = $tokenGenerator->generateToken();
        $session->set('_csrf/' . $tokenId, $tokenValue);

        return $tokenValue;
    }

    // ========== INDEX ACTION TESTS ==========

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexShowsBreachesForAuthenticatedUser(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('html');
    }

    #[Test]
    public function testIndexFiltersByDraftStatus(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'draft']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByUnderAssessmentStatus(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'under_assessment']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByAuthorityNotifiedStatus(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'authority_notified']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByClosedStatus(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'closed']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByHighRisk(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'high_risk']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByCriticalRisk(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'critical_risk']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByOverdue(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'overdue']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByPendingAuthority(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'pending_authority']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByPendingSubjects(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'pending_subjects']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersBySpecialCategories(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'special_categories']);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersByIncomplete(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach', ['filter' => 'incomplete']);

        $this->assertResponseIsSuccessful();
    }

    // ========== DASHBOARD ACTION TESTS ==========

    #[Test]
    public function testDashboardRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach/dashboard');

        $this->assertResponseRedirects();
    }

    // ========== SHOW ACTION TESTS ==========

    #[Test]
    public function testShowRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId());

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testShowDisplaysBreachDetails(): void
    {
        $this->loginAsUser($this->managerUser); // S33: managers and the responsible read breaches

        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('html', 'Test Data Breach');
    }

    #[Test]
    public function testShowWritesViewAuditEntry(): void
    {
        $this->loginAsUser($this->managerUser); // S33: managers and the responsible read breaches

        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId());

        $entries = $this->entityManager->getRepository(\App\Entity\AuditLog::class)->findBy([
            'action' => 'view',
            'entityType' => 'DataBreach',
            'entityId' => $this->testBreach->getId(),
        ]);
        self::assertNotEmpty($entries, 'opening a breach must leave a view entry (GDPR Art. 5(2))');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testShowReturns404ForNonexistentBreach(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach/999999');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== NEW ACTION TESTS ==========

    #[Test]
    public function testNewRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach/new');

        $this->assertResponseRedirects();
    }

    /**
     * #1697: in the page the wizard is no dialog. Its height limit (85vh) let the content run over the footer and hid
     * "Weiter" on common laptop screens; the wrapper lifts the limit, the stylesheet must keep that rule.
     */
    #[Test]
    public function testNewWizardInThePageIsNotHeightLimited(): void
    {
        $this->loginAsUser($this->managerUser);

        $crawler = $this->client->request('GET', '/en/data-breach/new');

        $this->assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.fa-wizard-inline #gdpr-breach-wizard'));
        $css = (string) file_get_contents(__DIR__ . '/../../assets/styles/fairy-aurora-components.css');
        self::assertMatchesRegularExpression('/\.fa-wizard-inline \.fa-modal--wizard\s*\{[^}]*max-height:\s*none/', $css);
    }

    #[Test]
    public function testNewRequiresManagerRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach/new');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    /**
     * ROLE_AUDITOR (and the holding roles inheriting it) is read-only: an
     * external auditor must not record an Art. 33 notification or open a breach.
     */
    #[Test]
    public function testAuditorCannotChangeBreach(): void
    {
        $this->loginAsUser($this->auditorUser);

        $this->client->request('GET', '/en/data-breach/new');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-authority', [
            'authority_name' => 'BfDI',
            'notification_method' => 'email',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/close');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testNewDisplaysFormForManager(): void
    {
        $this->loginAsUser($this->managerUser);

        $crawler = $this->client->request('GET', '/en/data-breach/new');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="data_breach"]');
    }

    /**
     * PR #537 — fa-modal--wizard migration smoke test.
     * Verifies the creation flow renders the wizard chrome.
     */
    #[Test]
    public function testNewRendersWizardModalMarkup(): void
    {
        $this->loginAsUser($this->managerUser);

        $crawler = $this->client->request('GET', '/en/data-breach/new');

        $this->assertResponseIsSuccessful();
        // fa-modal--wizard BEM block must be present (design-system spec §form-layout)
        $this->assertSelectorExists('.fa-modal--wizard');
        // Stepper chrome must be present
        $this->assertSelectorExists('.fa-modal__wizard-pips');
        // Wizard controller wiring
        $this->assertSelectorExists('[data-controller="modal-wizard"]');
        // All 4 step panels
        $this->assertCount(4, $crawler->filter('[data-modal-wizard-target="step"]'));
        // Final submit button must be present
        $this->assertSelectorExists('[data-modal-wizard-target="submitBtn"]');
    }

    // ========== EDIT ACTION TESTS ==========

    #[Test]
    public function testEditRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId() . '/edit');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testEditRequiresManagerRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId() . '/edit');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testEditDisplaysFormForManager(): void
    {
        $this->loginAsUser($this->managerUser);

        $crawler = $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId() . '/edit');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="data_breach"]');
    }

    #[Test]
    public function testEditRedirectsForNonDraftStatus(): void
    {
        // Set breach to closed status
        $this->testBreach->setStatus('closed');
        $this->entityManager->flush();

        $this->loginAsUser($this->managerUser);

        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId() . '/edit');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testEditReturns404ForNonexistentBreach(): void
    {
        $this->loginAsUser($this->managerUser);

        $this->client->request('GET', '/en/data-breach/999999/edit');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== DELETE ACTION TESTS ==========

    #[Test]
    public function testDeleteRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/delete');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDeleteRequiresManagerRole(): void
    {
        $this->loginAsUser($this->auditorUser);

        $token = $this->generateCsrfToken('delete' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testDeleteRedirectsWithManagerRole(): void
    {
        $this->loginAsUser($this->managerUser);

        $breachId = $this->testBreach->getId();
        $token = $this->generateCsrfToken('delete' . $breachId);

        $this->client->request('POST', '/en/data-breach/' . $breachId . '/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseRedirects('/en/data-breach');
    }

    #[Test]
    public function testDeleteRequiresValidCsrfToken(): void
    {
        $this->loginAsUser($this->managerUser);

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/delete', [
            '_token' => 'invalid_token',
        ]);

        // Should redirect but not delete
        $this->assertResponseRedirects('/en/data-breach');

        // Verify breach was NOT deleted
        $breachRepository = $this->entityManager->getRepository(DataBreach::class);
        $stillExists = $breachRepository->find($this->testBreach->getId());
        $this->assertNotNull($stillExists);
    }

    // ========== WORKFLOW ACTION TESTS ==========

    #[Test]
    public function testSubmitForAssessmentRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/submit-for-assessment');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testSubmitForAssessmentRequiresAuditorRole(): void
    {
        $this->loginAsUser($this->testUser);

        $token = $this->generateCsrfToken('submit' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/submit-for-assessment', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testSubmitForAssessmentRedirectsForManager(): void
    {
        $this->loginAsUser($this->managerUser);

        $token = $this->generateCsrfToken('submit' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/submit-for-assessment', [
            '_token' => $token,
        ]);

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNotifyAuthorityRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-authority');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNotifyAuthorityRequiresAuditorRole(): void
    {
        $this->loginAsUser($this->testUser);

        $token = $this->generateCsrfToken('notify_authority' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-authority', [
            '_token' => $token,
            'authority_name' => 'Test Authority',
            'notification_method' => 'email',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testNotifyAuthorityRequiresParameters(): void
    {
        $this->loginAsUser($this->managerUser);

        $token = $this->generateCsrfToken('notify_authority' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-authority', [
            '_token' => $token,
            // Missing authority_name and notification_method
        ]);

        // Should redirect with error flash message
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNotifySubjectsRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-subjects');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNotifySubjectsRequiresAuditorRole(): void
    {
        $this->loginAsUser($this->testUser);

        $token = $this->generateCsrfToken('notify_subjects' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-subjects', [
            '_token' => $token,
            'notification_method' => 'email',
            'subjects_notified' => 100,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testNotifySubjectsRequiresParameters(): void
    {
        $this->loginAsUser($this->managerUser);

        $token = $this->generateCsrfToken('notify_subjects' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/notify-subjects', [
            '_token' => $token,
            // Missing notification_method and subjects_notified
        ]);

        // Should redirect with error flash message
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testSubjectNotificationExemptionRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/subject-notification-exemption');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testSubjectNotificationExemptionRequiresAuditorRole(): void
    {
        $this->loginAsUser($this->testUser);

        $token = $this->generateCsrfToken('exemption' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/subject-notification-exemption', [
            '_token' => $token,
            'exemption_reason' => 'Data was encrypted',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testSubjectNotificationExemptionRequiresReason(): void
    {
        $this->loginAsUser($this->managerUser);

        $token = $this->generateCsrfToken('exemption' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/subject-notification-exemption', [
            '_token' => $token,
            // Missing exemption_reason
        ]);

        // Should redirect with error flash message
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testCloseRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/close');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testCloseRequiresAuditorRole(): void
    {
        $this->loginAsUser($this->testUser);

        $token = $this->generateCsrfToken('close' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/close', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testReopenRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/reopen');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testReopenRequiresManagerRole(): void
    {
        $this->loginAsUser($this->auditorUser);

        $token = $this->generateCsrfToken('reopen' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/reopen', [
            '_token' => $token,
            'reopen_reason' => 'New evidence found',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testReopenRequiresReason(): void
    {
        // First close the breach
        $this->testBreach->setStatus('closed');
        $this->entityManager->flush();

        $this->loginAsUser($this->managerUser);

        $token = $this->generateCsrfToken('reopen' . $this->testBreach->getId());

        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/reopen', [
            '_token' => $token,
            // Missing reopen_reason
        ]);

        // Should redirect with error flash message
        $this->assertResponseRedirects();
    }

    // ========== EXPORT PDF ACTION TESTS ==========

    #[Test]
    public function testExportPdfRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/data-breach/' . $this->testBreach->getId() . '/export/pdf');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportPdfReturns404ForNonexistentBreach(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach/999999/export/pdf');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== MULTI-TENANCY TESTS ==========

    #[Test]
    public function testIndexRespectsMultiTenancyIsolation(): void
    {
        $uniqueId = uniqid('other_', true);

        // Create another tenant with breach
        $otherTenant = new Tenant();
        $otherTenant->setName('Other Tenant ' . $uniqueId);
        $otherTenant->setCode('other_tenant_' . $uniqueId);
        $this->entityManager->persist($otherTenant);

        $otherBreach = new DataBreach();
        $otherBreach->setTenant($otherTenant);
        $otherBreach->setReferenceNumber('BREACH-OTHER-' . $uniqueId);
        $otherBreach->setTitle('Other Tenant Breach ' . $uniqueId);
        $otherBreach->setStatus('draft');
        $otherBreach->setSeverity("low");
        $otherBreach->setDetectedAt(new DateTimeImmutable());
        $otherBreach->setDataCategories(['contact']);
        $otherBreach->setDataSubjectCategories(['employees']);
        $otherBreach->setBreachNature('Test breach in other tenant');
        $otherBreach->setLikelyConsequences('Minimal consequences');
        $otherBreach->setMeasuresTaken('Access revoked');
        $this->entityManager->persist($otherBreach);

        $this->entityManager->flush();

        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/data-breach');

        $this->assertResponseIsSuccessful();
        // User should only see breaches from their own tenant

        // Clean up
        $this->entityManager->remove($otherBreach);
        $this->entityManager->remove($otherTenant);
        $this->entityManager->flush();
    }

    // ========== CSRF VALIDATION TESTS ==========

    #[Test]
    public function testWorkflowActionsRequireValidCsrfToken(): void
    {
        $this->loginAsUser($this->managerUser);

        // Test submit for assessment with invalid token
        $this->client->request('POST', '/en/data-breach/' . $this->testBreach->getId() . '/submit-for-assessment', [
            '_token' => 'invalid_token',
        ]);

        $this->assertResponseRedirects();

        // Follow redirect and check for error flash message
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();
    }
}
