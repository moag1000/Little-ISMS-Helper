<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Service\Compliance\DoraLevel2Rekey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DoctrineMigrations\Version20261204010000_DoraLevel2ArticleNumbers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The catalogue correction must move a row's article number WITHOUT moving what hangs on it:
 * a fulfilment keeps pointing at the same row id, a referenced row without a real article stays
 * as LEGACY-…, an unreferenced one goes, and a swap (old Art.3 -> 5 while old Art.5 -> 8) does
 * not trip the unique key.
 */
final class DoraLevel2ArticleNumbersMigrationTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE compliance_framework (id INTEGER PRIMARY KEY, code VARCHAR(50))');
        $this->db->executeStatement('CREATE TABLE compliance_requirement (id INTEGER PRIMARY KEY, framework_id INTEGER NOT NULL, requirement_id VARCHAR(50) NOT NULL, title VARCHAR(255) NOT NULL DEFAULT \'\', description CLOB NOT NULL DEFAULT \'\', category VARCHAR(100), priority VARCHAR(50) NOT NULL DEFAULT \'high\', requirement_type VARCHAR(50) NOT NULL DEFAULT \'core\', created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME DEFAULT NULL, UNIQUE (framework_id, requirement_id))');
        $this->db->executeStatement('CREATE TABLE fulfilment (id INTEGER PRIMARY KEY, requirement_id INTEGER NOT NULL REFERENCES compliance_requirement (id), percentage INTEGER NOT NULL)');
        $this->db->executeStatement("INSERT INTO compliance_framework (id, code) VALUES (1, 'DORA')");
    }

    private function row(int $id, string $requirementId): void
    {
        $this->db->executeStatement(
            'INSERT INTO compliance_requirement (id, framework_id, requirement_id, title, description) VALUES (?, 1, ?, ?, ?)',
            [$id, $requirementId, 'old title', 'old description'],
        );
    }

    private function migrate(): void
    {
        require_once __DIR__ . '/../../../migrations/Version20261204010000_DoraLevel2ArticleNumbers.php';
        $migration = new Version20261204010000_DoraLevel2ArticleNumbers($this->db, new NullLogger());
        $migration->up($this->db->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->db->executeStatement($query->getStatement(), $query->getParameters());
        }
    }

    #[Test]
    public function fulfilment_stays_on_its_row_while_the_article_number_changes(): void
    {
        $this->row(10, 'RTS-INC-CLASS-Art.2');   // clients/counterparts -> real Art. 1
        $this->row(11, 'RTS-INC-CLASS-Art.1');   // "subject matter": no such article, referenced
        $this->row(12, 'RTS-INC-CLASS-Art.10');  // "recurrent": no such article, unreferenced
        $this->row(13, 'RTS-TPP-Policy-Art.3');  // -> 5
        $this->row(14, 'RTS-TPP-Policy-Art.5');  // -> 9 (swap chain through the unique key)
        $this->row(15, 'RTS-TPP-Policy-Art.9');  // -> 11
        $this->db->executeStatement('INSERT INTO fulfilment (id, requirement_id, percentage) VALUES (1, 10, 80), (2, 11, 40), (3, 13, 60)');

        $this->migrate();

        $byId = static fn (Connection $c, int $id): array => $c->fetchAssociative('SELECT * FROM compliance_requirement WHERE id = ?', [$id]) ?: [];
        self::assertSame('RTS-INC-CLASS-Art.1', $byId($this->db, 10)['requirement_id']);
        self::assertStringContainsString('Art. 1 Clients', $byId($this->db, 10)['title'], 'text refreshed from the loader');
        self::assertSame(10, (int) $this->db->fetchOne('SELECT requirement_id FROM fulfilment WHERE id = 1'), 'fulfilment still on the same row');
        self::assertSame(80, (int) $this->db->fetchOne('SELECT percentage FROM fulfilment WHERE id = 1'), 'no value touched');

        $legacy = $byId($this->db, 11);
        self::assertSame(DoraLevel2Rekey::legacyId('RTS-INC-CLASS-Art.1'), $legacy['requirement_id']);
        self::assertStringStartsWith('ENTFALLEN', $legacy['description']);
        self::assertSame([], $byId($this->db, 12), 'unreferenced invented article removed');

        self::assertSame('RTS-TPP-Policy-Art.5', $byId($this->db, 13)['requirement_id']);
        self::assertSame('RTS-TPP-Policy-Art.9', $byId($this->db, 14)['requirement_id']);
        self::assertSame('RTS-TPP-Policy-Art.11', $byId($this->db, 15)['requirement_id']);

        // real articles that had no row are inserted, e.g. CLASS Art. 9 (thresholds)
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM compliance_requirement WHERE requirement_id = 'RTS-INC-CLASS-Art.9'"));
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM compliance_requirement WHERE requirement_id = 'RTS-INC-CLASS-Art.8' AND id <> 10"));
    }

    #[Test]
    public function an_instance_without_level_two_rows_is_left_alone(): void
    {
        $this->row(1, 'DORA-5.1');
        $this->migrate();
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM compliance_requirement'));
    }
}
