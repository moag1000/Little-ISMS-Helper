<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A migration runs on every fresh install, so it must not depend on application
 * code that can be deleted or renamed later (seen: a removed seeder command was
 * still read by a seed migration; the PR check that proves the chain was skipped
 * because the diff touched no migration file). Every `App\…` class a migration
 * names must still exist in src/.
 */
final class MigrationsReferenceExistingClassesTest extends TestCase
{
    #[Test]
    public function everyAppClassNamedByAMigrationStillExists(): void
    {
        $root = dirname(__DIR__, 2);
        $missing = [];
        foreach (glob($root . '/migrations/*.php') ?: [] as $file) {
            preg_match_all('/App\\\\[A-Za-z0-9_\\\\]+/', (string) file_get_contents($file), $matches);
            foreach (array_unique($matches[0]) as $class) {
                $class = rtrim($class, '\\');
                $path = $root . '/src/' . str_replace('\\', '/', substr($class, 4));
                if (!is_file($path . '.php') && !is_dir($path)) {
                    $missing[] = basename($file) . ' → ' . $class;
                }
            }
        }

        self::assertSame([], $missing, "Migrations name classes that no longer exist (freeze the data inside the migration):\n" . implode("\n", $missing));
    }
}
