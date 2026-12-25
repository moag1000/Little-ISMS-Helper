<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Risk: `last_review_date` = day of the last confirmed periodic review. `review_date` is the next one;
 * the detail page showed it as "Letzte Überprüfung". Existing risks start empty ("noch nicht überprüft").
 */
final class Version20261225120000_RiskLastReviewDate extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Risk: last_review_date (day of the last confirmed review)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('risk')->hasColumn('last_review_date')) {
            $this->addSql('ALTER TABLE risk ADD last_review_date DATE DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        if ($schema->getTable('risk')->hasColumn('last_review_date')) {
            $this->addSql('ALTER TABLE risk DROP last_review_date');
        }
    }
}
