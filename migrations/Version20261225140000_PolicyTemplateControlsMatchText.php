<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Command\SeedIsoPolicyTemplatesCommand;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The Annex A controls a policy template names must be the ones its text carries. The staff policy no longer names
 * A.8.20 to A.8.24 (its section only points to the IT operations and cryptography policies, which carry them), the IT
 * operations policy no longer names A.5.7 and A.5.28 (the incident policy carries them) but now carries A.8.6, A.8.34
 * and A.5.37, the access policy A.8.18, and the information security policy A.5.35 and A.5.36 (independent review,
 * compliance checks). Sets the controls of these templates to the catalogue values ({@see SeedIsoPolicyTemplatesCommand::TEMPLATES});
 * generated documents are not touched, the revision suggestion proposes the new wording. Data only, repeatable.
 */
final class Version20261225140000_PolicyTemplateControlsMatchText extends AbstractMigration
{
    private const TOPICS = ['top_level', 'access_control', 'secure_configuration', 'acceptable_use'];

    public function getDescription(): string
    {
        return 'Policy templates name the Annex A controls their text carries';
    }

    public function up(Schema $schema): void
    {
        foreach (SeedIsoPolicyTemplatesCommand::TEMPLATES as $row) {
            if (!\in_array($row['topic'], self::TOPICS, true)) {
                continue;
            }
            $this->addSql(
                'UPDATE policy_template SET linked_annex_a_controls = ? WHERE key_name = ?',
                [json_encode($row['linked_annex_a_controls'], JSON_THROW_ON_ERROR), $row['key']],
                [ParameterType::STRING, ParameterType::STRING],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The controls follow the text of the templates.');
    }
}
