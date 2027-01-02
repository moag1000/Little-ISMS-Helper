<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\FulfillmentInheritanceLog;
use App\Entity\Tenant;
use App\Security\Voter\ComplianceInheritanceVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Inheritance workflow: auditor-level roles read, only manager/admin write;
 * a concrete log is bound to the actor's tenant scope.
 */
final class ComplianceInheritanceVoterTest extends TestCase
{
    private Tenant $holding;
    private Tenant $subsidiary;
    private Tenant $foreign;
    private ComplianceInheritanceVoter $voter;

    protected function setUp(): void
    {
        $this->holding = VoterTestHelper::tenant(1);
        $this->subsidiary = VoterTestHelper::tenant(2, $this->holding);
        $this->foreign = VoterTestHelper::tenant(9);
        $this->voter = new ComplianceInheritanceVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $logTenant, string $attribute): int
    {
        $user = VoterTestHelper::user(10, $roles, $userTenant);
        $subject = null;
        if ($logTenant instanceof Tenant) {
            $subject = new FulfillmentInheritanceLog();
            $subject->setTenant($logTenant);
        }

        return $this->voter->vote(VoterTestHelper::token($user), $subject, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeAttributes(): array
    {
        return [
            'create' => [ComplianceInheritanceVoter::CREATE_SUGGESTIONS],
            'confirm' => [ComplianceInheritanceVoter::CONFIRM],
            'reject' => [ComplianceInheritanceVoter::REJECT],
            'override' => [ComplianceInheritanceVoter::OVERRIDE],
            'approve_implement' => [ComplianceInheritanceVoter::APPROVE_IMPLEMENT],
        ];
    }

    #[Test]
    public function auditorAndAboveReadButPlainUserDoesNot(): void
    {
        foreach (['ROLE_AUDITOR', 'ROLE_TOP_MGMT', 'ROLE_MANAGER', 'ROLE_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->subsidiary, null, ComplianceInheritanceVoter::VIEW), $role);
        }
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], $this->subsidiary, null, ComplianceInheritanceVoter::VIEW));
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function readOnlyRolesCannotWrite(string $attribute): void
    {
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_TOP_MGMT', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, $this->subsidiary, $attribute), $role);
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, null, $attribute), $role . ' without subject');
        }
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function managerAndAdminWriteInOwnTenant(string $attribute): void
    {
        foreach (['ROLE_MANAGER', 'ROLE_CISO', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->subsidiary, $this->subsidiary, $attribute), $role);
        }
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function foreignTenantLogIsDeniedEvenForAdmin(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->foreign, $attribute));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_MANAGER'], $this->subsidiary, $this->foreign, ComplianceInheritanceVoter::VIEW));
    }

    #[Test]
    public function superAdminCrossesTenants(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, $this->foreign, ComplianceInheritanceVoter::CONFIRM));
    }

    #[Test]
    public function holdingReadDownTheTreeNeedsAuditorRoleAndNeverWrites(): void
    {
        // Holding role alone is not enough (no auditor-level role) ...
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->holding, $this->subsidiary, ComplianceInheritanceVoter::VIEW));
        // ... with one, the subsidiary's log is readable but not writable.
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_GROUP_CISO', 'ROLE_AUDITOR'], $this->holding, $this->subsidiary, ComplianceInheritanceVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO', 'ROLE_AUDITOR'], $this->holding, $this->subsidiary, ComplianceInheritanceVoter::CONFIRM));
        // Never up the tree.
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO', 'ROLE_AUDITOR'], $this->subsidiary, $this->holding, ComplianceInheritanceVoter::VIEW));
    }

    #[Test]
    public function userWithoutTenantFailsClosedOnAConcreteLog(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, $this->subsidiary, ComplianceInheritanceVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), null, [ComplianceInheritanceVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->subsidiary));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, ['compliance_inheritance.unknown']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [ComplianceInheritanceVoter::VIEW]));
    }
}
