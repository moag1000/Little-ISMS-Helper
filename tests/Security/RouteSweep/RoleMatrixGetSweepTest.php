<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** GET changes nothing as USER, AUDITOR, MANAGER. Cases and helpers: {@see RoleMatrixRouteSweepCase}. */
final class RoleMatrixGetSweepTest extends RoleMatrixRouteSweepCase
{
    #[Test]
    #[DataProvider('lowRoles')]
    public function aGetRouteChangesNothingForThisRole(string $role): void
    {
        $this->assertGetChangesNothing($role);
    }
}
