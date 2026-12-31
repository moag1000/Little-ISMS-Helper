<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Leitung given to oneself as the only person of an organisation (#1753): when more accounts join, a hint asks to
 * review the split (#1758). The two columns say that the role was self-granted and that it was confirmed since.
 * Existing accounts keep NULL: nobody is reminded of a grant the system did not see.
 */
final class Version20261231100000_UserTopManagementSelfGrantNote extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'users: top_management_self_granted_at, top_management_split_confirmed_at';
    }

    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('users');
        foreach (['top_management_self_granted_at', 'top_management_split_confirmed_at'] as $column) {
            if (!$table->hasColumn($column)) {
                $table->addColumn($column, 'datetime_immutable', ['notnull' => false]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('users');
        foreach (['top_management_self_granted_at', 'top_management_split_confirmed_at'] as $column) {
            if ($table->hasColumn($column)) {
                $table->dropColumn($column);
            }
        }
    }
}
