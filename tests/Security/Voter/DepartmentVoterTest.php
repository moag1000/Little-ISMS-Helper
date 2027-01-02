<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Department;
use App\Entity\Tenant;
use App\Security\Voter\DepartmentVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * DepartmentVoter: view = own tenant or holding read; edit/delete = own tenant and ROLE_ADMIN.
 */
final class DepartmentVoterTest extends TestCase
{
    private Tenant $holding;
    private Tenant $subsidiary;
    private Tenant $sibling;
    private Tenant $foreign;
    private DepartmentVoter $voter;

    protected function setUp(): void
    {
        $this->holding = VoterTestHelper::tenant(1);
        $this->subsidiary = VoterTestHelper::tenant(2, $this->holding);
        $this->sibling = VoterTestHelper::tenant(3, $this->holding);
        $this->foreign = VoterTestHelper::tenant(9);
        $this->voter = new DepartmentVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $subjectTenant, string $attribute): int
    {
        $user = VoterTestHelper::user(10, $roles, $userTenant);
        $subject = new Department();
        $subject->setTenant($subjectTenant);

        return $this->voter->vote(VoterTestHelper::token($user), $subject, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeAttributes(): array
    {
        return ['edit' => [DepartmentVoter::EDIT], 'delete' => [DepartmentVoter::DELETE]];
    }

    #[Test]
    public function everyRoleViewsItsOwnTenant(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $this->subsidiary, $this->subsidiary, DepartmentVoter::VIEW));
    }

    #[Test]
    public function otherTenantIsNotViewableEvenForAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->foreign, DepartmentVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->sibling, DepartmentVoter::VIEW));
    }

    #[Test]
    #[DataProvider('holdingRoles')]
    public function holdingRoleViewsSubsidiaryButNeverWritesIt(string $role): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->holding, $this->subsidiary, DepartmentVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, DepartmentVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, DepartmentVoter::DELETE));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function holdingRoles(): array
    {
        return ['group CISO' => ['ROLE_GROUP_CISO'], 'Konzern auditor' => ['ROLE_KONZERN_AUDITOR']];
    }

    #[Test]
    public function holdingReadNeverGoesUpOrSideways(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->holding, DepartmentVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->sibling, DepartmentVoter::VIEW));
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function rolesBelowTheMinimumCannotWriteOwnTenant(string $attribute): void
    {
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_CISO'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, $this->subsidiary, $attribute), $role);
        }
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function minimumRoleWritesOwnTenant(string $attribute): void
    {
        foreach (['ROLE_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->subsidiary, $this->subsidiary, $attribute), $role);
        }
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function adminCannotWriteOtherTenant(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->foreign, $attribute));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->holding, $this->subsidiary, $attribute));
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function superAdminCrossesTenants(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, $this->foreign, $attribute));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, $this->foreign, DepartmentVoter::VIEW));
    }

    #[Test]
    public function missingTenantFailsClosed(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, DepartmentVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, DepartmentVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, null, DepartmentVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), new Department(), [DepartmentVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $user = VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->subsidiary);
        $token = VoterTestHelper::token($user);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new Department(), ['approve']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [DepartmentVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, [DepartmentVoter::VIEW]));
    }
}
