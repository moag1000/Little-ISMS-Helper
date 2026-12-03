<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Service\Responsibility\Responsibility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * S36 — two durable rules for "who is told / who acts":
 *
 *  1. A duty naming a reserved role (DSB, Leitung) never falls back to admins — the rule sits in
 *     {@see Responsibility} itself, so a deadline source (class or `config/deadline_types.yaml`
 *     entry) cannot forget it. Every YAML entry naming one is walked here.
 *  2. A recipient lookup by role (`findByRoleInTenant`) outside the repository carries
 *     `@role-lookup-ok: <reason>`; mails, reminders and escalations go through
 *     ResponsibilityResolver (holders, deputies, roles by hierarchy) instead. A new bare
 *     call fails here, with the file and line.
 */
final class ReservedStepsContractTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function reservedRoles(): iterable
    {
        foreach (Responsibility::RESERVED_ROLES as $role) {
            yield $role => [$role];
        }
    }

    #[Test]
    #[DataProvider('reservedRoles')]
    public function everyWayOfNamingAReservedRoleSwitchesTheAdminFallbackOff(string $role): void
    {
        self::assertFalse(Responsibility::roles($role)->adminFallback);
        self::assertFalse(Responsibility::holders()->orRoles($role)->adminFallback);
        self::assertFalse(Responsibility::holders()->orRoles('ROLE_ISB')->thenRoles($role)->adminFallback);
        self::assertFalse(Responsibility::roles('ROLE_ISB')->orRoles($role)->orRoles('ROLE_CISO')->adminFallback, 'a later role must not switch it back on');
        self::assertTrue(Responsibility::roles('ROLE_ISB', 'ROLE_CISO')->adminFallback);
    }

    #[Test]
    public function everyConfiguredDutyWithAReservedRoleHasNoAdminFallback(): void
    {
        $types = Yaml::parseFile(dirname(__DIR__, 2) . '/config/deadline_types.yaml')['parameters']['app.deadline_types'];
        $checked = 0;
        foreach ($types as $slug => $config) {
            $roles = (array) ($config['roles'] ?? []);
            if (array_intersect($roles, Responsibility::RESERVED_ROLES) === []) {
                continue;
            }
            ++$checked;
            $responsibility = Responsibility::holders()->orRoles(...$roles);
            self::assertFalse($responsibility->adminFallback, "deadline type $slug names a reserved role but would fall back to admins");
        }
        self::assertGreaterThan(0, $checked, 'no configured duty names ROLE_DPO / ROLE_TOP_MGMT any more — is this test still looking at the right file?');
    }

    #[Test]
    public function roleLookupsOutsideTheRepositoryCarryAReason(): void
    {
        $missing = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'));
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php' || str_contains($file->getPathname(), '/Repository/')) {
                continue;
            }
            $lines = file($file->getPathname(), FILE_IGNORE_NEW_LINES) ?: [];
            foreach ($lines as $i => $line) {
                $code = ltrim($line);
                if (!str_contains($line, 'findByRoleInTenant(') || str_starts_with($code, '//') || str_starts_with($code, '*')) {
                    continue;
                }
                $near = implode("\n", array_slice($lines, max(0, $i - 4), 5));
                if (preg_match('/@role-lookup-ok:\s*\S/', $near) !== 1) {
                    $missing[] = substr($file->getPathname(), strlen(dirname(__DIR__, 2)) + 1) . ':' . ($i + 1);
                }
            }
        }

        self::assertSame([], $missing, "findByRoleInTenant() without `// @role-lookup-ok: <reason>` — recipients come from ResponsibilityResolver:\n" . implode("\n", $missing));
    }
}
