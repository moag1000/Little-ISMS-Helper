<?php

declare(strict_types=1);

namespace App\Service\Setup;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\DateImmutableType;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\DateTimeType;
use Doctrine\DBAL\Types\DateType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Rows an installation needs from the first minute and that otherwise only migrations write: security
 * settings (MFA for privileged roles), policy and notification templates, sector bundles, system roles.
 *
 * The setup wizard builds the schema from the entity metadata and marks every migration as executed, so
 * none of their INSERTs ever ran there. The file is exported from a migrated database
 * (`scripts/deployment/installation_defaults.php --write`); CI compares it with the migration chain, so a
 * migration that seeds or changes such a row fails the build until the file is exported again.
 *
 * References are stored by natural key, never by id. A table is left alone as soon as one of its rows
 * exists: what an administrator removed does not come back.
 */
final class InstallationDefaults
{
    public const string FILE = 'fixtures/installation_defaults.json';

    private const string NOW = '@now';

    /**
     * Table => natural key and references (column => referenced table), in insert order.
     *
     * @var array<string, array{key: list<string>, refs: array<string, string>}>
     */
    public const array TABLES = [
        'system_settings' => ['key' => ['category', 'setting_key'], 'refs' => []],
        'permissions' => ['key' => ['name'], 'refs' => []],
        'roles' => ['key' => ['name'], 'refs' => []],
        'role_permissions' => [
            'key' => ['role_id', 'permission_id'],
            'refs' => ['role_id' => 'roles', 'permission_id' => 'permissions'],
        ],
        'policy_template' => ['key' => ['key_name'], 'refs' => ['superseded_by_id' => 'policy_template']],
        'industry_preset_bundle' => ['key' => ['bundle_key'], 'refs' => []],
        'notification_template' => ['key' => ['template_key'], 'refs' => []],
        'fte_calibration_constant' => ['key' => ['operation_type'], 'refs' => []],
    ];

    /** Tables migrations fill that a fresh installation deliberately does not get from here. */
    public const array NOT_EXPORTED = [
        'compliance_framework' => 'Empty shells without requirements; the wizard loads the chosen catalogues in full.',
        'doctrine_migration_versions' => 'Written by DatabaseProvisioner.',
    ];

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /** Fresh installation: everything, security settings included. @return int rows written */
    public function seedFreshInstallation(): int
    {
        return $this->seed(array_keys(self::TABLES));
    }

    /**
     * Installation the wizard created before the defaults existed: catalogues only. Security settings change
     * how people sign in, so an existing instance decides about them itself (Admin > Settings).
     *
     * @return int rows written
     */
    public function seedMissingCatalogues(): int
    {
        return $this->seed(array_values(array_diff(array_keys(self::TABLES), ['system_settings'])));
    }

    /**
     * The seedable rows of the connected database in the format of the file.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function export(): array
    {
        $export = [];
        foreach (self::TABLES as $table => ['refs' => $refs]) {
            $dates = [];
            foreach ($this->connection->createSchemaManager()->introspectTable($table)->getColumns() as $column) {
                $type = $column->getType();
                if ($type instanceof DateTimeType || $type instanceof DateTimeImmutableType
                    || $type instanceof DateType || $type instanceof DateImmutableType) {
                    $dates[] = $column->getName();
                }
            }
            $rows = [];
            foreach ($this->connection->fetchAllAssociative(sprintf('SELECT * FROM %s', $table)) as $row) {
                unset($row['id']);
                foreach ($dates as $column) {
                    $row[$column] = $row[$column] === null ? null : self::NOW;
                }
                foreach ($refs as $column => $target) {
                    $row[$column] = $row[$column] === null ? null : $this->keyOf($target, (int) $row[$column]);
                }
                $rows[$this->rowKey($table, $row)] = $row;
            }
            ksort($rows, \SORT_STRING);
            $export[$table] = array_values($rows);
        }

        return $export;
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function file(): array
    {
        return json_decode(
            (string) file_get_contents($this->projectDir . '/' . self::FILE),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );
    }

    /** @param list<string> $tables */
    private function seed(array $tables): int
    {
        $data = $this->file();

        return $this->connection->transactional(function () use ($tables, $data): int {
            $written = 0;
            foreach ($tables as $table) {
                $rows = $data[$table];
                if (!$this->hasAny($table, $rows)) {
                    $written += $this->insert($table, $rows);
                }
            }

            return $written;
        });
    }

    /** @param list<array<string, mixed>> $rows */
    private function hasAny(string $table, array $rows): bool
    {
        foreach ($rows as $row) {
            $criteria = [];
            foreach (self::TABLES[$table]['key'] as $column) {
                $target = self::TABLES[$table]['refs'][$column] ?? null;
                $criteria[$column] = $target === null ? $row[$column] : $this->idOf($target, (string) $row[$column]);
            }
            if (in_array(null, $criteria, true)) {
                continue;
            }
            $where = implode(' AND ', array_map(static fn (string $c): string => $c . ' = ?', array_keys($criteria)));
            if ($this->connection->fetchOne(
                sprintf('SELECT 1 FROM %s WHERE %s', $table, $where),
                array_values($criteria),
            ) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @param list<array<string, mixed>> $rows */
    private function insert(string $table, array $rows): int
    {
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $refs = self::TABLES[$table]['refs'];
        $later = [];
        foreach ($rows as $row) {
            $key = $this->rowKey($table, $row);
            foreach ($row as $column => $value) {
                if ($value === self::NOW) {
                    $row[$column] = $now;
                } elseif ($value !== null && isset($refs[$column])) {
                    if ($refs[$column] === $table) {
                        $later[$key][$column] = (string) $value; // the referenced row may come after this one
                        $row[$column] = null;
                    } else {
                        $row[$column] = $this->idOf($refs[$column], (string) $value);
                    }
                }
            }
            $this->connection->insert($table, $row);
        }
        foreach ($later as $key => $columns) {
            foreach ($columns as $column => $value) {
                $this->connection->update(
                    $table,
                    [$column => $this->idOf($refs[$column] ?? throw new \App\Exception\InvalidArgument\InvalidArgumentException('Unknown reference column ' . $column, 'column'), $value)],
                    [self::TABLES[$table]['key'][0] => $key],
                );
            }
        }

        return count($rows);
    }

    /** @param array<string, mixed> $row */
    private function rowKey(string $table, array $row): string
    {
        return implode('|', array_map(static fn (string $c): string => (string) $row[$c], self::TABLES[$table]['key']));
    }

    private function keyOf(string $table, int $id): string
    {
        return (string) $this->connection->fetchOne(
            sprintf('SELECT %s FROM %s WHERE id = ?', self::TABLES[$table]['key'][0], $table),
            [$id],
        );
    }

    private function idOf(string $table, string $key): ?int
    {
        $id = $this->connection->fetchOne(
            sprintf('SELECT id FROM %s WHERE %s = ?', $table, self::TABLES[$table]['key'][0]),
            [$key],
        );

        return $id === false ? null : (int) $id;
    }
}
