<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S44: DORA initial notification counts from the classification as major (Delegated Regulation (EU) 2025/301
 * Art. 5). The time is stamped by the save that sets the classification; incidents classified before keep NULL
 * ("not recorded", deadline = 24 h after detection as before) until someone enters the time with a reason on the
 * incident page — no value is guessed, nothing existing changes.
 */
final class Version20261204200000_DoraMajorClassifiedAt extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Incidents: dora_major_classified_at (start of the DORA initial-notification deadline)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('incident')->hasColumn('dora_major_classified_at')) {
            $this->addSql('ALTER TABLE incident ADD dora_major_classified_at DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE incident DROP dora_major_classified_at');
    }
}
