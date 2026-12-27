<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Asset;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\RiskRepository;
use App\Service\RiskService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use App\Tests\Controller\Trait\SessionCsrfTokenTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\Test;

class RiskControllerTest extends WebTestCase
{
    use SessionCsrfTokenTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?Risk $testRisk = null;
    private ?Asset $testAsset = null;
    /** @var list<User> */
    private array $usersWithoutOrganisation = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        // Create test data and commit it so HTTP requests can see it
        $this->createTestData();
    }

    protected function tearDown(): void
    {
        foreach ($this->usersWithoutOrganisation as $user) {
            $this->entityManager->remove($this->entityManager->find(User::class, $user->getId()));
        }
        $this->entityManager->flush();

        // Manually delete test data since we're not using transactions
        if ($this->testRisk) {
            try {
                $risk = $this->entityManager->find(Risk::class, $this->testRisk->getId());
                if ($risk) {
                    $this->entityManager->remove($risk);
                }
            } catch (\Exception $e) {
                // Ignore if already deleted
            }
        }

        // Clean up any risks created during tests
        $riskRepo = $this->entityManager->getRepository(Risk::class);
        foreach (['New Risk Title', 'Tenant Test Risk', 'Updated Risk Title', 'Test Risk 2'] as $title) {
            $risks = $riskRepo->findBy(['title' => $title]);
            foreach ($risks as $risk) {
                try {
                    $this->entityManager->remove($risk);
                } catch (\Exception $e) {
                    // Ignore
                }
            }
        }

        // Clean up assets
        $assetRepo = $this->entityManager->getRepository(Asset::class);
        $assets = $assetRepo->findBy(['name' => 'Test Server']);
        foreach ($assets as $asset) {
            try {
                $this->entityManager->remove($asset);
            } catch (\Exception $e) {
                // Ignore
            }
        }

        // Delete test users (including admin/manager users created in individual tests)
        $userRepo = $this->entityManager->getRepository(User::class);
        foreach (['testuser@example.com', 'admin@example.com', 'admin2@example.com', 'admin3@example.com', 'admin4@example.com', 'manager@example.com', 'manager2@example.com'] as $email) {
            $users = $userRepo->findBy(['email' => $email]);
            foreach ($users as $user) {
                try {
                    $this->entityManager->remove($user);
                } catch (\Exception $e) {
                    // Ignore
                }
            }
        }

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

        // Delete test tenant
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

        // Create test asset
        $testAsset = new Asset();
        $testAsset->setName('Test Server ' . $uniqueId);
        $testAsset->setAssetType('hardware');
        $testAsset->setStatus('active');
        $testAsset->setTenant($this->testTenant);
        $testAsset->setConfidentialityValue(3);
        $testAsset->setIntegrityValue(3);
        $testAsset->setAvailabilityValue(3);
        $this->entityManager->persist($testAsset);
        $this->testAsset = $testAsset;

        // Create test risk
        $this->testRisk = new Risk();
        $this->testRisk->setTitle('Test Risk ' . $uniqueId);
        $this->testRisk->setCategory('security');
        $this->testRisk->setDescription('Test risk description');
        $this->testRisk->setThreat('Test threat');
        $this->testRisk->setVulnerability('Test vulnerability');
        $this->testRisk->setAsset($testAsset);
        $this->testRisk->setProbability(3);
        $this->testRisk->setLikelihoodJustification('Test likelihood justification for setup');
        $this->testRisk->setImpact(4);
        $this->testRisk->setImpactJustification('Test impact justification for setup');
        $this->testRisk->setResidualProbability(2);
        $this->testRisk->setResidualImpact(2);
        $this->testRisk->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Mitigate);
        $this->testRisk->setStatus(\App\Enum\RiskStatus::Identified);
        $this->testRisk->setRiskOwner($this->testUser);
        $this->testRisk->setTenant($this->testTenant);
        $this->entityManager->persist($this->testRisk);

        $this->entityManager->flush();
    }

    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);

        // Ensure the user entity is managed and up-to-date
        if (!$this->entityManager->contains($user)) {
            $user = $this->entityManager->merge($user);
        }
        $this->entityManager->refresh($user);
    }

    // ========== INDEX ACTION TESTS ==========

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexShowsRisksForAuthenticatedUser(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('html');
    }

    #[Test]
    public function testIndexFiltersRisksByLevel(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk', [
            'level' => 'high'
        ]);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersRisksByStatus(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk', [
            'status' => 'identified'
        ]);

        $this->assertResponseIsSuccessful();
    }

    /**
     * review_overdue=1 follows RiskStatus::requiresPeriodicReview(): a closed
     * risk is never review-due, an accepted one is.
     */
    #[Test]
    public function testReviewOverdueFilterSkipsClosedRisks(): void
    {
        $this->testRisk->setReviewDate(new \DateTime('-10 days'));
        $this->testRisk->setStatus(\App\Enum\RiskStatus::Closed);
        $this->entityManager->flush();
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk', ['review_overdue' => '1']);
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString((string) $this->testRisk->getTitle(), (string) $this->client->getResponse()->getContent());

        $this->testRisk->setStatus(\App\Enum\RiskStatus::Accepted);
        $this->entityManager->flush();
        $this->client->request('GET', '/en/risk', ['review_overdue' => '1']);
        $this->assertStringContainsString((string) $this->testRisk->getTitle(), (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function testIndexFiltersRisksByTreatment(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk', [
            'treatment' => 'mitigate'
        ]);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexFiltersRisksByOwner(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk', [
            'owner' => 'Test'
        ]);

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testIndexSupportsViewParameter(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk', [
            'view' => 'own'
        ]);

        $this->assertResponseIsSuccessful();
    }

    // ========== SHOW ACTION TESTS ==========

    #[Test]
    public function testShowRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId());

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testShowDisplaysRiskDetails(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('html', 'Test Risk');
    }

    #[Test]
    public function testShowReturns404ForNonexistentRisk(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/999999');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== NEW ACTION TESTS ==========

    #[Test]
    public function testNewRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/new');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNewDisplaysForm(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/new');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="risk"]');
    }

    #[Test]
    public function testNewCreatesRiskWithValidData(): void
    {
        $owner = $this->colleague(); // S28: a plain user names someone else as owner
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/new');
        $form = $crawler->filter('form[name="risk"]')->form([
            'risk[title]' => 'New Risk Title',
            'risk[category]' => 'financial',
            'risk[description]' => 'New risk description',
            'risk[probability]' => 3,
            'risk[impact]' => 3,
            'risk[treatmentStrategy]' => 'mitigate',
            'risk[status]' => 'identified',
            'risk[riskOwner]' => $owner->getId(),
            'risk[asset]' => (string) $this->testAsset->getId(),
        ]);

        $this->client->submit($form);

        $this->assertResponseRedirects();

        // Follow redirect to show page
        $this->client->followRedirect();
        $this->assertResponseIsSuccessful();

        // Verify risk was created
        $riskRepository = $this->entityManager->getRepository(Risk::class);
        $newRisk = $riskRepository->findOneBy(['title' => 'New Risk Title']);
        $this->assertNotNull($newRisk);
        $this->assertEquals('financial', $newRisk->getCategory());
    }

    #[Test]
    public function testNewSetsTenantFromCurrentUser(): void
    {
        $owner = $this->colleague(); // S28: a plain user names someone else as owner
        $this->loginAsUser($this->testUser);

        $uniqueTitle = 'Tenant Test Risk ' . uniqid();

        $crawler = $this->client->request('GET', '/en/risk/new');
        $form = $crawler->filter('form[name="risk"]')->form([
            'risk[title]' => $uniqueTitle,
            'risk[category]' => 'security',
            'risk[description]' => 'Testing tenant assignment',
            'risk[probability]' => 2,
            'risk[impact]' => 2,
            'risk[treatmentStrategy]' => 'mitigate',
            'risk[status]' => 'identified',
            'risk[riskOwner]' => $owner->getId(),
            'risk[asset]' => (string) $this->testAsset->getId(),
        ]);

        $this->client->submit($form);

        $this->assertResponseRedirects();

        // Store the tenant ID before clearing the entity manager
        $expectedTenantId = $this->testTenant->getId();

        // Clear entity manager cache to get fresh data
        $this->entityManager->clear();

        // Verify risk has correct tenant
        $riskRepository = $this->entityManager->getRepository(Risk::class);
        $newRisk = $riskRepository->findOneBy(['title' => $uniqueTitle]);
        $this->assertNotNull($newRisk, 'Risk should have been created');
        $this->assertEquals($expectedTenantId, $newRisk->getTenant()->getId());
    }

    #[Test]
    public function testNewRejectsInvalidData(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/new');
        $form = $crawler->filter('form[name="risk"]')->form([
            'risk[title]' => '', // Empty title - should fail validation
            'risk[category]' => 'security',
            'risk[description]' => 'Test description',
            'risk[probability]' => 3,
            'risk[impact]' => 3,
        ]);

        $this->client->submit($form);

        // Should re-display form with validation errors - modern Symfony returns 422
        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('form[name="risk"]');
    }

    // ========== EDIT ACTION TESTS ==========

    #[Test]
    public function testEditRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/edit');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testEditDisplaysForm(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/edit');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form[name="risk"]');
        // Verify form is populated with existing data
        $this->assertSelectorExists('input[name="risk[title]"]');
    }

    #[Test]
    public function testEditUpdatesRiskWithValidData(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/edit');
        // Status is intentionally NOT submitted: RiskType marks `status` as
        // `disabled => true` (Lifecycle-bypass fix). Status transitions flow
        // through LifecycleService::transition() — not via the edit form.
        $form = $crawler->filter('form[name="risk"]')->form([
            'risk[title]' => 'Updated Risk Title',
        ]);
        // A forged status in the request must not be taken over.
        $values = $form->getPhpValues();
        $values['risk']['status'] = 'closed';

        $this->client->request('POST', $form->getUri(), $values);

        $this->assertResponseRedirects();

        // Verify risk was updated - use repository find instead of refresh
        $riskRepository = $this->entityManager->getRepository(Risk::class);
        $updatedRisk = $riskRepository->find($this->testRisk->getId());
        $this->assertEquals('Updated Risk Title', $updatedRisk->getTitle());
        // The forged `closed` is ignored. The only status change is the lifecycle's own rule
        // (probability and impact filled → `assess`, config/packages/lifecycle.yaml); it used to be
        // lost silently because reading the enum status raised an Error that the listener swallowed.
        $this->assertEquals(\App\Enum\RiskStatus::Assessed, $updatedRisk->getStatus());
    }

    /**
     * S12: approval evidence typed into the edit form is ignored — the fields are
     * read-only, the values come from the acceptance request and the decision action.
     */
    #[Test]
    public function testEditIgnoresPostedApprovalEvidence(): void
    {
        $this->loginAsUser($this->testUser);
        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/edit');
        $form = $crawler->filter('form[name="risk"]')->form(['risk[title]' => 'Updated Risk Title']);
        $values = $form->getPhpValues();
        $values['risk']['decisionApprovedByUser'] = (string) $this->testUser->getId();
        $values['risk']['decisionApprovalDate'] = '2026-01-01';
        $values['risk']['acceptanceExpiryDate'] = '2030-01-01';
        $values['risk']['acceptanceJustification'] = 'typed by hand';

        $this->client->request('POST', $form->getUri(), $values);

        $this->assertResponseRedirects();
        $risk = $this->entityManager->getRepository(Risk::class)->find($this->testRisk->getId());
        $this->entityManager->refresh($risk);
        self::assertSame('Updated Risk Title', $risk->getTitle());
        self::assertNull($risk->getDecisionApprovedByUser());
        self::assertNull($risk->getDecisionApprovalDate());
        self::assertNull($risk->getAcceptanceExpiryDate());
        self::assertNull($risk->getAcceptanceJustification());
    }

    /** S12 / ISO 27001 6.1.3 f: the owner approves the treatment decision; who and when come from the login. */
    #[Test]
    public function testRiskOwnerApprovesTheTreatmentDecision(): void
    {
        $this->testRisk->setDecisionRationale('Mitigieren ist günstiger als der erwartete Schaden.');
        $this->entityManager->flush();
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId());
        $this->assertResponseIsSuccessful();
        $token = $crawler->filter('#approveDecision' . $this->testRisk->getId() . ' input[name="_token"]')->attr('value');
        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/approve-decision', ['_token' => $token, 'comment' => 'ok']);

        $this->assertResponseRedirects();
        $risk = $this->entityManager->getRepository(Risk::class)->find($this->testRisk->getId());
        $this->entityManager->refresh($risk);
        self::assertSame($this->testUser->getId(), $risk->getDecisionApprovedByUser()?->getId());
        self::assertNotNull($risk->getDecisionApprovalDate());
    }

    /** S12 / ISO 27001 8.3: the acceptance request carries the expiry the approver accepts. */
    #[Test]
    public function testAcceptanceRequestStoresTheExpiryAndRefusesAMissingOne(): void
    {
        $manager = new User();
        $manager->setEmail('manager_' . uniqid('', true) . '@example.com');
        $manager->setFirstName('Mara')->setLastName('Manager');
        $manager->setRoles(['ROLE_MANAGER']);
        $manager->setPassword('hashed_password');
        $manager->setTenant($this->testTenant);
        $manager->setIsActive(true);
        $this->entityManager->persist($manager);
        $this->testRisk->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Accept);
        // Acceptance is judged against an approved appetite; without one the request is refused.
        $appetite = (new \App\Entity\RiskAppetite())->setTenant($this->testTenant)->setMaxAcceptableRisk(25)
            ->setDescription('Test')->setIsActive(true)->setApprovedBy($manager)->setApprovedAt(new \DateTimeImmutable());
        $this->entityManager->persist($appetite);
        $this->entityManager->flush();
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');
        $this->assertResponseIsSuccessful();
        $token = $crawler->filter('form input[name="_token"]')->last()->attr('value');
        $url = '/en/risk/' . $this->testRisk->getId() . '/request-acceptance';

        $this->client->request('POST', $url, ['_token' => $token, 'justification' => 'Restrisiko tragbar', 'expiry_date' => '']);
        $risk = $this->entityManager->getRepository(Risk::class)->find($this->testRisk->getId());
        $this->entityManager->refresh($risk);
        self::assertNull($risk->getAcceptanceJustification(), 'no request without an expiry');

        $expiry = (new \DateTimeImmutable('today'))->modify('+6 months')->format('Y-m-d');
        $this->client->request('POST', $url, ['_token' => $token, 'justification' => 'Restrisiko tragbar', 'expiry_date' => $expiry]);
        $this->assertResponseRedirects();
        $this->entityManager->refresh($risk);
        self::assertSame('Restrisiko tragbar', $risk->getAcceptanceJustification());
        self::assertSame($expiry, $risk->getAcceptanceExpiryDate()?->format('Y-m-d'));
        self::assertFalse($risk->isFormallyAccepted(), 'the manager still has to approve');
    }

    #[Test]
    public function testEditReturns404ForNonexistentRisk(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/999999/edit');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== IN-PAGE FORM-MODAL (Turbo Frame) TESTS ==========

    #[Test]
    public function testShowInFrameRendersDetailModalPartial(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request(
            'GET',
            '/en/risk/' . $this->testRisk->getId(),
            [],
            [],
            ['HTTP_TURBO_FRAME' => 'fa-form-modal'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-frame id="fa-form-modal"', $html);
        self::assertStringNotContainsString('<html', $html);
    }

    #[Test]
    public function testEditInFrameRendersFormModalPartial(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request(
            'GET',
            '/en/risk/' . $this->testRisk->getId() . '/edit',
            [],
            [],
            ['HTTP_TURBO_FRAME' => 'fa-form-modal'],
        );

        $this->assertResponseIsSuccessful();
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-frame id="fa-form-modal"', $html);
        // Explicit form action keeps the POST on the edit route (not the list).
        self::assertStringContainsString('action="/en/risk/' . $this->testRisk->getId() . '/edit"', $html);
        self::assertStringNotContainsString('<html', $html);
    }

    #[Test]
    public function testEditWithoutFrameRendersFullPage(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/edit');

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString('<html', (string) $this->client->getResponse()->getContent());
    }

    #[Test]
    public function testEditInFrameInvalidReturns422ModalPartial(): void
    {
        // The POST path is frame-aware: an invalid in-frame submit re-renders the
        // slim form-modal partial with 422 (errors inline), not the full page.
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request(
            'GET',
            '/en/risk/' . $this->testRisk->getId() . '/edit',
            [],
            [],
            ['HTTP_TURBO_FRAME' => 'fa-form-modal'],
        );
        $form = $crawler->filter('form[name="risk"]')->first()->form();
        $values = $form->getPhpValues();
        // Force invalid: clear the required title.
        $values['risk']['title'] = '';

        $this->client->request(
            'POST',
            $form->getUri(),
            $values,
            [],
            ['HTTP_TURBO_FRAME' => 'fa-form-modal'],
        );

        $this->assertResponseStatusCodeSame(422);
        $html = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('<turbo-frame id="fa-form-modal"', $html);
        self::assertStringNotContainsString('<html', $html);
    }

    // ========== DELETE ACTION TESTS ==========

    #[Test]
    public function testDeleteRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/delete');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDeleteRequiresAdminRole(): void
    {
        $token = $this->loginAndGenerateCsrfToken($this->testUser, 'delete' . $this->testRisk->getId());

        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/delete', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testDeleteRedirectsWithAdminRole(): void
    {
        $uniqueId = uniqid('admin_', true);

        // Create admin user
        $adminUser = new User();
        $adminUser->setEmail('admin_' . $uniqueId . '@example.com');
        $adminUser->setFirstName('Admin');
        $adminUser->setLastName('User');
        $adminUser->setRoles(['ROLE_ADMIN']);
        $adminUser->setPassword('hashed_password');
        $adminUser->setTenant($this->testTenant);
        $adminUser->setIsActive(true);
        $this->entityManager->persist($adminUser);
        $this->entityManager->flush();

        $riskId = $this->testRisk->getId();
        $token = $this->loginAndGenerateCsrfToken($adminUser, 'delete' . $riskId);

        $this->client->request('POST', '/en/risk/' . $riskId . '/delete', [
            '_token' => $token,
        ]);

        // Admin user can access the delete route and gets redirected
        $this->assertResponseRedirects('/en/risk');
    }

    #[Test]
    public function testDeleteRequiresValidCsrfToken(): void
    {
        $uniqueId = uniqid('admin_', true);

        // Create admin user
        $adminUser = new User();
        $adminUser->setEmail('admin_' . $uniqueId . '@example.com');
        $adminUser->setFirstName('Admin');
        $adminUser->setLastName('User');
        $adminUser->setRoles(['ROLE_ADMIN']);
        $adminUser->setPassword('hashed_password');
        $adminUser->setTenant($this->testTenant);
        $adminUser->setIsActive(true);
        $this->entityManager->persist($adminUser);
        $this->entityManager->flush();

        $this->loginAsUser($adminUser);

        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/delete', [
            '_token' => 'invalid_token',
        ]);

        // Should redirect but not delete
        $this->assertResponseRedirects('/en/risk');

        // Verify risk was NOT deleted
        $riskRepository = $this->entityManager->getRepository(Risk::class);
        $stillExists = $riskRepository->find($this->testRisk->getId());
        $this->assertNotNull($stillExists);
    }

    // ========== EXPORT ACTION TESTS ==========

    #[Test]
    public function testExportRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/export');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportGeneratesCsvFile(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/export');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=utf-8');
        $this->assertResponseHasHeader('Content-Disposition');
    }

    #[Test]
    public function testExportRespectFilters(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/export', [
            'status' => 'identified'
        ]);

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'text/csv; charset=utf-8');
    }

    // ========== EXPORT EXCEL TESTS ==========

    #[Test]
    public function testExportExcelRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/export/excel');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportExcelGeneratesXlsxFile(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/export/excel');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertResponseHasHeader('Content-Disposition');
    }

    // ========== EXPORT PDF TESTS ==========

    #[Test]
    public function testExportPdfRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/export/pdf');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testExportPdfGeneratesPdfFile(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/export/pdf');

        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('Content-Type', 'application/pdf');
        $this->assertResponseHasHeader('Content-Disposition');
    }

    // ========== EXPORT SCOPE WITHOUT ORGANISATION ==========

    /**
     * @return iterable<string, array{string}>
     */
    public static function syncExportUrls(): iterable
    {
        yield 'csv' => ['/en/risk/export'];
        yield 'excel' => ['/en/risk/export/excel'];
        yield 'pdf' => ['/en/risk/export/pdf'];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('syncExportUrls')]
    public function syncExportIsDeniedForAnAdminWithoutOrganisation(string $url): void
    {
        $this->loginAsUser($this->userWithoutOrganisation(['ROLE_ADMIN']));

        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function syncExportIsInstanceWideForASuperAdminWithoutOrganisation(): void
    {
        $this->loginAsUser($this->userWithoutOrganisation(['ROLE_SUPER_ADMIN']));

        $this->client->request('GET', '/en/risk/export');

        $this->assertResponseIsSuccessful();
        self::assertStringContainsString((string) $this->testRisk->getTitle(), (string) $this->client->getInternalResponse()->getContent());
    }

    #[Test]
    public function indexShowsNoForeignRisksToAnAdminWithoutOrganisation(): void
    {
        $this->loginAsUser($this->userWithoutOrganisation(['ROLE_ADMIN']));

        $this->client->request('GET', '/en/risk');

        $this->assertResponseIsSuccessful();
        self::assertStringNotContainsString((string) $this->testRisk->getTitle(), (string) $this->client->getResponse()->getContent());
    }

    /**
     * @param list<string> $roles
     */
    private function userWithoutOrganisation(array $roles): User
    {
        $user = (new User())->setEmail(uniqid('no_org_', true) . '@example.com')->setFirstName('No')->setLastName('Organisation')
            ->setRoles($roles)->setPassword('hashed_password')->setIsActive(true);
        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->usersWithoutOrganisation[] = $user;

        return $user;
    }

    // ========== MATRIX ACTION TESTS ==========

    #[Test]
    public function testMatrixDisplaysRiskMatrix(): void
    {
        $this->loginAsUser($this->testUser);

        $crawler = $this->client->request('GET', '/en/risk/matrix');

        $this->assertResponseIsSuccessful();
    }

    // ========== BULK DELETE TESTS ==========

    #[Test]
    public function testBulkDeleteRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/risk/bulk-delete');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testBulkDeleteRequiresAdminRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/risk/bulk-delete', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['ids' => [$this->testRisk->getId()], '_token' => $this->seedSessionCsrfToken($this->client, 'bulk_action')]));

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testBulkDeleteRemovesMultipleRisks(): void
    {
        $uniqueId = uniqid('admin_', true);

        // Create admin user
        $adminUser = new User();
        $adminUser->setEmail('admin_' . $uniqueId . '@example.com');
        $adminUser->setFirstName('Admin');
        $adminUser->setLastName('User');
        $adminUser->setRoles(['ROLE_ADMIN']);
        $adminUser->setPassword('hashed_password');
        $adminUser->setTenant($this->testTenant);
        $adminUser->setIsActive(true);
        $this->entityManager->persist($adminUser);

        // Create additional test risks
        $risk2 = new Risk();
        $risk2->setTitle('Test Risk 2');
        $risk2->setCategory('operational');
        $risk2->setDescription('Test description 2');
        $risk2->setProbability(2);
        $risk2->setImpact(2);
        $risk2->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Mitigate);
        $risk2->setStatus(\App\Enum\RiskStatus::Identified);
        $risk2->setRiskOwner($this->testUser);
        $risk2->setTenant($this->testTenant);
        $this->entityManager->persist($risk2);

        $this->entityManager->flush();

        $this->loginAsUser($adminUser);

        $ids = [$this->testRisk->getId(), $risk2->getId()];

        $this->client->request('POST', '/en/risk/bulk-delete', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['ids' => $ids, '_token' => $this->seedSessionCsrfToken($this->client, 'bulk_action')]));

        $this->assertResponseIsSuccessful();

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);
        $this->assertEquals(2, $response['deleted']);
    }

    #[Test]
    public function testBulkDeleteReturnsErrorForEmptyIds(): void
    {
        $uniqueId = uniqid('admin_', true);

        // Create admin user
        $adminUser = new User();
        $adminUser->setEmail('admin_' . $uniqueId . '@example.com');
        $adminUser->setFirstName('Admin');
        $adminUser->setLastName('User');
        $adminUser->setRoles(['ROLE_ADMIN']);
        $adminUser->setPassword('hashed_password');
        $adminUser->setTenant($this->testTenant);
        $adminUser->setIsActive(true);
        $this->entityManager->persist($adminUser);
        $this->entityManager->flush();

        $this->loginAsUser($adminUser);

        $this->client->request('POST', '/en/risk/bulk-delete', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['ids' => [], '_token' => $this->seedSessionCsrfToken($this->client, 'bulk_action')]));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertArrayHasKey('error', $response);
    }

    // ========== RISK ACCEPTANCE WORKFLOW TESTS ==========

    #[Test]
    public function testRequestAcceptanceRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testRequestAcceptanceRequiresManagerRoleOrRiskOwner(): void
    {
        // W1: a plain user who does not own the risk may not request its acceptance …
        $other = (new User())->setEmail(uniqid('other_', true) . '@example.com')->setFirstName('Other')->setLastName('User')
            ->setRoles(['ROLE_USER'])->setPassword('hashed_password')->setTenant($this->testTenant)->setIsActive(true);
        $this->entityManager->persist($other);
        $this->entityManager->flush();
        $this->loginAsUser($other);

        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testRiskOwnerReachesRequestAcceptance(): void
    {
        // … the risk owner (testUser, ROLE_USER) may: they are the one reminded to act.
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');

        self::assertNotSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function testRequestAcceptanceDisplaysFormForAcceptStrategy(): void
    {
        $uniqueId = uniqid('manager_', true);

        // Create manager user
        $managerUser = new User();
        $managerUser->setEmail('manager_' . $uniqueId . '@example.com');
        $managerUser->setFirstName('Manager');
        $managerUser->setLastName('User');
        $managerUser->setRoles(['ROLE_MANAGER']);
        $managerUser->setPassword('hashed_password');
        $managerUser->setTenant($this->testTenant);
        $managerUser->setIsActive(true);
        $this->entityManager->persist($managerUser);

        // Set risk to accept strategy
        $this->testRisk->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Accept);
        $this->entityManager->flush();

        $this->loginAsUser($managerUser);

        $crawler = $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function aNewRiskStartsWithAnUnassessedResidualRiskNotLow(): void
    {
        $risk = new Risk();
        self::assertNull($risk->getResidualProbability());
        self::assertNull($risk->getResidualImpact());
        self::assertFalse($risk->isResidualAssessed(), 'an empty section must not read as a finished one (#1660)');
        $risk->setResidualProbability(2)->setResidualImpact(3);
        self::assertTrue($risk->isResidualAssessed());
        self::assertSame(6, $risk->getResidualRiskLevel());
    }

    #[Test]
    public function theAcceptanceRequestNamesWhatIsMissingBeforeAndKeepsWhatWasTyped(): void
    {
        $manager = (new User())->setEmail('mgr_' . uniqid() . '@example.com')->setFirstName('M')->setLastName('U')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($this->testTenant)->setIsActive(true);
        $this->entityManager->persist($manager);
        $this->testRisk->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Accept)->setResidualProbability(null)->setResidualImpact(null);
        $this->entityManager->flush();
        $this->loginAsUser($manager);

        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('The residual risk is not assessed yet.', $page, 'said before the form is filled in');
        self::assertStringContainsString('Edit the risk assessment', $page, 'with the way to fix it');

        $session = $this->client->getRequest()->getSession();
        $session->set('_csrf/request-acceptance' . $this->testRisk->getId(), 'tok');
        $session->save();
        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance', [
            '_token' => 'tok',
            'justification' => 'Weil das Risiko tragbar ist',
            'expiry_date' => '2000-01-01',
        ]);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Weil das Risiko tragbar ist', (string) $this->client->getResponse()->getContent(), 'a refused request keeps the typed reason');
    }

    #[Test]
    public function testRequestAcceptanceRedirectsForWrongStrategy(): void
    {
        $uniqueId = uniqid('manager_', true);

        // Create manager user
        $managerUser = new User();
        $managerUser->setEmail('manager_' . $uniqueId . '@example.com');
        $managerUser->setFirstName('Manager');
        $managerUser->setLastName('User');
        $managerUser->setRoles(['ROLE_MANAGER']);
        $managerUser->setPassword('hashed_password');
        $managerUser->setTenant($this->testTenant);
        $managerUser->setIsActive(true);
        $this->entityManager->persist($managerUser);

        // Set risk to mitigate strategy (not accept)
        $this->testRisk->setTreatmentStrategy(\App\Enum\TreatmentStrategy::Mitigate);
        $this->entityManager->flush();

        $this->loginAsUser($managerUser);

        $this->client->request('GET', '/en/risk/' . $this->testRisk->getId() . '/request-acceptance');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testApproveAcceptanceRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/approve-acceptance');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testApproveAcceptanceRequiresManagerRole(): void
    {
        $token = $this->loginAndGenerateCsrfToken($this->testUser, 'approve-acceptance' . $this->testRisk->getId());

        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/approve-acceptance', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testRejectAcceptanceRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/reject-acceptance');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testRejectAcceptanceRequiresManagerRole(): void
    {
        $token = $this->loginAndGenerateCsrfToken($this->testUser, 'reject-acceptance' . $this->testRisk->getId());

        $this->client->request('POST', '/en/risk/' . $this->testRisk->getId() . '/reject-acceptance', [
            '_token' => $token,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    // ========== HELPER METHODS ==========

    private function generateCsrfToken(string $tokenId): string
    {
        // Get or create session from container
        $session = static::getContainer()->get('session.factory')->createSession();

        // Store session in request stack
        $requestStack = static::getContainer()->get('request_stack');
        $request = $requestStack->getCurrentRequest() ?? \Symfony\Component\HttpFoundation\Request::create('/');
        $request->setSession($session);
        if (!$requestStack->getCurrentRequest()) {
            $requestStack->push($request);
        }

        // Now generate token with session available
        $csrfTokenManager = static::getContainer()->get('security.csrf.token_manager');
        return $csrfTokenManager->getToken($tokenId)->getValue();
    }

    private function loginAndGenerateCsrfToken(object $user, string $tokenId): string
    {
        // Login first to establish user context
        $this->loginAsUser($user);
        // Make a request to initialize session in browser context
        $this->client->request('GET', '/en/risk');
        // Get session from the last request and generate token directly
        $session = $this->client->getRequest()->getSession();
        // Generate a random token and store it in session
        $tokenGenerator = new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator();
        $tokenValue = $tokenGenerator->generateToken();
        // Store in session like SessionTokenStorage does
        $session->set('_csrf/' . $tokenId, $tokenValue);
        return $tokenValue;
    }

    /** S28 (F-04): a plain user does not make themselves the owner of the risk they create. */
    #[Test]
    public function testAPlainUserCannotCreateARiskWithThemselvesAsOwner(): void
    {
        $this->loginAsUser($this->testUser);
        $crawler = $this->client->request('GET', '/en/risk/new');
        $form = $crawler->filter('form[name="risk"]')->form([
            'risk[title]' => 'Self owned ' . uniqid(),
            'risk[category]' => 'financial',
            'risk[description]' => 'self owned',
            'risk[probability]' => 3,
            'risk[impact]' => 3,
            'risk[treatmentStrategy]' => 'mitigate',
            'risk[status]' => 'identified',
            'risk[riskOwner]' => $this->testUser->getId(),
            'risk[asset]' => (string) $this->testAsset->getId(),
        ]);
        $this->client->submit($form);

        $this->assertResponseStatusCodeSame(422);
    }

    private function colleague(): User
    {
        $colleague = (new User())
            ->setEmail('colleague_' . uniqid('', true) . '@example.com')
            ->setFirstName('Col')->setLastName('League')
            ->setRoles(['ROLE_USER'])
            ->setPassword('hashed_password')
            ->setTenant($this->testTenant)
            ->setIsActive(true);
        $this->entityManager->persist($colleague);
        $this->entityManager->flush();

        return $colleague;
    }
}
