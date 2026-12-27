<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * NIS-2 applicability check (BSIG § 28): entity type, balance sheet total and critical-facility flag on the registration profile.
 */
final class Version20261227010000_Nis2ApplicabilityFields extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'nis2_registration_profile: nis2_entity_type, affected_balance_sheet_eur, operates_critical_facility';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('nis2_registration_profile');
        if (!$table->hasColumn('nis2_entity_type')) {
            $table->addColumn('nis2_entity_type', 'string', ['length' => 20, 'notnull' => false]);
        }
        if (!$table->hasColumn('affected_balance_sheet_eur')) {
            $table->addColumn('affected_balance_sheet_eur', 'decimal', ['precision' => 15, 'scale' => 2, 'notnull' => false]);
        }
        if (!$table->hasColumn('operates_critical_facility')) {
            $table->addColumn('operates_critical_facility', 'boolean', ['default' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('nis2_registration_profile');
        foreach (['nis2_entity_type', 'affected_balance_sheet_eur', 'operates_critical_facility'] as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }
}
