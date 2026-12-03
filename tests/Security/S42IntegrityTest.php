<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\RiskAppetite;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\Workflow;
use App\Entity\WorkflowInstance;
use App\Security\Voter\WorkflowInstanceVoter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * S42: an approval vouches for its values whoever writes them (N10-04), a stamped approval is not
 * replaced (N10-04), and a running approval chain without organisation or record is not open to
 * every manager (N10-06).
 */
#[Group('integration')]
final class S42IntegrityTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        parent::tearDown();
    }

    #[Test]
    public function changingAThresholdByAnyWriterWithdrawsTheApprovalAndTheSecondApproveKeepsTheFirst(): void
    {
        $tenant = $this->tenant('appetite');
        $first = $this->user('first@example.com', $tenant, ['ROLE_CISO']);
        $second = $this->user('second@example.com', $tenant, ['ROLE_CISO']);
        $appetite = (new RiskAppetite())->setTenant($tenant)->setMaxAcceptableRisk(12)->setDescription('Test')->setIsActive(true);
        $appetite->setCreatedAt(new \DateTimeImmutable())->setUpdatedAt(new \DateTimeImmutable());
        $this->em->persist($appetite);
        $this->em->flush();

        $at = new \DateTimeImmutable('2026-01-01 10:00:00');
        $appetite->approve($first, $at);
        $this->em->flush();
        $appetite->approve($second, new \DateTimeImmutable());
        $this->em->flush();
        self::assertSame($first, $appetite->getApprovedBy(), 'A second approve call must not replace the first approver.');
        self::assertSame($at->getTimestamp(), $appetite->getApprovedAt()?->getTimestamp());

        // Touching only the timestamp keeps the approval.
        $appetite->setUpdatedAt(new \DateTimeImmutable('+1 minute'));
        $this->em->flush();
        self::assertTrue($appetite->isApproved());

        // Any writer (here: no controller at all) changing a threshold takes it back.
        $appetite->setMaxAcceptableRisk(20);
        $this->em->flush();
        self::assertFalse($appetite->isApproved());
        $this->em->refresh($appetite);
        self::assertFalse($appetite->isApproved(), 'The withdrawal must be written, not only held in memory.');
    }

    #[Test]
    public function aChainWithoutOrganisationOrRecordIsNotOpenToEveryManager(): void
    {
        /** @var VoterInterface $voter */
        $voter = self::getContainer()->get(WorkflowInstanceVoter::class);
        $own = $this->tenant('chain');
        $manager = $this->user('manager@example.com', $own, ['ROLE_MANAGER']);
        $token = new UsernamePasswordToken($manager, 'main', $manager->getRoles());

        $noTenant = $this->instance(null);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $noTenant, [WorkflowInstanceVoter::VIEW]), 'Chain without organisation.');

        $noRecord = $this->instance($own);
        $noRecord->setEntityType('Asset')->setEntityId(2147483000);
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($token, $noRecord, [WorkflowInstanceVoter::VIEW]), 'Chain whose record is gone.');

        $stateless = $this->user('nobody@example.com', null, ['ROLE_MANAGER']);
        $statelessToken = new UsernamePasswordToken($stateless, 'main', $stateless->getRoles());
        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote($statelessToken, $this->instance($own), [WorkflowInstanceVoter::VIEW]), 'Person without organisation.');

        $super = $this->user('super@example.com', $own, ['ROLE_SUPER_ADMIN']);
        $superToken = new UsernamePasswordToken($super, 'main', $super->getRoles());
        self::assertSame(VoterInterface::ACCESS_GRANTED, $voter->vote($superToken, $noTenant, [WorkflowInstanceVoter::VIEW]));
    }

    private function instance(?Tenant $tenant): WorkflowInstance
    {
        $workflow = (new Workflow())->setName('S42 chain')->setEntityType('Asset')->setIsActive(true);
        $instance = (new WorkflowInstance())->setWorkflow($workflow)->setEntityType('Asset')->setEntityId(1)->setTenant($tenant);

        return $instance;
    }

    private function tenant(string $label): Tenant
    {
        $suffix = substr(uniqid(), -8);
        $tenant = (new Tenant())->setName('S42 ' . $label . ' ' . $suffix)->setCode('s42_' . $label . '_' . $suffix);
        $tenant->setIsActive(true);
        $this->em->persist($tenant);
        $this->em->flush();

        return $tenant;
    }

    /** @param list<string> $roles */
    private function user(string $email, ?Tenant $tenant, array $roles): User
    {
        $user = (new User())->setEmail(uniqid() . $email)->setRoles($roles)->setIsActive(true)->setTenant($tenant);
        $user->setFirstName('S42')->setLastName('Test')->setPassword('x');
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
