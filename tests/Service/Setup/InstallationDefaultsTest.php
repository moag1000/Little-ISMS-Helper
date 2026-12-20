<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\Setup\InstallationDefaults;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * An installation made by the setup wizard starts with the rows only migrations used to write.
 * That the file equals the migrations is checked in CI (scripts/deployment/installation_defaults.php --check).
 */
final class InstallationDefaultsTest extends TestCase
{
    private Connection $connection;
    private InstallationDefaults $defaults;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->defaults = new InstallationDefaults($this->connection, dirname(__DIR__, 3));
        foreach ($this->defaults->file() as $table => $rows) {
            $columns = array_map(
                static fn (string $c): string => str_ends_with($c, '_at') ? $c . ' DATETIME' : $c . ' TEXT',
                array_keys($rows[0]),
            );
            $id = $table === 'role_permissions' ? '' : 'id INTEGER PRIMARY KEY AUTOINCREMENT, ';
            $this->connection->executeStatement(sprintf('CREATE TABLE %s (%s%s)', $table, $id, implode(', ', $columns)));
        }
    }

    #[Test]
    public function aFreshInstallationRequiresTheSecondFactorForPrivilegedRoles(): void
    {
        $this->defaults->seedFreshInstallation();

        $value = $this->connection->fetchOne(
            "SELECT value FROM system_settings WHERE category = 'security' AND setting_key = 'mfa_required_roles'",
        );
        self::assertSame(['ROLE_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_GROUP_CISO'], json_decode((string) $value, true));
    }

    #[Test]
    public function everyRowArrivesAndReferencesPointToTheRightRows(): void
    {
        // An id taken before the seed: references must not rely on counting from 1.
        $this->connection->insert('roles', ['name' => 'ROLE_CUSTOM']);

        $written = $this->defaults->seedFreshInstallation();

        self::assertSame(array_sum(array_map(count(...), $this->defaults->file())), $written);
        $this->connection->delete('roles', ['name' => 'ROLE_CUSTOM']);
        self::assertEquals($this->defaults->file(), $this->defaults->export());
    }

    #[Test]
    public function aSecondRunAddsNothingAndRemovedRowsStayRemoved(): void
    {
        $this->defaults->seedFreshInstallation();
        $key = $this->defaults->file()['policy_template'][0]['key_name'];
        $this->connection->delete('policy_template', ['key_name' => $key]);

        self::assertSame(0, $this->defaults->seedMissingCatalogues());
        self::assertFalse($this->connection->fetchOne('SELECT 1 FROM policy_template WHERE key_name = ?', [$key]));
    }

    #[Test]
    public function anExistingInstallationGetsTheCataloguesButKeepsItsSignInRules(): void
    {
        $this->defaults->seedMissingCatalogues();

        self::assertGreaterThan(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM policy_template'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM system_settings'));
    }
}
