<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Entity\Tag;
use App\Entity\Tenant;
use App\Security\Voter\TagVoter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Tagging: apply/remove need ROLE_MANAGER, managing master data ROLE_ADMIN;
 * tenant tags stay in their tenant, global tags are managed by the super admin only.
 */
final class TagVoterTest extends TestCase
{
    private Tenant $holding;
    private Tenant $subsidiary;
    private Tenant $foreign;
    private TagVoter $voter;

    protected function setUp(): void
    {
        $this->holding = VoterTestHelper::tenant(1);
        $this->subsidiary = VoterTestHelper::tenant(2, $this->holding);
        $this->foreign = VoterTestHelper::tenant(9);
        $this->voter = new TagVoter(VoterTestHelper::createRoleHierarchy());
    }

    /**
     * @param list<string> $roles
     */
    private function vote(array $roles, ?Tenant $userTenant, string $attribute, ?Tag $tag = null): int
    {
        return $this->voter->vote(VoterTestHelper::token(VoterTestHelper::user(10, $roles, $userTenant)), $tag, [$attribute]);
    }

    private function tag(?Tenant $tenant): Tag
    {
        $tag = new Tag();
        $tag->setTenant($tenant);

        return $tag;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function useAttributes(): array
    {
        return [
            'apply' => [TagVoter::TAG_APPLY],
            'remove' => [TagVoter::TAG_REMOVE],
            'remove bulk' => [TagVoter::TAG_REMOVE_BULK],
        ];
    }

    #[Test]
    #[DataProvider('useAttributes')]
    public function applyAndRemoveNeedManager(string $attribute): void
    {
        foreach (['ROLE_MANAGER', 'ROLE_ADMIN'] as $role) {
            self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote([$role], $this->subsidiary, $attribute), $role);
        }
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_TOP_MGMT'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, $attribute), $role);
        }
    }

    #[Test]
    public function manageNeedsAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE));
        foreach (['ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_CISO'] as $role) {
            self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote([$role], $this->subsidiary, TagVoter::TAG_MANAGE), $role);
        }
    }

    #[Test]
    #[DataProvider('useAttributes')]
    public function tenantTagIsUsableInItsOwnTenantOnly(string $attribute): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_MANAGER'], $this->subsidiary, $attribute, $this->tag($this->subsidiary)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_MANAGER'], $this->subsidiary, $attribute, $this->tag($this->foreign)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, $attribute, $this->tag($this->foreign)));
    }

    #[Test]
    public function holdingRoleDoesNotReachIntoSubsidiaryTags(): void
    {
        self::assertSame(
            VoterInterface::ACCESS_DENIED,
            $this->vote(['ROLE_GROUP_CISO', 'ROLE_MANAGER'], $this->holding, TagVoter::TAG_APPLY, $this->tag($this->subsidiary)),
        );
    }

    #[Test]
    public function adminManagesOwnTenantTagButNotAForeignOne(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE, $this->tag($this->subsidiary)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE, $this->tag($this->foreign)));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_MANAGER'], $this->subsidiary, TagVoter::TAG_MANAGE, $this->tag($this->subsidiary)));
    }

    #[Test]
    public function globalTagIsUsableByEveryManagerButManagedBySuperAdminOnly(): void
    {
        $global = $this->tag(null);

        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_MANAGER'], $this->subsidiary, TagVoter::TAG_APPLY, $global));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_MANAGER'], $this->foreign, TagVoter::TAG_REMOVE, $global));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_USER'], $this->subsidiary, TagVoter::TAG_APPLY, $global));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE, $global));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE, $global));
    }

    #[Test]
    public function superAdminCrossesTenants(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(['ROLE_SUPER_ADMIN'], $this->subsidiary, TagVoter::TAG_MANAGE, $this->tag($this->foreign)));
    }

    #[Test]
    public function userWithoutTenantFailsClosedOnATenantTag(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(['ROLE_ADMIN'], null, TagVoter::TAG_APPLY, $this->tag($this->subsidiary)));
    }

    #[Test]
    public function anonymousTokenIsDenied(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->voter->vote(new NullToken(), null, [TagVoter::TAG_APPLY]));
    }

    #[Test]
    public function unknownAttributeOrSubjectAbstains(): void
    {
        $token = VoterTestHelper::token(VoterTestHelper::user(10, ['ROLE_ADMIN'], $this->subsidiary));

        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, null, ['TAG_DESTROY']));
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->voter->vote($token, new \stdClass(), [TagVoter::TAG_APPLY]));
    }
}
