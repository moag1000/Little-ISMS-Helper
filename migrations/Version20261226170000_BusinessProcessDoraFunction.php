<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA register B_06.01 (functions): the assessment of a function on the business process.
 * Existing processes start as "not a register function"; nothing is guessed.
 */
final class Version20261226170000_BusinessProcessDoraFunction extends AbstractMigration
{
    private const COLUMNS = [
        'dora_function' => 'TINYINT(1) DEFAULT 0 NOT NULL',
        'dora_licensed_activity' => 'VARCHAR(20) DEFAULT NULL',
        'dora_critical_or_important' => 'TINYINT(1) DEFAULT NULL',
        'dora_criticality_reasons' => 'VARCHAR(300) DEFAULT NULL',
        'dora_last_assessment_at' => 'DATE DEFAULT NULL',
        'dora_discontinuation_impact' => 'VARCHAR(10) DEFAULT NULL',
    ];

    public function getDescription(): string
    {
        return 'Add DORA function fields to business_process (register template B_06.01)';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('business_process') ? $schema->getTable('business_process') : null;
        foreach (self::COLUMNS as $column => $definition) {
            if ($table !== null && $table->hasColumn($column)) {
                continue;
            }
            $this->addSql(sprintf('ALTER TABLE business_process ADD %s %s', $column, $definition));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE business_process DROP COLUMN %s', $column));
        }
    }
}
