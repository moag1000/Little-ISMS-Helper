<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Command\SeedIsoPolicyTemplatesCommand;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Merges information classification, information transfer, mobile working, asset management and human resources
 * security into the staff policy ("Richtlinie zum Umgang mit Informationen und Werten", template acceptable_use) since
 * 2026-12-06
 * ({@see SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS}). Retires every listed template row (idempotent, like
 * Version20261206000000) and gives each receiving template the controls, approval chain, functions and
 * works-council flag of its catalogue row, so that an existing installation approves and maps the merged text like a
 * fresh one. Generated documents are not touched: the suggestion "Richtlinie zusammengelegt" proposes the rest.
 * Data only.
 */
final class Version20261206220000_MergeStaffPolicyTemplates extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Classification, transfer, mobile, asset and HR policy templates merged into the staff policy';
    }

    public function up(Schema $schema): void
    {
        $retired = array_map(
            fn (string $topic): string => $this->connection->quote(SeedIsoPolicyTemplatesCommand::STANDARD . '.' . $topic),
            array_keys(SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS),
        );
        $this->addSql(sprintf(
            "UPDATE policy_template SET is_active = FALSE, status = 'archived' WHERE key_name IN (%s)",
            implode(', ', $retired),
        ));

        $receiving = array_unique(array_column(SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS, 'into'));
        foreach (SeedIsoPolicyTemplatesCommand::TEMPLATES as $row) {
            if (!\in_array($row['topic'], $receiving, true)) {
                continue;
            }
            $this->addSql(
                'UPDATE policy_template SET linked_annex_a_controls = ?, approval_chain = ?, affected_functions = ?, '
                . 'requires_works_council_evidence = ?, norm_ref = ? WHERE key_name = ?',
                [
                    json_encode($row['linked_annex_a_controls'], JSON_THROW_ON_ERROR),
                    json_encode($row['approval_chain'], JSON_THROW_ON_ERROR),
                    json_encode($row['affected_functions'], JSON_THROW_ON_ERROR),
                    $row['requires_works_council_evidence'],
                    $row['norm_ref'],
                    $row['key'],
                ],
                [
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::STRING,
                    ParameterType::BOOLEAN,
                    ParameterType::STRING,
                    ParameterType::STRING,
                ],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql(
            "UPDATE policy_template SET is_active = TRUE, status = 'published' WHERE key_name IN "
            . "('iso27001.information_classification', 'iso27001.information_transfer', 'iso27001.mobile_device', "
            . "'iso27001.asset_management', 'iso27001.hr_security')",
        );
    }
}
