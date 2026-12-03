<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Enum\RiskStatus;
use App\Tests\Controller\Trait\SessionCsrfTokenTrait;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * S38: POST /workflow/start/{entityType}/{entityId} starts an approval chain only on a
 * record of the acting organisation. Before the fix an admin of organisation A got a
 * WorkflowInstance (tenant A) for a risk id of organisation B: the record lookup was
 * hidden by the tenant filter and the owning tenant fell back to the caller's.
 */
final class WorkflowStartTenantScopeTest extends WebTestCase
{
    use SessionCsrfTokenTrait;

    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenantA;
    private Tenant $tenantB;
    private User $adminA;
    private Risk $riskA;
    private Risk $riskB;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $uid = uniqid('s38_', true);
        $this->tenantA = (new Tenant())->setName('S38 A ' . $uid)->setCode('s38_a_' . $uid);
        $this->tenantB = (new Tenant())->setName('S38 B ' . $uid)->setCode('s38_b_' . $uid);
        $this->em->persist($this->tenantA);
        $this->em->persist($this->tenantB);

        $this->adminA = new User();
        $this->adminA->setEmail('s38_admin_' . $uid . '@example.com');
        $this->adminA->setFirstName('Admin');
        $this->adminA->setLastName('A');
        $this->adminA->setRoles(['ROLE_ADMIN']);
        $this->adminA->setPassword('hashed_password');
        $this->adminA->setTenant($this->tenantA);
        $this->adminA->setIsActive(true);
        $this->em->persist($this->adminA);

        $this->riskA = $this->risk('S38 risk A ' . $uid, $this->tenantA);
        $this->riskB = $this->risk('S38 risk B ' . $uid, $this->tenantB);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        try {
            $this->em->clear();
            $conn = $this->em->getConnection();
            foreach ([$this->riskA->getId(), $this->riskB->getId()] as $id) {
                $conn->executeStatement("DELETE FROM workflow_instances WHERE entity_id = ? AND entity_type IN ('Risk', 'App\\\\Entity\\\\Risk')", [$id]);
            }
            $conn->executeStatement('DELETE FROM risk WHERE id IN (?, ?)', [$this->riskA->getId(), $this->riskB->getId()]);
            $conn->executeStatement('DELETE FROM users WHERE id = ?', [$this->adminA->getId()]);
            $conn->executeStatement('DELETE FROM tenant WHERE id IN (?, ?)', [$this->tenantA->getId(), $this->tenantB->getId()]);
        } catch (\Throwable) {
            // best effort, never mask the assertion
        }
        parent::tearDown();
    }

    #[Test]
    public function aRecordOfAnotherOrganisationIsNotFound(): void
    {
        $id = (int) $this->riskB->getId();
        $this->start('Risk', $id);

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame(0, $this->instancesFor($id), 'no approval chain may exist for a foreign record');
    }

    #[Test]
    public function aClassNameInsteadOfTheTypeIsRefused(): void
    {
        $id = (int) $this->riskB->getId();
        $this->start('App\\Entity\\Risk', $id);

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame(0, $this->instancesFor($id));
    }

    #[Test]
    public function anUnknownTypeIsRefused(): void
    {
        $this->start('NoSuchRecord', (int) $this->riskA->getId());

        self::assertSame(404, $this->client->getResponse()->getStatusCode());
        self::assertSame(0, (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM workflow_instances WHERE entity_type = 'NoSuchRecord'",
        ));
    }

    #[Test]
    public function anOwnRecordStartsTheChainInItsOrganisation(): void
    {
        $id = (int) $this->riskA->getId();
        $this->start('Risk', $id);

        self::assertTrue($this->client->getResponse()->isRedirect());
        $tenant = $this->em->getConnection()->fetchOne(
            "SELECT tenant_id FROM workflow_instances WHERE entity_type = 'Risk' AND entity_id = ?",
            [$id],
        );
        self::assertSame((int) $this->tenantA->getId(), (int) $tenant);
    }

    private function start(string $type, int $id): void
    {
        $this->client->loginUser($this->adminA);
        $token = $this->seedSessionCsrfToken($this->client, 'workflow_start_' . $type . '_' . $id);
        $this->client->request('POST', '/en/workflow/start/' . rawurlencode($type) . '/' . $id, ['_token' => $token]);
    }

    private function instancesFor(int $id): int
    {
        return (int) $this->em->getConnection()->fetchOne(
            "SELECT COUNT(*) FROM workflow_instances WHERE entity_id = ? AND entity_type IN ('Risk', 'App\\\\Entity\\\\Risk')",
            [$id],
        );
    }

    private function risk(string $title, Tenant $tenant): Risk
    {
        $risk = new Risk();
        $risk->setTenant($tenant);
        $risk->setTitle($title);
        $risk->setCategory('operational');
        $risk->setDescription('S38 fixture');
        $risk->setProbability(2);
        $risk->setImpact(2);
        $risk->setStatus(RiskStatus::Identified);
        $risk->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($risk);

        return $risk;
    }
}
