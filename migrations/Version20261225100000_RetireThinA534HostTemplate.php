<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retires the GDPR template "A.5.34 cross-reference host" (gdpr.iso_a534_thin_host). The generator no longer writes it:
 * the document listed twelve procedures it never created and old legal claims (a DPO veto), A.5.34 is carried by the ISO
 * policy "Richtlinie zum Datenschutz und zu rechtlichen Anforderungen" (iso27001.privacy_pii). Documents already
 * generated are not touched; archive them on the document page. Data only.
 */
final class Version20261225100000_RetireThinA534HostTemplate extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Retire the A.5.34 cross-reference host policy template';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE policy_template SET is_active = FALSE, status = 'archived' WHERE key_name = 'gdpr.iso_a534_thin_host'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE policy_template SET is_active = TRUE, status = 'published' WHERE key_name = 'gdpr.iso_a534_thin_host'");
    }
}
