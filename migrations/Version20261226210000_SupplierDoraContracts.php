<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * DORA register: the contract is the key of the contract templates, so a provider can have several. The contract
 * fields move from the supplier row into supplier_dora_contract (one row per supplier that had any of them, with the
 * supplier's contract dates), the supported functions into supplier_dora_contract_function; the old columns and the
 * old join table are dropped.
 */
final class Version20261226210000_SupplierDoraContracts extends AbstractMigration
{
    /** supplier column => contract column */
    private const MOVED = [
        'dora_contract_reference' => 'reference',
        'dora_arrangement_type' => 'arrangement_type',
        'dora_annual_cost' => 'annual_cost',
        'dora_service_type' => 'service_type',
        'dora_notice_days_entity' => 'notice_days_entity',
        'dora_notice_days_provider' => 'notice_days_provider',
        'dora_governing_law_country' => 'governing_law_country',
        'dora_service_country' => 'service_country',
        'dora_data_stored' => 'data_stored',
        'dora_data_storage_country' => 'data_storage_country',
        'dora_data_management_country' => 'data_management_country',
        'dora_data_sensitivity' => 'data_sensitivity',
        'dora_reliance' => 'reliance',
        'dora_substitutability' => 'substitutability',
        'dora_substitutability_reason' => 'substitutability_reason',
        'dora_reintegration' => 'reintegration',
        'dora_alternatives_identified' => 'alternatives_identified',
        'dora_alternatives' => 'alternatives',
    ];

    public function getDescription(): string
    {
        return 'Move DORA contract fields from supplier into supplier_dora_contract (several contracts per provider)';
    }

    /** DDL commits implicitly on MySQL/MariaDB and would invalidate the savepoint. */
    public function isTransactional(): bool
    {
        return false;
    }

    public function up(Schema $schema): void
    {
        if (!$schema->hasTable('supplier_dora_contract')) {
            $this->addSql('CREATE TABLE supplier_dora_contract (id INT AUTO_INCREMENT NOT NULL, tenant_id INT DEFAULT NULL, supplier_id INT NOT NULL, legacy_supplier_id INT DEFAULT NULL, start_date DATE DEFAULT NULL, end_date DATE DEFAULT NULL, reference VARCHAR(50) DEFAULT NULL, arrangement_type VARCHAR(20) DEFAULT NULL, annual_cost NUMERIC(20, 2) DEFAULT NULL, service_type VARCHAR(20) DEFAULT NULL, notice_days_entity INT DEFAULT NULL, notice_days_provider INT DEFAULT NULL, governing_law_country VARCHAR(2) DEFAULT NULL, service_country VARCHAR(2) DEFAULT NULL, data_stored TINYINT(1) DEFAULT NULL, data_storage_country VARCHAR(2) DEFAULT NULL, data_management_country VARCHAR(2) DEFAULT NULL, data_sensitivity VARCHAR(10) DEFAULT NULL, reliance VARCHAR(20) DEFAULT NULL, substitutability VARCHAR(20) DEFAULT NULL, substitutability_reason VARCHAR(20) DEFAULT NULL, reintegration VARCHAR(20) DEFAULT NULL, alternatives_identified TINYINT(1) DEFAULT NULL, alternatives VARCHAR(255) DEFAULT NULL, INDEX IDX_3008781F9033212A (tenant_id), INDEX IDX_3008781F2ADD6D8C (supplier_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
            $this->addSql('ALTER TABLE supplier_dora_contract ADD CONSTRAINT FK_3008781F9033212A FOREIGN KEY (tenant_id) REFERENCES tenant (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE supplier_dora_contract ADD CONSTRAINT FK_3008781F2ADD6D8C FOREIGN KEY (supplier_id) REFERENCES supplier (id) ON DELETE CASCADE');
            $this->addSql('CREATE TABLE supplier_dora_contract_function (supplier_dora_contract_id INT NOT NULL, business_process_id INT NOT NULL, INDEX IDX_DF371D1298065A81 (supplier_dora_contract_id), INDEX IDX_DF371D12BE61FDDF (business_process_id), PRIMARY KEY (supplier_dora_contract_id, business_process_id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci`');
            $this->addSql('ALTER TABLE supplier_dora_contract_function ADD CONSTRAINT FK_DF371D1298065A81 FOREIGN KEY (supplier_dora_contract_id) REFERENCES supplier_dora_contract (id) ON DELETE CASCADE');
            $this->addSql('ALTER TABLE supplier_dora_contract_function ADD CONSTRAINT FK_DF371D12BE61FDDF FOREIGN KEY (business_process_id) REFERENCES business_process (id) ON DELETE CASCADE');
        }

        $supplier = $schema->hasTable('supplier') ? $schema->getTable('supplier') : null;
        if ($supplier === null || !$supplier->hasColumn('dora_contract_reference')) {
            return; // already moved
        }

        $present = implode(' OR ', array_map(static fn (string $c): string => sprintf('s.%s IS NOT NULL', $c), array_keys(self::MOVED)));
        $this->addSql(sprintf(
            'INSERT INTO supplier_dora_contract (tenant_id, supplier_id, legacy_supplier_id, start_date, end_date, %s) SELECT s.tenant_id, s.id, s.id, s.contract_start_date, s.contract_end_date, %s FROM supplier s WHERE %s OR s.id IN (SELECT supplier_id FROM supplier_dora_function)',
            implode(', ', self::MOVED),
            implode(', ', array_map(static fn (string $c): string => 's.' . $c, array_keys(self::MOVED))),
            $present,
        ));
        if ($schema->hasTable('supplier_dora_function')) {
            $this->addSql('INSERT INTO supplier_dora_contract_function (supplier_dora_contract_id, business_process_id) SELECT c.id, f.business_process_id FROM supplier_dora_function f JOIN supplier_dora_contract c ON c.legacy_supplier_id = f.supplier_id');
            $this->addSql('DROP TABLE supplier_dora_function');
        }
        $this->addSql('ALTER TABLE supplier_dora_contract DROP COLUMN legacy_supplier_id');
        // The reason for a termination is not moved: ended contracts are not part of the register, and the register leaves it empty.
        foreach ([...array_keys(self::MOVED), 'dora_termination_reason'] as $column) {
            $this->addSql(sprintf('ALTER TABLE supplier DROP COLUMN %s', $column));
        }
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('The contract rows cannot be folded back into one per supplier; restore from backup.');
    }
}
