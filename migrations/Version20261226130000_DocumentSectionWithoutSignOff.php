<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Policy sections carry no sign-off of their own any more: the policy is approved as a whole and the data
 * protection officer's statement is recorded before that. The sign-off service was never reachable (no controller,
 * no job called it), so no section ever left `draft`; the text of every section (content_snapshot) stays untouched.
 */
final class Version20261226130000_DocumentSectionWithoutSignOff extends AbstractMigration
{
    private const array DROPPED = [
        'status', 'lock_version', 'approved_at', 'approved_by_user_id', 'rejected_at', 'rejected_by_user_id',
        'rejection_reason', 'approval_role', 'edit_locked', 'authored_by_user_id',
    ];

    public function getDescription(): string
    {
        return 'document_section: drop the per-section sign-off columns (text stays)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('document_section')) {
            return;
        }
        $table = $schema->getTable('document_section');

        foreach ($table->getForeignKeys() as $foreignKey) {
            if (array_intersect($foreignKey->getLocalColumns(), self::DROPPED) !== []) {
                $table->dropForeignKey((string) $foreignKey->getObjectName()?->toString());
            }
        }
        foreach ($table->getIndexes() as $index) {
            if (!$index->isPrimary() && array_intersect($index->getColumns(), self::DROPPED) !== []) {
                $table->dropIndex($index->getObjectName()->toString());
            }
        }
        foreach (self::DROPPED as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The sign-off columns held no data (the flow was unreachable).');
    }
}
