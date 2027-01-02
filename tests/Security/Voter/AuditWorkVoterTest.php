<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\AuditFinding;
use App\Entity\InternalAudit;
use App\Security\Authority\ExplicitRole;
use App\Security\Voter\AuditWorkVoter;
use App\Security\Voter\RecordResponsibleVoter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Audit work: auditor/manager roles, never the read-only reviewer roles alone;
 * otherwise only the person responsible for the audit in question.
 */
final class AuditWorkVoterTest extends TestCase
{
    /** @var list<object> subjects the access decision manager was asked about */
    private array $asked = [];

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, mixed $subject, bool $responsible = false, bool $active = true): int
    {
        $this->asked = [];
        $adm = $this->createStub(AccessDecisionManagerInterface::class);
        $adm->method('decide')->willReturnCallback(function (TokenInterface $token, array $attributes, mixed $object = null) use ($responsible): bool {
            self::assertSame([RecordResponsibleVoter::RESPONSIBLE], $attributes);
            $this->asked[] = $object;

            return $responsible;
        });
        $voter = new AuditWorkVoter(new ExplicitRole(VoterTestHelper::createRoleHierarchy()), $adm);
        $user = VoterTestHelper::user(10, $roles, VoterTestHelper::tenant(1), $active);

        return $voter->vote(VoterTestHelper::token($user), $subject, [AuditWorkVoter::AUDIT_WORK]);
    }

    #[Test]
    public function auditorAndManagerRolesDoAuditWork(): void
    {
        foreach (['ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_ISB', 'ROLE_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], null), $role);
        }
    }

    #[Test]
    public function readOnlyReviewerRolesAloneDoNot(): void
    {
        foreach (['ROLE_TOP_MGMT', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR', 'ROLE_USER'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], null), $role);
        }
    }

    #[Test]
    public function reviewerRoleDoesNotBlockAnAuditorRoleHeldTogether(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_TOP_MGMT', 'ROLE_AUDITOR'], null));
    }

    #[Test]
    public function inactiveUserIsDeniedEvenWithTheRole(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_AUDITOR'], null, true, false));
    }

    #[Test]
    public function personResponsibleForTheAuditDoesAuditWorkWithAPlainRole(): void
    {
        $audit = new InternalAudit();

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $audit, true));
        self::assertSame([$audit], $this->asked);
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], $audit, false));
    }

    #[Test]
    public function findingIsDecidedByItsAudit(): void
    {
        $audit = new InternalAudit();
        $finding = new AuditFinding();
        $finding->setAudit($audit);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $finding, true));
        self::assertSame([$audit], $this->asked);
    }

    #[Test]
    public function findingWithoutAuditAndForeignSubjectsAreNotAskedAbout(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], new AuditFinding(), true));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], new \stdClass(), true));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], null, true));
        self::assertSame([], $this->asked);
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        $voter = new AuditWorkVoter(new ExplicitRole(VoterTestHelper::createRoleHierarchy()), $this->createStub(AccessDecisionManagerInterface::class));

        self::assertSame(VoterInterface::ACCESS_DENIED, $voter->vote(new NullToken(), null, [AuditWorkVoter::AUDIT_WORK]));
    }

    #[Test]
    public function unknownAttributeAbstains(): void
    {
        $voter = new AuditWorkVoter(new ExplicitRole(VoterTestHelper::createRoleHierarchy()), $this->createStub(AccessDecisionManagerInterface::class));
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], VoterTestHelper::tenant(1)));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $voter->vote($token, null, ['AUDIT_SIGN']));
    }
}
