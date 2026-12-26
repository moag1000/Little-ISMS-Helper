<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA register B_02.01 to B_04.01: the contract with an ICT third-party provider on the supplier,
 * plus the functions the contract supports. Existing suppliers start empty; the register export names the gaps.
 */
final class Version20261226190000_SupplierDoraContract extends AbstractMigration
{
    private const COLUMNS = [
        'dora_contract_reference' => 'VARCHAR(50) DEFAULT NULL',
        'dora_arrangement_type' => 'VARCHAR(20) DEFAULT NULL',
        'dora_annual_cost' => 'NUMERIC(20, 2) DEFAULT NULL',
        'dora_service_type' => 'VARCHAR(20) DEFAULT NULL',
        'dora_termination_reason' => 'VARCHAR(20) DEFAULT NULL',
        'dora_notice_days_entity' => 'INT DEFAULT NULL',
        'dora_notice_days_provider' => 'INT DEFAULT NULL',
        'dora_governing_law_country' => 'VARCHAR(2) DEFAULT NULL',
        'dora_service_country' => 'VARCHAR(2) DEFAULT NULL',
        'dora_data_stored' => 'TINYINT(1) DEFAULT NULL',
        'dora_data_storage_country' => 'VARCHAR(2) DEFAULT NULL',
        'dora_data_management_country' => 'VARCHAR(2) DEFAULT NULL',
        'dora_data_sensitivity' => 'VARCHAR(10) DEFAULT NULL',
        'dora_reliance' => 'VARCHAR(20) DEFAULT NULL',
    ];

    public function getDescription(): string
    {
        return 'Add DORA contract fields and supported functions to supplier (register templates B_02.01 to B_04.01)';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        $table = $schema->hasTable('supplier') ? $schema->getTable('supplier') : null;
        foreach (self::COLUMNS as $column => $definition) {
            if ($table !== null && $table->hasColumn($column)) {
                continue;
            }
            $this->addSql(sprintf('ALTER TABLE supplier ADD %s %s', $column, $definition));
        }
        if (!$schema->hasTable('supplier_dora_function')) {
            $this->addSql('CREATE TABLE supplier_dora_function (supplier_id INT NOT NULL, business_process_id INT NOT NULL, INDEX IDX_1329467B2ADD6D8C (supplier_id), INDEX IDX_1329467BBE61FDDF (business_process_id), PRIMARY KEY (supplier_id, business_process_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
            $this->addSql('ALTER TABLE supplier_dora_function ADD CONSTRAINT FK_1329467B2ADD6D8C FOREIGN KEY (supplier_id) REFERENCES supplier (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE supplier_dora_function ADD CONSTRAINT FK_1329467BBE61FDDF FOREIGN KEY (business_process_id) REFERENCES business_process (id) ON DELETE CASCADE');
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE IF EXISTS supplier_dora_function');
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE supplier DROP COLUMN %s', $column));
        }
    }
}
