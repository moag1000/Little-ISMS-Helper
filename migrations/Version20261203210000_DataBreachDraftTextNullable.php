<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S43: a data breach draft made from an incident (UI, REST, MCP, import) only knows what the incident
 * records. The three Art. 33 (3) texts the DPO completes later must be allowed to be empty, otherwise the
 * draft insert fails on NOT NULL and the 72 h reporting duty never starts. Completeness stays checked
 * by DataBreach::isComplete() and the form's NotBlank.
 */
final class Version20261203210000_DataBreachDraftTextNullable extends AbstractMigration
{
    private const COLUMNS = ['breach_nature', 'likely_consequences', 'measures_taken'];

    public function getDescription(): string
    {
        return 'Make data_breach.breach_nature, likely_consequences, measures_taken nullable (draft from incident)';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $column) {
            $this->addSql(sprintf('ALTER TABLE data_breach MODIFY %s LONGTEXT DEFAULT NULL', $column));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::COLUMNS as $column) {
            $this->addSql(sprintf("UPDATE data_breach SET %s = '' WHERE %s IS NULL", $column, $column));
            $this->addSql(sprintf('ALTER TABLE data_breach MODIFY %s LONGTEXT NOT NULL', $column));
        }
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
