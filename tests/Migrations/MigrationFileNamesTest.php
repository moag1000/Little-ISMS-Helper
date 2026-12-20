<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Service\MisregisteredMigrations;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The setup wizard records migrations by file name, Doctrine by class name: both have to be the same. */
final class MigrationFileNamesTest extends TestCase
{
    #[Test]
    public function everyMigrationFileIsNamedLikeItsClass(): void
    {
        $files = glob(dirname(__DIR__, 2) . '/migrations/*.php') ?: [];
        self::assertNotEmpty($files);
        $wrong = [];
        foreach ($files as $file) {
            preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', (string) file_get_contents($file), $match);
            if (($match[1] ?? null) !== basename($file, '.php')) {
                $wrong[] = basename($file);
            }
        }

        self::assertSame([], $wrong);
    }

    #[Test]
    public function rowsRecordedByFileNameAreCorrectedOnce(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        self::assertSame(0, (new MisregisteredMigrations($connection))->repair(), 'no version table yet');

        $connection->executeStatement('CREATE TABLE doctrine_migration_versions (version TEXT PRIMARY KEY)');
        foreach (array_keys(MisregisteredMigrations::RENAMED) as $file) {
            $connection->insert('doctrine_migration_versions', ['version' => 'DoctrineMigrations\\' . $file]);
        }
        // one of them was already applied under its class name as well
        $connection->insert('doctrine_migration_versions', ['version' => 'DoctrineMigrations\Version20260507201904']);

        self::assertSame(6, (new MisregisteredMigrations($connection))->repair());
        self::assertSame(0, (new MisregisteredMigrations($connection))->repair());

        $recorded = $connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions ORDER BY version');
        $expected = array_map(
            static fn (string $class): string => 'DoctrineMigrations\\' . $class,
            array_values(MisregisteredMigrations::RENAMED),
        );
        sort($expected);
        self::assertSame($expected, $recorded);
    }
}
