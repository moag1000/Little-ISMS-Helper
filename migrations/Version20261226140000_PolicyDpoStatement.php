<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The data protection officer's statement on a policy with privacy text is kept on the document itself,
 * like the DPIA consultation: when, by whom, the text, and a hash of the policy text it was given on.
 */
final class Version20261226140000_PolicyDpoStatement extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'document: DPO statement before policy approval (at, by, text, body hash)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('document');
        if (!$table->hasColumn('dpo_statement_at')) {
            $table->addColumn('dpo_statement_at', 'datetime_immutable', ['notnull' => false]);
            $table->addColumn('dpo_statement_by_id', 'integer', ['notnull' => false]);
            $table->addColumn('dpo_statement', 'text', ['notnull' => false]);
            $table->addColumn('dpo_statement_body_hash', 'string', ['length' => 64, 'notnull' => false]);
            $table->addIndex(['dpo_statement_by_id'], 'IDX_D8698A762DAE6E7C');
            $table->addForeignKeyConstraint('users', ['dpo_statement_by_id'], ['id'], ['onDelete' => 'SET NULL'], 'fk_document_dpo_statement_by');
        }
    }

    public function down(Schema $schema): void
    {
        throw new \RuntimeException('Irreversible: the statements are records of what the data protection officer advised.');
    }
}
