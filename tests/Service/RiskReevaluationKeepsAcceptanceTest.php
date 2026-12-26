<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RiskStatus;
use App\Enum\TreatmentStrategy;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Service\ModuleConfigurationService;
use App\Service\RiskAcceptanceWorkflowService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A re-evaluation ends the standing acceptance only when the new request is possible. A request the rules refuse
 * leaves the risk exactly as it was (real service, real database).
 */
final class RiskReevaluationKeepsAcceptanceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private Risk $risk;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('rev', true));
        $this->tenant = (new Tenant())->setName('REV ' . $uid)->setCode('rev_' . $uid);
        // The appetite module is on and no appetite exists: a new request is refused.
        $this->tenant->setActiveModules(array_values(array_unique([
            ...self::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'risks', 'risk_appetite',
        ])));
        $this->em->persist($this->tenant);
        $this->user = (new User())->setEmail('rev_' . $uid . '@example.com')->setFirstName('R')->setLastName('E')
            ->setRoles(['ROLE_ADMIN'])->setPassword('x')->setTenant($this->tenant)->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($this->user);
        $this->risk = (new Risk())->setTenant($this->tenant)->setTitle('Risiko ' . $uid)->setDescription('d')->setCategory('operational')
            ->setThreat('t')->setVulnerability('v')->setProbability(3)->setImpact(3)->setResidualProbability(2)->setResidualImpact(2)
            ->setStatus(RiskStatus::Accepted)->setTreatmentStrategy(TreatmentStrategy::Accept)->setRiskOwner($this->user)
            ->setFormallyAccepted(true)->setAcceptanceApprovedAt(new \DateTime());
        $this->em->persist($this->risk);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        foreach (['audit_log' => 'tenant_id', 'risk' => 'tenant_id', 'users' => 'tenant_id'] as $table => $col) {
            try {
                $conn->executeStatement("DELETE FROM $table WHERE $col = ?", [$this->tenant->getId()]);
            } catch (\Throwable) {
            }
        }
        try {
            $conn->delete('tenant', ['id' => $this->tenant->getId()]);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    #[Test]
    public function aRefusedNewRequestLeavesTheStandingAcceptanceInPlace(): void
    {
        $service = self::getContainer()->get(RiskAcceptanceWorkflowService::class);

        try {
            $service->requestReevaluation($this->risk, $this->user, 'neue Begründung', new \DateTimeImmutable('+6 months'));
            self::fail('The request must be refused: no approved risk appetite.');
        } catch (BusinessRuleException $e) {
            self::assertSame('risk_appetite_missing', $e->getRuleCode());
        }

        $this->em->clear();
        $reloaded = $this->em->find(Risk::class, $this->risk->getId());
        self::assertTrue($reloaded->isFormallyAccepted(), 'the standing acceptance must survive a refused re-evaluation');
        self::assertSame(RiskStatus::Accepted, $reloaded->getStatus());
        self::assertNotNull($reloaded->getAcceptanceApprovedAt());
    }
}
