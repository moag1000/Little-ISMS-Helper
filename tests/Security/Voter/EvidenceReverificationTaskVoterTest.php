<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\EvidenceReverificationTask;
use App\Entity\Tenant;
use App\Entity\User;
use App\Security\Voter\EvidenceReverificationTaskVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Re-verification tasks: tenant members read, assignee or manager+ complete/skip, admin+ delete.
 */
final class EvidenceReverificationTaskVoterTest extends TestCase
{
    private Tenant $tenant;
    private Tenant $foreign;
    private EvidenceReverificationTaskVoter $voter;

    protected function setUp(): void
    {
        $this->tenant = VoterTestHelper::tenant(1);
        $this->foreign = VoterTestHelper::tenant(2);
        $this->voter = new EvidenceReverificationTaskVoter(VoterTestHelper::createRoleHierarchy());
    }

    private function task(?Tenant $tenant, ?User $assignee = null): EvidenceReverificationTask
    {
        $task = new EvidenceReverificationTask();
        $task->setTenant($tenant);
        $task->setAssignedTo($assignee);

        return $task;
    }

    private function vote(User $actor, EvidenceReverificationTask $task, string $attribute): int
    {
        return $this->voter->vote(VoterTestHelper::token($actor), $task, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function completeAttributes(): array
    {
        return ['complete' => [EvidenceReverificationTaskVoter::COMPLETE], 'skip' => [EvidenceReverificationTaskVoter::SKIP]];
    }

    #[Test]
    public function everyTenantMemberViews(): void
    {
        $actor = VoterTestHelper::user(10, ['ROLE_USER'], $this->tenant);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($actor, $this->task($this->tenant), EvidenceReverificationTaskVoter::VIEW));
    }

    #[Test]
    #[DataProvider('completeAttributes')]
    public function assigneeCompletesOrSkipsWithPlainRole(string $attribute): void
    {
        $actor = VoterTestHelper::user(10, ['ROLE_USER'], $this->tenant);
        $assignee = VoterTestHelper::user(10, ['ROLE_USER'], $this->tenant);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote($actor, $this->task($this->tenant, $assignee), $attribute));
    }

    #[Test]
    #[DataProvider('completeAttributes')]
    public function otherPlainUsersAndReadRolesCannotCompleteOrSkip(string $attribute): void
    {
        $assignee = VoterTestHelper::user(11, ['ROLE_USER'], $this->tenant);
        $task = $this->task($this->tenant, $assignee);

        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_TOP_MGMT'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(VoterTestHelper::user(10, [$role], $this->tenant), $task, $attribute), $role);
        }
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(VoterTestHelper::user(10, ['ROLE_USER'], $this->tenant), $this->task($this->tenant), $attribute), 'unassigned task');
    }

    #[Test]
    #[DataProvider('completeAttributes')]
    public function managerCompletesOrSkipsForOthers(string $attribute): void
    {
        $task = $this->task($this->tenant, VoterTestHelper::user(11, ['ROLE_USER'], $this->tenant));

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(VoterTestHelper::user(10, ['ROLE_MANAGER'], $this->tenant), $task, $attribute));
    }

    #[Test]
    public function deleteNeedsAdmin(): void
    {
        $assignee = VoterTestHelper::user(10, ['ROLE_MANAGER'], $this->tenant);
        $task = $this->task($this->tenant, $assignee);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($assignee, $task, EvidenceReverificationTaskVoter::DELETE));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(VoterTestHelper::user(10, ['ROLE_USER'], $this->tenant), $task, EvidenceReverificationTaskVoter::DELETE));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(VoterTestHelper::user(12, ['ROLE_ADMIN'], $this->tenant), $task, EvidenceReverificationTaskVoter::DELETE));
    }

    #[Test]
    public function foreignTenantIsDeniedForEveryAttributeAndRole(): void
    {
        $assignee = VoterTestHelper::user(10, ['ROLE_SUPER_ADMIN'], $this->tenant);
        $task = $this->task($this->foreign, $assignee);

        foreach ([EvidenceReverificationTaskVoter::VIEW, EvidenceReverificationTaskVoter::COMPLETE, EvidenceReverificationTaskVoter::SKIP, EvidenceReverificationTaskVoter::DELETE] as $attribute) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($assignee, $task, $attribute), $attribute);
        }
    }

    #[Test]
    public function missingTenantFailsClosed(): void
    {
        $actor = VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->tenant);

        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote($actor, $this->task(null), EvidenceReverificationTaskVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(VoterTestHelper::user(10, ['ROLE_ADMIN'], null), $this->task($this->tenant), EvidenceReverificationTaskVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), $this->task($this->tenant), [EvidenceReverificationTaskVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->tenant));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, $this->task($this->tenant), ['edit']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [EvidenceReverificationTaskVoter::VIEW]));
    }
}
