<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA register B_07.01 (assessment of the ICT services): the assessment fields of the supplier that the
 * existing data does not carry. Existing suppliers start empty; the register export names the gaps.
 */
final class Version20261226200000_SupplierDoraAssessment extends AbstractMigration
{
    private const COLUMNS = [
        'dora_substitutability' => 'VARCHAR(20) DEFAULT NULL',
        'dora_substitutability_reason' => 'VARCHAR(20) DEFAULT NULL',
        'dora_reintegration' => 'VARCHAR(20) DEFAULT NULL',
        'dora_alternatives_identified' => 'TINYINT(1) DEFAULT NULL',
        'dora_alternatives' => 'VARCHAR(255) DEFAULT NULL',
    ];

    public function getDescription(): string
    {
        return 'Add DORA assessment fields to supplier (register template B_07.01)';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('supplier') ? $schema->getTable('supplier') : null;
        foreach (self::COLUMNS as $column => $definition) {
            if ($table !== null && $table->hasColumn($column)) {
                continue;
            }
            $this->addSql(sprintf('ALTER TABLE supplier ADD %s %s', $column, $definition));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE supplier DROP COLUMN %s', $column));
        }
    }
}
