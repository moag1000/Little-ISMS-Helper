<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Invitation and password reset: a user holds the hash of one single-use link and its expiry.
 */
final class Version20261226210000_UserPasswordLink extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'users: password_link_hash, password_link_expires_at (invitation, password reset)';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('users');
        if (!$table->hasColumn('password_link_hash')) {
            $table->addColumn('password_link_hash', 'string', ['length' => 64, 'notnull' => false]);
        }
        if (!$table->hasColumn('password_link_expires_at')) {
            $table->addColumn('password_link_expires_at', 'datetime_immutable', ['notnull' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('users');
        if ($table->hasColumn('password_link_hash')) {
            $table->dropColumn('password_link_hash');
        }
        if ($table->hasColumn('password_link_expires_at')) {
            $table->dropColumn('password_link_expires_at');
        }
    }
}
