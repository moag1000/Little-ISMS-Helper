<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A business process had a second, unused upstream list (`business_process_dependencies`) beside the one the form
 * and the process page use (`business_process_dependencies_upstream`). Pairs only in the unused table are copied
 * into the used one, then it is dropped — nothing is lost. Re-runnable: nothing happens when it is already gone.
 */
final class Version20261225130000_BusinessProcessUpstreamOneList extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Business process: one upstream list (copy business_process_dependencies, drop it)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('business_process_dependencies')) {
            return;
        }
        if ($schema->hasTable('business_process_dependencies_upstream')) {
            $this->addSql(
                'INSERT INTO business_process_dependencies_upstream (process_id, upstream_process_id) '
                . 'SELECT t.process_id, t.depends_on_id FROM business_process_dependencies t '
                . 'WHERE t.process_id <> t.depends_on_id AND NOT EXISTS (SELECT 1 FROM business_process_dependencies_upstream x '
                . 'WHERE x.process_id = t.process_id AND x.upstream_process_id = t.depends_on_id)'
            );
        }
        $this->addSql('DROP TABLE business_process_dependencies');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('A process has one upstream list now.');
    }
}
