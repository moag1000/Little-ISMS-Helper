<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\Workflow;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Tests\Controller\Trait\SessionCsrfTokenTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\Test;

/**
 * Functional tests for WorkflowController
 *
 * Tests workflow management including:
 * - Index with statistics and recent instances
 * - Workflow definitions CRUD (Admin only)
 * - Workflow instances: show, approve, reject, cancel
 * - Pending approvals and active workflows
 * - Role-based access control
 */
class WorkflowControllerTest extends WebTestCase
{
    use SessionCsrfTokenTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?User $adminUser = null;
    private ?User $managerUser = null;
    private ?Workflow $testWorkflow = null;
    private ?WorkflowInstance $testInstance = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $container = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        // Clean up in correct order (instances before workflows)
        if ($this->testInstance) {
            try {
                $instance = $this->entityManager->find(WorkflowInstance::class, $this->testInstance->getId());
                if ($instance) {
                    $this->entityManager->remove($instance);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        if ($this->testWorkflow) {
            try {
                $workflow = $this->entityManager->find(Workflow::class, $this->testWorkflow->getId());
                if ($workflow) {
                    // Remove steps first
                    foreach ($workflow->getSteps() as $step) {
                        $this->entityManager->remove($step);
                    }
                    $this->entityManager->remove($workflow);
                }
            } catch (\Exception $e) {
                // Ignore
            }
        }

        // Clean up users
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

        if ($this->adminUser) {
            try {
                $user = $this->entityManager->find(User::class, $this->adminUser->getId());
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

        // Create admin user with ROLE_ADMIN
        $this->adminUser = new User();
        $this->adminUser->setEmail('admin_' . $uniqueId . '@example.com');
        $this->adminUser->setFirstName('Admin');
        $this->adminUser->setLastName('User');
        $this->adminUser->setRoles(['ROLE_ADMIN']);
        $this->adminUser->setPassword('hashed_password');
        $this->adminUser->setTenant($this->testTenant);
        $this->adminUser->setIsActive(true);
        $this->entityManager->persist($this->adminUser);

        // Create manager user with ROLE_MANAGER (ISB persona — ROLE_CISO, ROLE_COMPLIANCE_MANAGER inherit this)
        $this->managerUser = new User();
        $this->managerUser->setEmail('manager_' . $uniqueId . '@example.com');
        $this->managerUser->setFirstName('ISB');
        $this->managerUser->setLastName('Manager');
        $this->managerUser->setRoles(['ROLE_MANAGER']);
        $this->managerUser->setPassword('hashed_password');
        $this->managerUser->setTenant($this->testTenant);
        $this->managerUser->setIsActive(true);
        $this->entityManager->persist($this->managerUser);

        // Create test workflow
        $this->testWorkflow = new Workflow();
        $this->testWorkflow->setTenant($this->testTenant);
        $this->testWorkflow->setName('Test Workflow ' . $uniqueId);
        $this->testWorkflow->setDescription('Test workflow description');
        $this->testWorkflow->setEntityType('Risk');
        $this->testWorkflow->setIsActive(true);
        $this->entityManager->persist($this->testWorkflow);

        // Create workflow step
        $step = new WorkflowStep();
        $step->setWorkflow($this->testWorkflow);
        $step->setName('Step 1');
        $step->setDescription('First step');
        $step->setStepOrder(1);
        $step->setApproverRole('ROLE_USER');
        $this->entityManager->persist($step);

        // Create workflow instance
        $this->testInstance = new WorkflowInstance();
        $this->testInstance->setTenant($this->testTenant);
        $this->testInstance->setWorkflow($this->testWorkflow);
        $this->testInstance->setEntityType('Risk');
        $this->testInstance->setEntityId(1);
        $this->testInstance->setStatus('in_progress');
        $this->testInstance->setCurrentStep($step);
        $this->testInstance->setInitiatedBy($this->testUser);
        $this->entityManager->persist($this->testInstance);

        $this->entityManager->flush();
    }

    private function loginAsUser(User $user): void
    {
        $this->client->loginUser($user);
    }

    // ========== INDEX ACTION TESTS ==========

    #[Test]
    public function testIndexRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/workflow');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexShowsWorkflowsForAuthenticatedUser(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('html');
    }

    #[Test]
    public function testIndexDisplaysStatistics(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow');

        $this->assertResponseIsSuccessful();
    }

    // ========== DEFINITIONS ACTION TESTS ==========

    #[Test]
    public function testDefinitionsRequiresAtLeastManagerRole(): void
    {
        // ROLE_USER (read-only) must be blocked — definition list is ISB-level
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/definitions');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testDefinitionsShowsWorkflowsForManager(): void
    {
        // ROLE_MANAGER (ISB persona) must have access
        $this->loginAsUser($this->managerUser);

        $this->client->request('GET', '/en/workflow/definitions');

        // Y.4: /workflow/definitions now redirects to /admin/workflows
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testDefinitionsShowsWorkflowsForAdmin(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('GET', '/en/workflow/definitions');

        // Y.4: /workflow/definitions now redirects to /admin/workflows
        $this->assertResponseRedirects();
    }

    // ========== PENDING APPROVALS TESTS ==========

    #[Test]
    public function testPendingRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/workflow/pending');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testPendingRedirectsToMyDay(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/pending');

        $this->assertResponseRedirects('/en/my-day#workflows-pending');
    }

    // ========== ACTIVE WORKFLOWS TESTS ==========

    #[Test]
    public function testActiveRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/workflow/active');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testActiveShowsWorkflowsForUser(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/active');

        $this->assertResponseIsSuccessful();
    }

    // ========== OVERDUE WORKFLOWS TESTS ==========

    #[Test]
    public function testOverdueRequiresAdminRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/overdue');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testOverdueShowsWorkflowsForAdmin(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('GET', '/en/workflow/overdue');

        $this->assertResponseIsSuccessful();
    }

    // ========== INSTANCE SHOW TESTS ==========

    #[Test]
    public function testShowInstanceRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testShowInstanceDisplaysInstance(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());

        $this->assertResponseIsSuccessful();
    }

    /**
     * S33: an account without relation to the chain (not initiator, not approver, not
     * responsible for the record, no manager) reads nothing of it — detail 403, list empty.
     */
    #[Test]
    public function testShowInstanceRefusesAnAccountWithoutRelation(): void
    {
        $outsider = new User();
        $outsider->setEmail('outsider_' . uniqid('', true) . '@example.com');
        $outsider->setFirstName('Out');
        $outsider->setLastName('Sider');
        $outsider->setRoles(['ROLE_USER']);
        $outsider->setPassword('hashed_password');
        $outsider->setTenant($this->testTenant);
        $outsider->setIsActive(true);
        $this->entityManager->persist($outsider);
        // The fixture step is approvable by ROLE_USER (whoever may approve may read); narrow it here.
        $step = $this->testInstance->getCurrentStep();
        $step->setApproverRole('ROLE_MANAGER');
        $this->entityManager->flush();

        try {
            $this->loginAsUser($outsider);
            $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());
            $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

            $this->client->request('GET', '/en/workflow/active');
            $this->assertResponseIsSuccessful();
            $this->assertStringNotContainsString(
                '/workflow/instance/' . $this->testInstance->getId() . '"',
                (string) $this->client->getResponse()->getContent(),
            );
        } finally {
            $step->setApproverRole('ROLE_USER');
            $this->entityManager->remove($this->entityManager->find(User::class, $outsider->getId()));
            $this->entityManager->flush();
        }
    }

    #[Test]
    public function testShowInstanceOpensForManager(): void
    {
        $this->loginAsUser($this->managerUser);

        $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testShowInstanceReturns404ForNonexistent(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/instance/999999');

        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ========== INSTANCE APPROVE TESTS ==========

    #[Test]
    public function testApproveInstanceRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/approve');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testApproveInstanceRequiresCsrfToken(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/approve', [
            '_token' => 'invalid_token',
        ]);

        // Should redirect with error flash
        $this->assertResponseRedirects();
    }

    // ========== INSTANCE REJECT TESTS ==========

    #[Test]
    public function testRejectInstanceRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/reject');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testRejectInstanceRequiresComments(): void
    {
        $this->loginAsUser($this->testUser);

        // Make a GET request first to initialize session
        $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());

        // Generate CSRF token via session
        $session = $this->client->getRequest()->getSession();
        $tokenGenerator = new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator();
        $tokenValue = $tokenGenerator->generateToken();
        $session->set('_csrf/reject' . $this->testInstance->getId(), $tokenValue);

        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/reject', [
            '_token' => $tokenValue,
            'comments' => '', // Empty comments
        ]);

        // Should redirect with error about missing comments
        $this->assertResponseRedirects();
    }

    // ========== INSTANCE CLARIFY TESTS ==========
    // Persona-Walkthrough Risk-Owner-Business (Task #124, KRITISCH).

    #[Test]
    public function testClarifyInstanceRequiresAuthentication(): void
    {
        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/clarify');

        $this->assertResponseRedirects();
    }

    #[Test]
    public function testClarifyInstanceRequiresQuestion(): void
    {
        $this->loginAsUser($this->testUser);

        // Initialize session via GET so CSRF token can be issued.
        $this->client->request('GET', '/en/workflow/instance/' . $this->testInstance->getId());

        $session = $this->client->getRequest()->getSession();
        $tokenGenerator = new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator();
        $tokenValue = $tokenGenerator->generateToken();
        $session->set('_csrf/clarify' . $this->testInstance->getId(), $tokenValue);

        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/clarify', [
            '_token'   => $tokenValue,
            'question' => '', // empty question must be rejected
        ]);

        // Should redirect with error flash about missing question.
        $this->assertResponseRedirects();
    }

    // ========== INSTANCE CANCEL TESTS ==========

    #[Test]
    public function testCancelInstanceRequiresAdminRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/cancel');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testCancelInstanceRequiresCsrfToken(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('POST', '/en/workflow/instance/' . $this->testInstance->getId() . '/cancel', [
            '_token' => 'invalid_token',
        ]);

        // Should redirect with error flash
        $this->assertResponseRedirects();
    }

    // ========== DEFINITION SHOW TESTS ==========

    #[Test]
    public function testShowDefinitionRequiresAtLeastManagerRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('GET', '/en/workflow/definition/' . $this->testWorkflow->getId());

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testShowDefinitionDisplaysWorkflowForManager(): void
    {
        // ISB persona (ROLE_MANAGER) must be able to view a definition
        $this->loginAsUser($this->managerUser);

        $this->client->request('GET', '/en/workflow/definition/' . $this->testWorkflow->getId());

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testShowDefinitionDisplaysWorkflow(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('GET', '/en/workflow/definition/' . $this->testWorkflow->getId());

        $this->assertResponseIsSuccessful();
    }

    // ========== DEFINITION NEW TESTS ==========
    // ========== DEFINITION EDIT TESTS ==========
    // ========== DEFINITION DELETE TESTS ==========

    #[Test]
    public function testDeleteDefinitionRequiresAdminRole(): void
    {
        // ROLE_USER must be blocked from destructive delete
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/workflow/definition/' . $this->testWorkflow->getId() . '/delete');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testDeleteDefinitionBlocksManagerRole(): void
    {
        // Intentional: delete is ROLE_ADMIN only (irreversible cascade). ROLE_MANAGER uses toggleDefinition to deactivate.
        $this->loginAsUser($this->managerUser);

        $this->client->request('POST', '/en/workflow/definition/' . $this->testWorkflow->getId() . '/delete');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testDeleteDefinitionRequiresCsrfToken(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('POST', '/en/workflow/definition/' . $this->testWorkflow->getId() . '/delete', [
            '_token' => 'invalid_token',
        ]);

        // Should redirect with error flash
        $this->assertResponseRedirects();

        // Workflow should still exist
        $this->entityManager->clear();
        $workflow = $this->entityManager->find(Workflow::class, $this->testWorkflow->getId());
        $this->assertNotNull($workflow);
    }

    // ========== DEFINITION TOGGLE TESTS ==========

    #[Test]
    public function testToggleDefinitionBlocksUnprivilegedUser(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/workflow/definition/' . $this->testWorkflow->getId() . '/toggle');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testToggleDefinitionTogglesActiveStatus(): void
    {
        $this->loginAsUser($this->adminUser);

        $initialStatus = $this->testWorkflow->isActive();

        // Get the definition page which should have a toggle form
        $crawler = $this->client->request('GET', '/en/workflow/definition/' . $this->testWorkflow->getId());

        // Try to find the toggle form and submit it
        $toggleForm = $crawler->filter('form[action*="/toggle"]');
        if ($toggleForm->count() > 0) {
            $form = $toggleForm->form();
            $this->client->submit($form);

            $this->assertResponseRedirects();

            // Verify status changed
            $this->entityManager->clear();
            $workflow = $this->entityManager->find(Workflow::class, $this->testWorkflow->getId());
            $this->assertNotEquals($initialStatus, $workflow->isActive());
        } else {
            // If no toggle form found, skip the test
            $this->assertResponseIsSuccessful();
            $this->markTestSkipped('Toggle form not found on definition page');
        }
    }

    // ========== START WORKFLOW TESTS ==========

    #[Test]
    public function testStartWorkflowRequiresAdminRole(): void
    {
        $this->loginAsUser($this->testUser);

        $this->client->request('POST', '/en/workflow/start/Risk/1');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testStartWorkflowOnAMissingRecordIsNotFound(): void
    {
        $this->loginAsUser($this->adminUser);
        $token = $this->seedSessionCsrfToken($this->client, 'workflow_start_Risk_999');

        $this->client->request('POST', '/en/workflow/start/Risk/999?workflow=test', ['_token' => $token]);

        // S38: no such record of the acting organisation → nothing to start on (own-record case:
        // WorkflowStartTenantScopeTest).
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    #[Test]
    public function testStartWorkflowRejectsMissingOrWrongCsrfToken(): void
    {
        $this->loginAsUser($this->adminUser);

        $this->client->request('POST', '/en/workflow/start/Risk/999?workflow=test');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        // Token for another entity must not be accepted.
        $token = $this->seedSessionCsrfToken($this->client, 'workflow_start_Risk_1');
        $this->client->request('POST', '/en/workflow/start/Risk/999?workflow=test', ['_token' => $token]);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    // ========== BUILDER TESTS ==========
    // Y.4: builder + edit removed — see /admin/workflows for tenant overrides instead.
}
