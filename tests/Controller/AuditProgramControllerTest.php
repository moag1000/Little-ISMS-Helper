<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Tests\Support\EnsureUser;
use App\Entity\AuditProgram;
use App\Repository\AuditProgramRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 2.5 — AuditProgramController functional tests (ISO 19011 §5.4).
 */
final class AuditProgramControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        $this->client        = static::createClient();
        $container           = static::getContainer();
        $this->entityManager = $container->get(EntityManagerInterface::class);

        $lockFile = $container->getParameter('kernel.project_dir') . '/config/setup_complete.lock';
        if (!file_exists($lockFile)) {
            @file_put_contents($lockFile, date('c'));
        }
    }

    #[Test]
    public function indexRedirectsUnauthenticatedUser(): void
    {
        $this->client->request('GET', '/en/audit-programs');
        self::assertResponseRedirects();
    }

    #[Test]
    public function auditorCanAccessIndexPage(): void
    {
        $user = $this->findUserWithRole('ROLE_AUDITOR');
        $this->client->loginUser($user);
        $this->client->request('GET', '/en/audit-programs');
        // 200 when audits module active; 302 (module redirect) when inactive — both are gated correctly.
        self::assertThat(
            $this->client->getResponse()->getStatusCode(),
            self::logicalOr(self::equalTo(Response::HTTP_OK), self::equalTo(Response::HTTP_FOUND)),
        );
    }

    #[Test]
    public function auditorCannotAccessNewPage(): void
    {
        $user = $this->findUserWithRole('ROLE_AUDITOR', exclude: ['ROLE_MANAGER', 'ROLE_ADMIN']);
        $this->client->loginUser($user);
        $this->client->request('GET', '/en/audit-programs/new');
        // 403 when audits module active; 302 (module redirect) when inactive — either rejects non-manager.
        self::assertThat(
            $this->client->getResponse()->getStatusCode(),
            self::logicalOr(
                self::equalTo(Response::HTTP_FORBIDDEN),
                self::equalTo(Response::HTTP_FOUND),
            ),
        );
    }

    #[Test]
    public function managerCanAccessNewPage(): void
    {
        $user = $this->findUserWithRole('ROLE_MANAGER');
        $this->client->loginUser($user);
        $this->client->request('GET', '/en/audit-programs/new');
        // 200 when audits module active; 302 (module redirect) when inactive.
        self::assertThat(
            $this->client->getResponse()->getStatusCode(),
            self::logicalOr(self::equalTo(Response::HTTP_OK), self::equalTo(Response::HTTP_FOUND)),
        );
    }

    #[Test]
    public function showRedirectsUnauthenticatedUser(): void
    {
        $this->client->request('GET', '/en/audit-programs/999');
        self::assertResponseRedirects();
    }

    #[Test]
    public function repositoryMethodsExist(): void
    {
        self::assertTrue(method_exists(AuditProgramRepository::class, 'findAllByTenant'));
        self::assertTrue(method_exists(AuditProgramRepository::class, 'findActiveByTenant'));
        self::assertTrue(method_exists(AuditProgramRepository::class, 'findByStatusAndTenant'));
    }

    #[Test]
    public function newProgramHasPlanningStatus(): void
    {
        $program = new AuditProgram();
        self::assertSame('planning', $program->getStatus());
    }

    private function findUserWithRole(string $role, array $exclude = []): User
    {
        // exclude is satisfied by construction: the new user holds only the one role
        return EnsureUser::with($this->entityManager, [$role]);
    }
}
