<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Team;
use App\Entity\Tenant;
use App\Security\Voter\TeamVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * TeamVoter: view = own tenant or holding read; edit/delete = own tenant and ROLE_MANAGER.
 */
final class TeamVoterTest extends TestCase
{
    private Tenant $holding;
    private Tenant $subsidiary;
    private Tenant $sibling;
    private Tenant $foreign;
    private TeamVoter $voter;

    protected function setUp(): void
    {
        $this->holding = VoterTestHelper::tenant(1);
        $this->subsidiary = VoterTestHelper::tenant(2, $this->holding);
        $this->sibling = VoterTestHelper::tenant(3, $this->holding);
        $this->foreign = VoterTestHelper::tenant(9);
        $this->voter = new TeamVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $subjectTenant, string $attribute): int
    {
        $user = VoterTestHelper::user(10, $roles, $userTenant);
        $subject = new Team();
        $subject->setTenant($subjectTenant);

        return $this->voter->vote(VoterTestHelper::token($user), $subject, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeAttributes(): array
    {
        return ['edit' => [TeamVoter::EDIT], 'delete' => [TeamVoter::DELETE]];
    }

    #[Test]
    public function everyRoleViewsItsOwnTenant(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $this->subsidiary, $this->subsidiary, TeamVoter::VIEW));
    }

    #[Test]
    public function otherTenantIsNotViewableEvenForAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->foreign, TeamVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->sibling, TeamVoter::VIEW));
    }

    #[Test]
    #[DataProvider('holdingRoles')]
    public function holdingRoleViewsSubsidiaryButNeverWritesIt(string $role): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->holding, $this->subsidiary, TeamVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, TeamVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, TeamVoter::DELETE));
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
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->holding, TeamVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->sibling, TeamVoter::VIEW));
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function rolesBelowTheMinimumCannotWriteOwnTenant(string $attribute): void
    {
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_TOP_MGMT'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, $this->subsidiary, $attribute), $role);
        }
    }

    #[Test]
    #[DataProvider('writeAttributes')]
    public function minimumRoleWritesOwnTenant(string $attribute): void
    {
        foreach (['ROLE_MANAGER', 'ROLE_ADMIN'] as $role) {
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
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, $this->foreign, TeamVoter::VIEW));
    }

    #[Test]
    public function missingTenantFailsClosed(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, TeamVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, TeamVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, null, TeamVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), new Team(), [TeamVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $user = VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->subsidiary);
        $token = VoterTestHelper::token($user);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new Team(), ['approve']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [TeamVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, [TeamVoter::VIEW]));
    }
}
