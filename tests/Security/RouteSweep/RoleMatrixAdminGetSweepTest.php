<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET changes nothing as ADMIN, SUPER_ADMIN. Cases and helpers: {@see RoleMatrixRouteSweepCase}. */
final class RoleMatrixAdminGetSweepTest extends RoleMatrixRouteSweepCase
{
    #[Test]
    #[DataProvider('adminRoles')]
    public function aGetRouteChangesNothingForThisRole(string $role): void
    {
        $this->assertGetChangesNothing($role);
    }
}
