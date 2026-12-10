<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Every route has a URL; a role below the requirement is refused. Cases and helpers: {@see RoleMatrixRouteSweepCase}. */
final class RoleMatrixRefusalSweepTest extends RoleMatrixRouteSweepCase
{
    #[Test]
    public function everyRouteGetsAUrl(): void
    {
        [$tenant] = $this->organisation('reach', ['ROLE_ADMIN']);
        $targets = $this->targets($tenant);
        $routes = $targets->appRoutes();
        $unreached = [];
        foreach ($routes as $name => $target) {
            $url = $targets->url($name, $target);
            if ($url['url'] === null && !isset(self::NOT_REACHED[$name])) {
                $unreached[] = (string) $url['skipped'];
            }
        }
        $reached = count($routes) - count($unreached);

        self::assertGreaterThan(1000, count($routes), 'route discovery broke');
        self::assertGreaterThanOrEqual(
            (int) (count($routes) * self::MIN_REACHED),
            $reached,
            sprintf("Sweep reaches %d of %d routes (%.1f %%), the rest:\n%s", $reached, count($routes), 100 * $reached / count($routes), implode("\n", $unreached)),
        );
        self::assertSame([], $unreached, sprintf("%d of %d routes cannot be reached by the sweep (add the record to RouteTargets, or list the route in NOT_REACHED with a reason):\n%s", count($unreached), count($routes), implode("\n", $unreached)));
    }

    #[Test]
    #[DataProvider('roles')]
    public function aRoleBelowTheRequirementIsRefused(string $role): void
    {
        [$tenant, $user] = $this->organisation('deny' . strtolower(substr($role, 5)), [$role]);
        $failures = $this->refusalSweep($tenant, $user, $role, false);

        self::assertSame([], $failures, "Routes that serve {$role} although the route asks for more (a missing #[IsGranted], a wrong voter):\n" . implode("\n", $failures));
    }
}
