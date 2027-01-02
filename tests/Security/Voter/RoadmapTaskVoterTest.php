<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\RoadmapTask;
use App\Entity\Tenant;
use App\Security\Voter\RoadmapTaskVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * RoadmapTaskVoter: view = own tenant or holding read; edit/delete = own tenant and ROLE_MANAGER.
 */
final class RoadmapTaskVoterTest extends TestCase
{
    private Tenant $holding;
    private Tenant $subsidiary;
    private Tenant $sibling;
    private Tenant $foreign;
    private RoadmapTaskVoter $voter;

    protected function setUp(): void
    {
        $this->holding = VoterTestHelper::tenant(1);
        $this->subsidiary = VoterTestHelper::tenant(2, $this->holding);
        $this->sibling = VoterTestHelper::tenant(3, $this->holding);
        $this->foreign = VoterTestHelper::tenant(9);
        $this->voter = new RoadmapTaskVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, ?Tenant $subjectTenant, string $attribute): int
    {
        $user = VoterTestHelper::user(10, $roles, $userTenant);
        $subject = new RoadmapTask();
        $subject->setTenant($subjectTenant);

        return $this->voter->vote(VoterTestHelper::token($user), $subject, [$attribute]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function writeAttributes(): array
    {
        return ['edit' => [RoadmapTaskVoter::EDIT], 'delete' => [RoadmapTaskVoter::DELETE]];
    }

    #[Test]
    public function everyRoleViewsItsOwnTenant(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_USER'], $this->subsidiary, $this->subsidiary, RoadmapTaskVoter::VIEW));
    }

    #[Test]
    public function otherTenantIsNotViewableEvenForAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->foreign, RoadmapTaskVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $this->sibling, RoadmapTaskVoter::VIEW));
    }

    #[Test]
    #[DataProvider('holdingRoles')]
    public function holdingRoleViewsSubsidiaryButNeverWritesIt(string $role): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->holding, $this->subsidiary, RoadmapTaskVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, RoadmapTaskVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->holding, $this->subsidiary, RoadmapTaskVoter::DELETE));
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
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->holding, RoadmapTaskVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_GROUP_CISO'], $this->subsidiary, $this->sibling, RoadmapTaskVoter::VIEW));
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
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, $this->foreign, RoadmapTaskVoter::VIEW));
    }

    #[Test]
    public function missingTenantFailsClosed(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, RoadmapTaskVoter::VIEW));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, null, RoadmapTaskVoter::EDIT));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, null, RoadmapTaskVoter::VIEW));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), new RoadmapTask(), [RoadmapTaskVoter::VIEW]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $user = VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->subsidiary);
        $token = VoterTestHelper::token($user);

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new RoadmapTask(), ['approve']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [RoadmapTaskVoter::VIEW]));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, [RoadmapTaskVoter::VIEW]));
    }
}
