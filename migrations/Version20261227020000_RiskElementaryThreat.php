<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * BSI 200-3: a risk can name the elementary threat (G 0.1 to G 0.47) it assesses.
 */
final class Version20261227020000_RiskElementaryThreat extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'risk: elementary_threat_id (BSI 200-3 threat assessed by the risk)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('risk');
        if (!$table->hasColumn('elementary_threat_id')) {
            $table->addColumn('elementary_threat_id', 'integer', ['notnull' => false]);
            $table->addIndex(['elementary_threat_id'], 'IDX_7906D5417F06F30D');
            $table->addForeignKeyConstraint('elementary_threat', ['elementary_threat_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_7906D5417F06F30D');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('risk');
        if ($table->hasColumn('elementary_threat_id')) {
            $table->removeForeignKey('FK_7906D5417F06F30D');
            $table->dropIndex('IDX_7906D5417F06F30D');
            $table->dropColumn('elementary_threat_id');
        }
    }
}
