<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S44 follow-up: trust service providers (NIS-2 Art. 23 (4) subparagraph 2: incident notification within 24 h)
 * and the latest updated DORA intermediate report (RTS 2025/301 Art. 5 (1) (c): anchor of the final report).
 * Both start empty/false — nothing existing changes until an organisation sets the flag or a report is recorded.
 */
final class Version20261205000000_ReportingDeadlineRest extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tenant: nis2_trust_service_provider; Incident: dora_intermediate_updated_at';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->getTable('tenant')->hasColumn('nis2_trust_service_provider')) {
            $this->addSql('ALTER TABLE tenant ADD nis2_trust_service_provider TINYINT(1) DEFAULT 0 NOT NULL');
        }
        if (!$schema->getTable('incident')->hasColumn('dora_intermediate_updated_at')) {
            $this->addSql('ALTER TABLE incident ADD dora_intermediate_updated_at DATETIME DEFAULT NULL');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tenant DROP nis2_trust_service_provider');
        $this->addSql('ALTER TABLE incident DROP dora_intermediate_updated_at');
    }
}
