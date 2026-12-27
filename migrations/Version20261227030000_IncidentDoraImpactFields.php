<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Facts for the DORA major-incident suggestion (CDR 2024/1772 Art. 6, 9): shares, downtime, member states, access, reaction.
 */
final class Version20261227030000_IncidentDoraImpactFields extends AbstractMigration
{
    private const array DECIMALS = [
            'clients_share_percent',
            'counterparts_share_percent',
            'transactions_count_share_percent',
            'transactions_value_share_percent',
    ];
    private const array BOOLEANS = [
            'critical_functions_affected',
            'unauthorised_access_succeeded',
            'relevant_clients_affected',
            'public_or_client_reaction',
    ];
    private const array INTEGERS = [
            'service_downtime_minutes',
            'member_states_affected',
    ];

    public function getDescription(): string
    {
        return 'incident: ten optional DORA impact fields for the major-incident suggestion';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('incident');
        foreach (self::DECIMALS as $column) {
            if (!$table->hasColumn($column)) {
                $table->addColumn($column, 'decimal', ['precision' => 5, 'scale' => 2, 'notnull' => false]);
            }
        }
        foreach (self::BOOLEANS as $column) {
            if (!$table->hasColumn($column)) {
                $table->addColumn($column, 'boolean', ['notnull' => false]);
            }
        }
        foreach (self::INTEGERS as $column) {
            if (!$table->hasColumn($column)) {
                $table->addColumn($column, 'integer', ['notnull' => false]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('incident');
        foreach ([...self::DECIMALS, ...self::BOOLEANS, ...self::INTEGERS] as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }
}
