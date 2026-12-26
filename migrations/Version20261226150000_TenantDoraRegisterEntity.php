<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA register B_01.01 / B_01.02: type of financial entity and total assets on the organisation.
 * Existing organisations start empty; the register export names the gap.
 */
final class Version20261226150000_TenantDoraRegisterEntity extends AbstractMigration
{
    private const COLUMNS = [
        'dora_entity_type' => 'VARCHAR(20) DEFAULT NULL',
        'dora_total_assets' => 'NUMERIC(20, 2) DEFAULT NULL',
    ];

    public function getDescription(): string
    {
        return 'Add dora_entity_type and dora_total_assets to tenant (DORA register B_01.01, B_01.02)';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('tenant') ? $schema->getTable('tenant') : null;
        foreach (self::COLUMNS as $column => $definition) {
            if ($table !== null && $table->hasColumn($column)) {
                continue;
            }
            $this->addSql(sprintf('ALTER TABLE tenant ADD %s %s', $column, $definition));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE tenant DROP COLUMN %s', $column));
        }
    }
}
