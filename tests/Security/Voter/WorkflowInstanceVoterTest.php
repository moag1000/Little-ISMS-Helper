<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Security\Voter\PersonalDataRecordVoter;
use App\Security\Voter\RecordResponsibleVoter;
use App\Security\Voter\WorkflowInstanceVoter;
use App\Service\Workflow\WorkflowSubjectResolver;
use App\Service\WorkflowService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Approval chains are readable by their initiator, named participants, current approvers,
 * the responsible person and managers who may read the record; never across tenants
 * (except for the super admin) and never with the module off.
 */
final class WorkflowInstanceVoterTest extends TestCase
{
    private Tenant $tenant;
    private Tenant $foreign;
    private bool $moduleActive = true;
    private bool $canApprove = false;
    private bool $responsible = false;
    private bool $manager = false;
    private bool $superAdmin = false;
    private bool $recordViewable = false;
    private ?Risk $record = null;

    protected function setUp(): void
    {
        $this->tenant = VoterTestHelper::tenant(1);
        $this->foreign = VoterTestHelper::tenant(2);
    }

    private function vote(User $actor, mixed $subject, string $attribute = WorkflowInstanceVoter::VIEW): int
    {
        $adm = $this->createStub(AccessDecisionManagerInterface::class);
        $adm->method('decide')->willReturnCallback(fn (TokenInterface $token, array $attributes, mixed $object = null): bool => match ($attributes[0]) {
            'ROLE_SUPER_ADMIN' => $this->superAdmin,
            'ROLE_MANAGER' => $this->manager,
            RecordResponsibleVoter::RESPONSIBLE => $this->responsible && $object === $this->record,
            PersonalDataRecordVoter::VIEW => $this->recordViewable && $object === $this->record,
            default => self::fail('unexpected attribute ' . $attributes[0]),
        });
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($this->record);
        $service = $this->createStub(WorkflowService::class);
        $service->method('isInstanceModuleActive')->willReturnCallback(fn (): bool => $this->moduleActive);
        $service->method('canUserApprove')->willReturnCallback(fn (): bool => $this->canApprove);

        return (new WorkflowInstanceVoter($adm, new WorkflowSubjectResolver($em), $service))
            ->vote(VoterTestHelper::token($actor), $subject, [$attribute]);
    }

    private function actor(array $roles = ['ROLE_USER'], bool $active = true): User
    {
        return VoterTestHelper::user(10, $roles, $this->tenant, $active);
    }

    private function instance(?Tenant $tenant = null, ?User $initiator = null, ?array $history = null): WorkflowInstance
    {
        $instance = new WorkflowInstance();
        $instance->setTenant($tenant ?? $this->tenant);
        $instance->setInitiatedBy($initiator);
        $instance->setApprovalHistory($history);

        return $instance;
    }

    private function withRecord(WorkflowInstance $instance): WorkflowInstance
    {
        $this->record = new Risk();
        $this->record->setTenant($this->tenant);
        $instance->setEntityType('Risk');
        $instance->setEntityId(5);

        return $instance;
    }

    #[Test]
    public function initiatorSeesTheChain(): void
    {
        $actor = $this->actor();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($actor, $this->instance(initiator: $actor)));
    }

    #[Test]
    public function personWithoutAnyRelationSeesNothing(): void
    {
        $other = VoterTestHelper::user(11, ['ROLE_USER'], $this->tenant);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(), $this->instance(initiator: $other, history: [['approver_id' => 11]])));
    }

    #[Test]
    public function namedParticipantOfTheHistorySeesTheChain(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->actor(), $this->instance(history: [['approver_id' => 10]])));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->actor(), $this->instance(history: [['action' => 'x'], ['witness_user_id' => '10']])));
    }

    #[Test]
    public function onlyPersonKeysOfTheHistoryCount(): void
    {
        // "risk_id" is not a person key, a malformed entry is skipped, and another person's id does not match.
        $instance = $this->instance(history: ['not-an-array', ['risk_id' => 10], ['approver_id' => 99], ['approver_id' => 'abc']]);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(), $instance));
    }

    #[Test]
    public function currentApproverSeesTheChain(): void
    {
        $instance = $this->instance();
        $instance->setCurrentStep(new WorkflowStep());

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(), $instance));
        $this->canApprove = true;
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->actor(), $instance));
    }

    #[Test]
    public function personResponsibleForTheRecordSeesTheChain(): void
    {
        $instance = $this->withRecord($this->instance());

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(), $instance));
        $this->responsible = true;
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->actor(), $instance));
    }

    #[Test]
    public function managerNeedsAReadableRecord(): void
    {
        $instance = $this->withRecord($this->instance());
        $this->manager = true;

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(['ROLE_MANAGER']), $instance));
        $this->recordViewable = true;
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($this->actor(['ROLE_MANAGER']), $instance));
    }

    #[Test]
    public function managerDoesNotSeeAChainWhoseRecordIsGone(): void
    {
        $this->manager = true;

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(['ROLE_MANAGER']), $this->instance()));
    }

    #[Test]
    public function plainUserDoesNotSeeChainsOfARecordHeIsNotResponsibleFor(): void
    {
        $this->recordViewable = true;

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($this->actor(), $this->withRecord($this->instance())));
    }

    #[Test]
    public function otherTenantIsDeniedEvenForTheInitiator(): void
    {
        $actor = $this->actor(['ROLE_MANAGER']);
        $this->manager = true;
        $this->responsible = true;
        $this->recordViewable = true;

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($actor, $this->instance($this->foreign, $actor)));
    }

    #[Test]
    public function chainWithoutTenantOrUserWithoutTenantFailsClosed(): void
    {
        $actor = $this->actor();
        $noTenantInstance = new WorkflowInstance();
        $noTenantInstance->setInitiatedBy($actor);
        $noTenantUser = VoterTestHelper::user(10, ['ROLE_USER'], null);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($actor, $noTenantInstance));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($noTenantUser, $this->instance(initiator: $noTenantUser)));
    }

    #[Test]
    public function superAdminPassesTheTenantCheck(): void
    {
        $actor = $this->actor(['ROLE_SUPER_ADMIN']);
        $this->superAdmin = true;

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($actor, $this->instance($this->foreign, $actor)));
    }

    #[Test]
    public function moduleOffClosesTheChainForEverybody(): void
    {
        $actor = $this->actor(['ROLE_SUPER_ADMIN']);
        $this->superAdmin = true;
        $this->moduleActive = false;

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($actor, $this->instance(initiator: $actor)));
    }

    #[Test]
    public function inactiveUserIsDenied(): void
    {
        $actor = $this->actor(active: false);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($actor, $this->instance(initiator: $actor)));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        $voter = new WorkflowInstanceVoter(
            $this->createStub(AccessDecisionManagerInterface::class),
            new WorkflowSubjectResolver($this->createStub(EntityManagerInterface::class)),
            $this->createStub(WorkflowService::class),
        );

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), $this->instance(), [WorkflowInstanceVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->actor(), $this->instance(), 'WORKFLOW_INSTANCE_EDIT'));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote($this->actor(), new \stdClass()));
    }
}
