<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * A password typed by somebody else must be changed at the first sign-in (#1759). Existing accounts get false:
 * nobody is locked out by the update.
 */
final class Version20261231110000_UserPasswordChangeRequired extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'users: password_change_required';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('users');
        if (!$table->hasColumn('password_change_required')) {
            $table->addColumn('password_change_required', 'boolean', ['notnull' => true, 'default' => false]);
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('users');
        if ($table->hasColumn('password_change_required')) {
            $table->dropColumn('password_change_required');
        }
    }
}
