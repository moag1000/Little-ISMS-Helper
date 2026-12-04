<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Consent;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;

/**
 * Functional tests for ConsentController
 *
 * Tests consent management including:
 * - Index with listing
 * - CRUD operations
 * - Verify and revoke actions
 */
#[AllowMockObjectsWithoutExpectations]
class ConsentControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?ProcessingActivity $testProcessingActivity = null;
    private ?Consent $testConsent = null;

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
        if ($this->testConsent) {
            try {
                $consent = $this->entityManager->find(Consent::class, $this->testConsent->getId());
                if ($consent) {
                    $this->entityManager->remove($consent);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        if ($this->testProcessingActivity) {
            try {
                $pa = $this->entityManager->find(ProcessingActivity::class, $this->testProcessingActivity->getId());
                if ($pa) {
                    $this->entityManager->remove($pa);
                }
            } catch (\Exception $e) {
                // Ignore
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

        $this->testProcessingActivity = new ProcessingActivity();
        $this->testProcessingActivity->setTenant($this->testTenant);
        $this->testProcessingActivity->setName('Test Processing Activity ' . $uniqueId);
        $this->testProcessingActivity->setPurposes(['testing']);
        $this->testProcessingActivity->setDataSubjectCategories(['customers']);
        $this->testProcessingActivity->setPersonalDataCategories(['identification']);
        $this->testProcessingActivity->setLegalBasis('consent');
        $this->entityManager->persist($this->testProcessingActivity);

        $this->testConsent = new Consent();
        $this->testConsent->setTenant($this->testTenant);
        $this->testConsent->setProcessingActivity($this->testProcessingActivity);
        $this->testConsent->setDataSubjectIdentifier('test-subject-123');
        $this->testConsent->setIdentifierType('email');
        $this->testConsent->setPurposes(['marketing', 'analytics']);
        $this->testConsent->setConsentMethod('email');
        $this->testConsent->setConsentText('I agree to the terms');
        $this->testConsent->setGrantedAt(new \DateTimeImmutable());
        $this->testConsent->setDocumentedAt(new \DateTimeImmutable());
        $this->testConsent->setStatus('pending');
        $this->entityManager->persist($this->testConsent);

        $this->entityManager->flush();
    }

    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);
    }

    // ========== INDEX TESTS ==========

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/consent/');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexDisplaysForUser(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/');
        $this->assertResponseIsSuccessful();
    }

    // ========== NEW TESTS ==========

    #[Test]
    public function testNewRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/consent/new');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testNewDisplaysFormForManager(): void
    {
        $this->asManager();
        $crawler = $this->client->request('GET', '/en/consent/new');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    // ========== SHOW TESTS ==========

    #[Test]
    public function testShowRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId());
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testShowDisplaysConsentForManager(): void
    {
        $this->asManager();
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId());
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testAPlainUserWithoutRelationDoesNotOpenAConsent(): void
    {
        // S37a: a consent describes a person — read by managers and the responsible only.
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId());
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->client->request('GET', '/en/consent/new');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testShowReturns404ForNonexistent(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/999999');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== EDIT TESTS ==========

    #[Test]
    public function testEditRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId() . '/edit');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testEditDisplaysFormOrRedirectsForManager(): void
    {
        $this->asManager();
        $crawler = $this->client->request('GET', '/en/consent/' . $this->testConsent->getId() . '/edit');
        // Edit may display form or redirect (e.g., for locked consents)
        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertTrue(
            $statusCode === 200 || $statusCode === 302,
            'Expected success or redirect'
        );
    }

    // ========== VERIFY TESTS ==========

    #[Test]
    public function testVerifyRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/consent/' . $this->testConsent->getId() . '/verify');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testVerifyRequiresPost(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId() . '/verify');
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    // ========== REVOKE TESTS ==========

    #[Test]
    public function testRevokeRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/consent/' . $this->testConsent->getId() . '/revoke');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testRevokeRequiresPost(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId() . '/revoke');
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    // ========== DELETE TESTS ==========

    #[Test]
    public function testDeleteRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/consent/' . $this->testConsent->getId() . '/delete');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDeleteRequiresPost(): void
    {
        $this->loginAsUser($this->testUser);
        $this->client->request('GET', '/en/consent/' . $this->testConsent->getId() . '/delete');
        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    private function asManager(): void
    {
        $this->testUser->setRoles(['ROLE_MANAGER']);
        $this->entityManager->flush();
        $this->loginAsUser($this->testUser);
    }
}
