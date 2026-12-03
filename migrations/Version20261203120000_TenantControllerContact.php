<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * W13: the controller's contact data for the Art. 30 register (e-mail, phone, legal
 * representative). Existing organisations start empty; the register shows the gap
 * until an admin fills Admin > Organisation > Datenschutz.
 */
final class Version20261203120000_TenantControllerContact extends AbstractMigration
{
    private const COLUMNS = [
        'controller_email' => 'VARCHAR(255) DEFAULT NULL',
        'controller_phone' => 'VARCHAR(50) DEFAULT NULL',
        'legal_representative' => 'VARCHAR(255) DEFAULT NULL',
    ];

    public function getDescription(): string
    {
        return 'Add controller_email, controller_phone, legal_representative to tenant (Art. 30 DSGVO)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('tenant') ? $schema->getTable('tenant') : null;
        foreach (self::COLUMNS as $column => $definition) {
            if ($table !== null && $table->hasColumn($column)) {
                continue;
            }
            $this->addSql(sprintf('ALTER TABLE tenant ADD %s %s', $column, $definition));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE tenant DROP %s', $column));
        }
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }
}
