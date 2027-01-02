<?php

declare(strict_types=1);

namespace App\Tests\Security\Voter;

use App\Security\SetupAccessChecker;
use App\Security\Voter\SetupAccessVoter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Authentication\Token\NullToken;
use Symfony\Component\Security\Core\Authorization\Voter\VoterInterface;

/**
 * Setup wizard: open for everybody until the setup is complete, afterwards super admin only.
 */
final class SetupAccessVoterTest extends TestCase
{
    private function vote(bool $setupComplete, bool $loggedIn, bool $superAdmin, string $attribute = SetupAccessChecker::ACCESS): int
    {
        $checker = $this->createStub(SetupAccessChecker::class);
        $checker->method('isSetupComplete')->willReturn($setupComplete);
        $security = $this->createStub(Security::class);
        $security->method('isGranted')->willReturnCallback(
            static fn (mixed $attribute): bool => $superAdmin && $attribute === 'ROLE_SUPER_ADMIN',
        );
        $token = $loggedIn
            ? VoterTestHelper::token(VoterTestHelper::user(10, $superAdmin ? ['ROLE_SUPER_ADMIN'] : ['ROLE_ADMIN'], VoterTestHelper::tenant(1)))
            : new NullToken();

        return (new SetupAccessVoter($checker, $security))->vote($token, null, [$attribute]);
    }

    #[Test]
    public function everybodyMayRunTheWizardWhileSetupIsOpen(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(false, false, false));
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(false, true, false));
    }

    #[Test]
    public function afterSetupOnlyTheSuperAdminMay(): void
    {
        self::assertSame(VoterInterface::ACCESS_GRANTED, $this->vote(true, true, true));
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(true, true, false), 'admin is not enough');
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(true, false, false), 'anonymous');
    }

    #[Test]
    public function anonymousVisitorIsDeniedEvenIfTheSecurityLayerSaysSuperAdmin(): void
    {
        self::assertSame(VoterInterface::ACCESS_DENIED, $this->vote(true, false, true));
    }

    #[Test]
    public function unknownAttributeAbstains(): void
    {
        self::assertSame(VoterInterface::ACCESS_ABSTAIN, $this->vote(false, true, true, 'SETUP_OTHER'));
    }
}
