<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A crisis team's plans lived in two lists: the team form wrote `crisis_team_bcp`, the plan page read
 * `bc_plan_crisis_team`. Pairs only in the old table are copied into the plan's list, then the old table is
 * dropped — nothing is lost, and the team page and the plan page show the same teams from now on.
 * Re-runnable: nothing happens when the old table is already gone.
 */
final class Version20261225120000_CrisisTeamPlansOneList extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Crisis team <-> plans: one list (copy crisis_team_bcp into bc_plan_crisis_team, drop the old table)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('crisis_team_bcp')) {
            return;
        }
        if ($schema->hasTable('bc_plan_crisis_team')) {
            $this->addSql(
                'INSERT INTO bc_plan_crisis_team (business_continuity_plan_id, crisis_team_id) '
                . 'SELECT t.business_continuity_plan_id, t.crisis_team_id FROM crisis_team_bcp t '
                . 'WHERE NOT EXISTS (SELECT 1 FROM bc_plan_crisis_team x '
                . 'WHERE x.business_continuity_plan_id = t.business_continuity_plan_id AND x.crisis_team_id = t.crisis_team_id)'
            );
        }
        $this->addSql('DROP TABLE crisis_team_bcp');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The plans of a crisis team live in one list now.');
    }
}
