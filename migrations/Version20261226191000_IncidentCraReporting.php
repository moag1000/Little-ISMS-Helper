<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Cyber Resilience Act Art. 14: manufacturer flag on the organisation, the CRA assessment and the report times on
 * the incident. Existing records start empty: no incident becomes a CRA case on its own.
 */
final class Version20261226191000_IncidentCraReporting extends AbstractMigration
{
    private const array COLUMNS = [
        'tenant' => ['cra_manufacturer' => 'TINYINT(1) DEFAULT 0 NOT NULL'],
        'incident' => [
            'cra_kind' => 'VARCHAR(40) DEFAULT NULL',
            'cra_measure_available_at' => 'DATETIME DEFAULT NULL',
            'cra_early_warning_reported_at' => 'DATETIME DEFAULT NULL',
            'cra_notification_reported_at' => 'DATETIME DEFAULT NULL',
            'cra_final_report_submitted_at' => 'DATETIME DEFAULT NULL',
        ],
    ];

    public function getDescription(): string
    {
        return 'Add CRA Art. 14 fields: tenant.cra_manufacturer and the CRA assessment and report times on incident';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $tableName => $columns) {
            $table = $schema->hasTable($tableName) ? $schema->getTable($tableName) : null;
            foreach ($columns as $column => $definition) {
                if ($table !== null && $table->hasColumn($column)) {
                    continue;
                }
                $this->addSql(sprintf('ALTER TABLE %s ADD %s %s', $tableName, $column, $definition));
            }
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as $tableName => $columns) {
            foreach (array_keys($columns) as $column) {
                $this->addSql(sprintf('ALTER TABLE %s DROP %s', $tableName, $column));
            }
        }
    }
}
