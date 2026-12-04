<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Parallel editing: every entity with an edit form gets the `lock_version` column
 * (App\Entity\Trait\VersionedTrait), so a second save of a stale form is refused instead of
 * overwriting. Existing rows start at 0. Re-runnable: tables or columns already there are skipped.
 */
final class Version20261204220000_VersionColumnForEditableEntities extends AbstractMigration
{
    private const TABLES = [
        'bsi_2004_exercise_log',
        'nis2_registration_profile',
        'BusinessProcess',
        'ComplianceFramework',
        'ComplianceRequirement',
        'Control',
        'ISMSContext',
        'Location',
        'Person',
        'RiskAppetite',
        'action_items',
        'asset_sub_type',
        'crisis_teams',
        'custom_report',
        'department',
        'dora_data_flow',
        'dora_exit_plan',
        'dora_subcontractor',
        'identity_provider',
        'identity_provider_role_mapping',
        'incident_sla_config',
        'isms_register_entry',
        'kpi_threshold_config',
        'notification_channel',
        'notification_rule',
        'recurring_duty',
        'risk_approval_config',
        'risk_incident_link',
        'roadmap_groups',
        'roadmap_tasks',
        'scheduled_report',
        'supplier_criticality_level',
        'tag',
        'teams',
        'tenant_branding',
        'users',
    ];

    public function getDescription(): string
    {
        return 'lock_version column on the remaining editable entities (parallel editing)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        foreach (self::TABLES as $name) {
            if (!$schema->hasTable($name) || $schema->getTable($name)->hasColumn('lock_version')) {
                continue;
            }
            $schema->getTable($name)->addColumn('lock_version', 'integer', ['default' => 0]);
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::TABLES as $name) {
            if ($schema->hasTable($name) && $schema->getTable($name)->hasColumn('lock_version')) {
                $schema->getTable($name)->dropColumn('lock_version');
            }
        }
    }
}
