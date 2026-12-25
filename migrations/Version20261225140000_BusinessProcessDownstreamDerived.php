<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * "Downstream" processes were a second list of the same dependency a consumer already names as its upstream.
 * Pairs only on the downstream side (A feeds B) are written to B's upstream list, then the downstream table is
 * dropped; the page still shows the downstream processes, now derived from the upstream lists. Nothing is lost.
 * Re-runnable: nothing happens when the table is already gone.
 */
final class Version20261225140000_BusinessProcessDownstreamDerived extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Business process: downstream list derived from upstream (copy missing pairs, drop the table)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('business_process_dependencies_downstream')) {
            return;
        }
        if ($schema->hasTable('business_process_dependencies_upstream')) {
            $this->addSql(
                'INSERT INTO business_process_dependencies_upstream (process_id, upstream_process_id) '
                . 'SELECT d.downstream_process_id, d.process_id FROM business_process_dependencies_downstream d '
                . 'WHERE d.process_id <> d.downstream_process_id AND NOT EXISTS (SELECT 1 FROM business_process_dependencies_upstream x '
                . 'WHERE x.process_id = d.downstream_process_id AND x.upstream_process_id = d.process_id)'
            );
        }
        $this->addSql('DROP TABLE business_process_dependencies_downstream');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Downstream processes are derived from the upstream lists now.');
    }
}
