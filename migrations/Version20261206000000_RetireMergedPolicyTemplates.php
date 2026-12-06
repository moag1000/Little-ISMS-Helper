<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Command\SeedIsoPolicyTemplatesCommand;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retires the ISO 27001 policy templates whose topic was merged into another policy
 * ({@see SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS}: identity management and authentication information are part
 * of the access control policy since 2026-12-06). The rows stay for the documents generated from them; the wizard
 * offers only active templates. Generated documents are not touched: the suggestion "Richtlinie zusammengelegt"
 * proposes per organisation to generate the receiving policy and then to archive the merged one.
 * Data only, idempotent; re-running it (or a later copy for further merges) changes nothing that is already retired.
 */
final class Version20261206000000_RetireMergedPolicyTemplates extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Policy templates merged into another policy: inactive and archived';
    }

    public function up(Schema $schema): void
    {
        $keys = array_map(
            fn (string $topic): string => $this->connection->quote(SeedIsoPolicyTemplatesCommand::STANDARD . '.' . $topic),
            array_keys(SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS),
        );
        $this->addSql(sprintf(
            "UPDATE policy_template SET is_active = FALSE, status = 'archived' WHERE key_name IN (%s)",
            implode(', ', $keys),
        ));
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "UPDATE policy_template SET is_active = TRUE, status = 'published' WHERE key_name IN "
            . "('iso27001.identity_management', 'iso27001.authentication_information')",
        );
    }
}
