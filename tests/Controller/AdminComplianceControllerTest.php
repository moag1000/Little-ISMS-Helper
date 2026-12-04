<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AuditLog;
use App\Entity\ComplianceFramework;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use PHPUnit\Framework\Attributes\Test;

class AdminComplianceControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;
    private ?Tenant $testTenant = null;
    private ?User $testUser = null;
    private ?User $adminUser = null;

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

        $this->adminUser = new User();
        $this->adminUser->setEmail('admin_' . $uniqueId . '@example.com');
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
        $this->client->request('GET', '/en/admin/compliance');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testIndexRequiresPermission(): void
    {
        $this->client->loginUser($this->testUser);
        $this->client->request('GET', '/en/admin/compliance');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    #[Test]
    public function testIndexDisplaysForAdmin(): void
    {
        $this->client->loginUser($this->adminUser);
        $this->client->request('GET', '/en/admin/compliance');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testAvailableFrameworksRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/admin/compliance/frameworks/available');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testAvailableFrameworksReturnsJsonForAdmin(): void
    {
        $this->client->loginUser($this->adminUser);
        $this->client->request('GET', '/en/admin/compliance/frameworks/available');
        $this->assertResponseIsSuccessful();
        $this->assertResponseHeaderSame('content-type', 'application/json');
    }

    #[Test]
    public function testStatisticsRequiresAuthentication(): void
    {
        $this->client->request('GET', '/en/admin/compliance/statistics');
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testStatisticsDisplaysForAdmin(): void
    {
        $this->client->loginUser($this->adminUser);
        $this->client->request('GET', '/en/admin/compliance/statistics');
        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testDeleteFrameworkReturnsJsonAndAuditsTheDeletion(): void
    {
        // Regression: the action called the protected
        // Repository::getEntityManager() — an \Error that escaped
        // catch (Exception), so every delete answered with an HTML 500.
        $code = 'DEL_' . strtoupper(substr(md5(uniqid('', true)), 0, 10));
        $framework = (new ComplianceFramework())
            ->setCode($code)
            ->setName('Delete Me ' . $code)
            ->setVersion('1.0')
            ->setApplicableIndustry('all')
            ->setRegulatoryBody('Test')
            ->setMandatory(false)
            ->setActive(true);
        $this->entityManager->persist($framework);
        $this->entityManager->flush();
        $frameworkId = $framework->getId();

        // S7: deleting a global framework cascades over every organisation —
        // instance operators only (an org admin gets 403, see InstanceOperatorOnlyTest).
        $this->adminUser->setRoles(['ROLE_SUPER_ADMIN']);
        $this->entityManager->flush();

        $this->client->loginUser($this->adminUser);
        $this->client->request('GET', '/en/admin/compliance/statistics');
        $session = $this->client->getRequest()->getSession();
        $token = (new \Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/delete_framework', $token);
        \call_user_func([$session, 'save']);

        $this->client->request(
            'POST',
            '/en/admin/compliance/frameworks/delete/' . $code,
            server: ['HTTP_X_CSRF_TOKEN' => $token, 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest'],
        );

        $this->assertResponseIsSuccessful();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($payload['success'] ?? false);

        $this->entityManager->clear();
        $this->assertNull($this->entityManager->find(ComplianceFramework::class, $frameworkId));
        $audit = $this->entityManager->getRepository(AuditLog::class)->findOneBy(
            ['entityType' => 'ComplianceFramework', 'entityId' => $frameworkId],
            ['id' => 'DESC'],
        );
        $this->assertNotNull($audit, 'framework deletion must be audit-logged');
    }
}
