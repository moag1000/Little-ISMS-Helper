<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Control: "essential for small organisations" is read from the control id (SmallBusinessEssentials), not from a
 * flag nobody set. The column was filled by a console command that nothing called, so the SoA filter was empty
 * on every installation. Nothing is lost: where the command had run, the flag held exactly what the id list gives.
 */
final class Version20261225150000_ControlEssentialByIdNotFlag extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Control: drop the unused essential_for_small_business flag (derived from the control id)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if ($schema->getTable('control')->hasColumn('essential_for_small_business')) {
            $this->addSql('ALTER TABLE control DROP essential_for_small_business');
        }
    }

    public function down(Schema $schema): void
    {
        if (!$schema->getTable('control')->hasColumn('essential_for_small_business')) {
            $this->addSql('ALTER TABLE control ADD essential_for_small_business BOOLEAN DEFAULT false NOT NULL');
        }
    }
}
