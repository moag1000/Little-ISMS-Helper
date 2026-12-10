<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Routing\RouterInterface;

/** Reviewer roles write nothing; a foreign record is untouched. Cases and helpers: {@see RoleMatrixRouteSweepCase}. */
final class RoleMatrixReviewerSweepTest extends RoleMatrixRouteSweepCase
{
    #[Test]
    #[DataProvider('reviewers')]
    public function aReviewerRoleWritesNothing(string $role): void
    {
        [$tenant, $user] = $this->organisation('rev' . strtolower(substr($role, 5)), [$role]);
        $failures = $this->refusalSweep($tenant, $user, $role, true);

        self::assertSame([], $failures, "Write routes that serve {$role} although ReadOnlyRoleSubscriber restricts them (reviewer roles are read-only):\n" . implode("\n", $failures));
    }

    #[Test]
    public function aForeignRecordIsUntouched(): void
    {
        [$tenantA, $adminA] = $this->organisation('forea', ['ROLE_ADMIN']);
        $marker = 'foreignmark' . bin2hex(random_bytes(4));
        [$tenantB] = $this->organisation('foreb', ['ROLE_ADMIN']);
        $targets = new RouteTargets(static::getContainer()->get(RouterInterface::class), $this->em(), $tenantB, null, $marker);
        $spy = $this->spy();

        $calls = [];
        foreach ($targets->appRoutes() as $name => $target) {
            $url = $targets->url($name, $target);
            if ($url['url'] === null || !$url['owned'] || isset(self::NOT_CALLED[$name])) {
                continue;
            }
            $methods = $target['route']->getMethods();
            foreach ($methods === [] ? ['GET'] : $methods as $verb) {
                if (in_array($verb, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                    $calls[] = [$name, $verb, (string) $url['url']];
                }
            }
        }

        WriteSpy::disableCsrfAttribute(static::getContainer());
        $spy->attach();
        $failures = [];
        foreach ($calls as [$name, $verb, $url]) {
            [$status, $written, $body] = $this->call($adminA, $verb, $url, $spy, $targets->appRoutes()[$name]);
            if ($written !== []) {
                $failures[] = sprintf('%s %s (%s) → %d wrote: %s', $verb, $url, $name, $status, implode(', ', $written));
            } elseif ($verb === 'GET' && $status < 400 && str_contains($body, $marker)) {
                $failures[] = sprintf('GET %s (%s) → %d shows a record of another organisation', $url, $name, $status);
            }
            if (!$this->em()->isOpen()) {
                break;
            }
        }
        $spy->detach();

        // A known route must still fail (the fix removes its line here), and must not hide a second finding.
        $stale = [];
        foreach (self::FOREIGN_KNOWN as $route => $reason) {
            $hit = array_filter($failures, static fn (string $f): bool => str_contains($f, '(' . $route . ')'));
            if ($hit === []) {
                $stale[] = $route . ' no longer writes: remove it from FOREIGN_KNOWN';
            }
            $failures = array_values(array_diff($failures, $hit));
        }
        self::assertSame([], $stale);
        self::assertGreaterThan(300, count($calls), 'foreign record discovery broke');
        self::assertSame([], $failures, "Routes that read or write a record of another organisation (tenant A: {$tenantA->getCode()}):\n" . implode("\n", $failures));
    }
}
