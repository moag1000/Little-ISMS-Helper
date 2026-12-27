<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A new risk no longer starts with a residual risk of 1 x 1 (#1660): "not assessed" is its own state (null).
 * Existing rows keep their values; nothing is rewritten.
 */
final class Version20261227040000_RiskResidualNullable extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'risk: residual probability and impact may be empty (not assessed)';
    }

    /**
     * The Schema API below becomes ALTER TABLE; MariaDB commits that implicitly, so Doctrine's savepoint must not
     * be opened (#1694: later writes in the same process failed with "SAVEPOINT DOCTRINE_2 does not exist").
     */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('risk');
        $table->getColumn('residual_probability')->setNotnull(false)->setDefault(null);
        $table->getColumn('residual_impact')->setNotnull(false)->setDefault(null);
    }

    public function down(Schema $schema): void
    {
        // Not reversible without inventing values for unassessed risks.
    }
}
