<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\EventListener\SystemRoleSetListener;
use App\Service\Setup\SystemRoleDefinitions;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1776: the repair knows only the roles of the definitions; a followed role without a definition fell through unannounced. */
final class SystemRoleCoverageTest extends TestCase
{
    #[Test]
    public function everyRoleWhoseSetFollowsTheAccountIsCheckedOrDeliberatelyWithoutASet(): void
    {
        $defined = array_keys(SystemRoleDefinitions::roles());
        $unaccounted = array_diff(SystemRoleSetListener::FOLLOWED_ROLES, $defined, SystemRoleDefinitions::ROLES_WITHOUT_SET);

        self::assertSame([], array_values($unaccounted), 'add the role to SystemRoleDefinitions::roles() or to ROLES_WITHOUT_SET');
    }

    #[Test]
    public function aRoleWithoutASetIsNotAlsoDefined(): void
    {
        self::assertSame([], array_intersect(SystemRoleDefinitions::ROLES_WITHOUT_SET, array_keys(SystemRoleDefinitions::roles())));
    }

    #[Test]
    public function theOnlyDefinedRolesTheListenerDoesNotFollowAreTheHoldingRoles(): void
    {
        $unfollowed = array_values(array_diff(array_keys(SystemRoleDefinitions::roles()), SystemRoleSetListener::FOLLOWED_ROLES));
        sort($unfollowed);

        self::assertSame(['ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR'], $unfollowed);
    }
}
