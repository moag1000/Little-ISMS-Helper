<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * S46: every audit-log row names its chain (`chain_id`: organisation id, 0 = instance chain) and the signature
 * format it was signed with (`hmac_version`). Rows written so far stay version 1 (their signature cannot change);
 * new rows are version 2 and verified strictly. The chain id is backfilled from the organisation so the
 * chains of existing rows do not move. Re-runnable: columns and index are added only when missing.
 */
final class Version20261224230000_AuditLogChainId extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Audit log: chain_id and hmac_version for the strict chain (S46)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('audit_log');
        if (!$table->hasColumn('chain_id')) {
            $this->addSql('ALTER TABLE audit_log ADD chain_id INT DEFAULT 0 NOT NULL');
        }
        if (!$table->hasColumn('hmac_version')) {
            $this->addSql('ALTER TABLE audit_log ADD hmac_version SMALLINT DEFAULT 1 NOT NULL');
        }
        $this->addSql('UPDATE audit_log SET chain_id = COALESCE(tenant_id, 0) WHERE hmac_version = 1 AND chain_id = 0');
        if (!$table->hasIndex('idx_audit_chain')) {
            $this->addSql('CREATE INDEX idx_audit_chain ON audit_log (chain_id, id)');
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('audit_log');
        if ($table->hasIndex('idx_audit_chain')) {
            $this->addSql('DROP INDEX idx_audit_chain ON audit_log');
        }
    }
}
