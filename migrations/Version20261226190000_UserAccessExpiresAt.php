<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A user account can carry a time limit (external auditor): after that moment it can no longer sign in.
 */
final class Version20261226190000_UserAccessExpiresAt extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'users: access_expires_at (time-limited accounts)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('users');
        if (!$table->hasColumn('access_expires_at')) {
            $table->addColumn('access_expires_at', 'datetime_immutable', ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        throw new \RuntimeException('Irreversible: expiry dates are the record of why an account stopped working.');
    }
}
