<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Consents whose withdrawal was written but whose status step failed (reason missing, #1650) read "revoked"
 * in the fields and "active" in the status: processing would have counted as allowed. The withdrawal wins.
 */
final class Version20261227020000_ConsentHalfRevoked extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'consent: status revoked where a withdrawal is recorded but the status is still active';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE consent SET status = 'revoked' WHERE is_revoked IS TRUE AND status = 'active'");
    }

    public function down(Schema $schema): void
    {
        // Data repair, not reversible: a withdrawal stays a withdrawal.
    }
}
