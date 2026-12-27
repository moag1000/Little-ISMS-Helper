<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Two organisation columns that nothing read and no page could edit: financial_year_start_month and
 * api_rate_limit_per_minute. A backup file that still carries them is restored without them.
 */
final class Version20261227030000_DropUnusedTenantColumns extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'tenant: drop unused financial_year_start_month and api_rate_limit_per_minute';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('tenant');
        foreach (['financial_year_start_month', 'api_rate_limit_per_minute'] as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('tenant');
        if (!$table->hasColumn('financial_year_start_month')) {
            $table->addColumn('financial_year_start_month', 'smallint', ['notnull' => false, 'default' => 1]);
        }
        if (!$table->hasColumn('api_rate_limit_per_minute')) {
            $table->addColumn('api_rate_limit_per_minute', 'integer', ['notnull' => false, 'default' => 600]);
        }
    }
}
