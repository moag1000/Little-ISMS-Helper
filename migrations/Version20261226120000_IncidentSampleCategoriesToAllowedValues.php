<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The sample incidents used categories the form does not offer (phishing, malware, data_loss, system_failure,
 * unauthorized_access), so the list showed the raw translation key and editing matched no choice. The fixture
 * now uses the allowed values; rows loaded earlier are moved to the closest one. Only these exact old values are
 * touched (the entity only allows the six values), nothing else.
 */
final class Version20261226120000_IncidentSampleCategoriesToAllowedValues extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Incident: move sample categories that the form does not offer to allowed values';
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('incident')) {
            return;
        }
        $this->addSql("UPDATE incident SET category = 'security_incident' WHERE category IN ('phishing', 'malware', 'unauthorized_access')");
        $this->addSql("UPDATE incident SET category = 'data_breach' WHERE category = 'data_loss'");
        $this->addSql("UPDATE incident SET category = 'system_outage' WHERE category = 'system_failure'");
    }

    public function down(Schema $schema): void
    {
        // The old values were invalid; there is nothing to restore.
    }
}
