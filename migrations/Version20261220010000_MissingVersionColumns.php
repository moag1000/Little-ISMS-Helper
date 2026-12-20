<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Version20261204220000 named four tables by their entity class (`BusinessProcess`) instead of the table
 * (`business_process`) and skipped them, so instances updated through migrations lack `lock_version` there
 * and every read of these records fails. Re-runnable: a column already there (Quick-Fix reconcile, fresh
 * installation) is skipped. A missing table is an error, not a skip.
 */
final class Version20261220010000_MissingVersionColumns extends AbstractMigration
{
    private const TABLES = ['business_process', 'compliance_framework', 'compliance_requirement', 'risk_appetite'];

    public function getDescription(): string
    {
        return 'lock_version on business processes, frameworks, requirements and risk appetite (missed in 4.2.0)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $name) {
            $table = $schema->getTable($name);
            if (!$table->hasColumn('lock_version')) {
                $table->addColumn('lock_version', 'integer', ['default' => 1]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        // The columns belong to Version20261204220000; dropping them would break the application again.
    }
}
