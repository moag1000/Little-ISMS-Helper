<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Service\Compliance\DoraLevel2Rekey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DoctrineMigrations\Version20261204020000_DoraLevel2ArticleNumbersWave2;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Second catalogue correction (2024/1774, 2025/1190, 2024/1502, 2024/2956): a fulfilment keeps pointing at the
 * same row while its article id changes, rows without an article become LEGACY or go, a shifted chain does not
 * trip the unique key, and a catalogue loaded before the migration ran is not overwritten.
 */
final class DoraLevel2ArticleNumbersWave2MigrationTest extends TestCase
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
        require_once __DIR__ . '/../../../migrations/Version20261204020000_DoraLevel2ArticleNumbersWave2.php';
        $migration = new Version20261204020000_DoraLevel2ArticleNumbersWave2($this->db, new NullLogger());
        $migration->up($this->db->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->db->executeStatement($query->getStatement(), $query->getParameters());
        }
    }

    /** @return array<string, mixed> */
    private function byId(int $id): array
    {
        return $this->db->fetchAssociative('SELECT * FROM compliance_requirement WHERE id = ?', [$id]) ?: [];
    }

    #[Test]
    public function fulfilment_stays_on_its_row_while_the_article_id_changes(): void
    {
        $this->row(10, 'RTS-ICT-RMF-Art.20');   // access control -> real Art. 21
        $this->row(11, 'RTS-ICT-RMF-Art.21');   // incident policy -> 22 (chain through the unique key)
        $this->row(12, 'RTS-ICT-RMF-Art.1');    // "subject matter": no such article, referenced
        $this->row(13, 'RTS-ICT-RMF-Art.30');   // "final provisions": unreferenced, removed
        $this->row(14, 'RTS-ICT-RMF-Art.2');    // overall risk profile -> Art. 1 (target held by row 12, which leaves)
        $this->row(15, 'ITS-Register-RT.02.01'); // -> B_02.01
        $this->row(16, 'RTS-TLPT-Art.5');       // preparation -> 9
        $this->row(17, 'RTS-ICT-RMF-SIMPL-Art.5'); // -> 30
        $this->db->executeStatement('INSERT INTO fulfilment (id, requirement_id, percentage) VALUES (1, 10, 80), (2, 12, 40), (3, 15, 60)');

        $this->migrate();

        self::assertSame('RTS-ICT-RMF-Art.21', $this->byId(10)['requirement_id']);
        self::assertStringContainsString('Art. 21 Access control', $this->byId(10)['title']);
        self::assertSame(10, (int) $this->db->fetchOne('SELECT requirement_id FROM fulfilment WHERE id = 1'));
        self::assertSame(80, (int) $this->db->fetchOne('SELECT percentage FROM fulfilment WHERE id = 1'), 'no value touched');
        self::assertSame('RTS-ICT-RMF-Art.22', $this->byId(11)['requirement_id']);
        self::assertSame('RTS-ICT-RMF-Art.1', $this->byId(14)['requirement_id']);

        $legacy = $this->byId(12);
        self::assertSame(DoraLevel2Rekey::legacyId('RTS-ICT-RMF-Art.1'), $legacy['requirement_id']);
        self::assertStringStartsWith('ENTFALLEN', $legacy['description']);
        self::assertSame([], $this->byId(13));

        self::assertSame('ITS-Register-B_02.01', $this->byId(15)['requirement_id']);
        self::assertSame(60, (int) $this->db->fetchOne('SELECT percentage FROM fulfilment WHERE id = 3'));
        self::assertSame('RTS-TLPT-Art.9', $this->byId(16)['requirement_id']);
        self::assertSame('RTS-ICT-RMF-SIMPL-Art.30', $this->byId(17)['requirement_id']);

        // real articles without an old row are inserted: RMF Art. 3, TLPT Art. 13, CTPP Art. 6, register B_99.01
        foreach (['RTS-ICT-RMF-Art.3', 'RTS-TLPT-Art.13', 'RTS-CTPP-Crit-Art.6', 'ITS-Register-B_99.01', 'RTS-ICT-RMF-SIMPL-Art.41'] as $id) {
            self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM compliance_requirement WHERE requirement_id = ?', [$id]), $id);
        }
        // wave 1 rows are not touched by this migration
        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM compliance_requirement WHERE requirement_id LIKE 'RTS-INC-CLASS-%'"));
    }

    #[Test]
    public function a_target_taken_by_a_row_that_stays_is_not_overwritten(): void
    {
        $this->row(20, 'RTS-TLPT-Art.13'); // old "final provisions": would move to Art. 17 ...
        $this->row(22, 'RTS-TLPT-Art.17'); // ... which a catalogue loaded before the migration already holds
        $this->row(23, 'RTS-CTPP-Crit-Art.7'); // maps to itself: untouched
        $this->db->executeStatement('INSERT INTO fulfilment (id, requirement_id, percentage) VALUES (1, 20, 50), (2, 22, 30)');

        $this->migrate();

        self::assertSame('RTS-TLPT-Art.17', $this->byId(22)['requirement_id'], 'the row already holding the id stays');
        self::assertSame(DoraLevel2Rekey::legacyId('RTS-TLPT-Art.13'), $this->byId(20)['requirement_id'], 'the old row is retired, not forced onto the id');
        self::assertSame(20, (int) $this->db->fetchOne('SELECT requirement_id FROM fulfilment WHERE id = 1'));
        self::assertSame(22, (int) $this->db->fetchOne('SELECT requirement_id FROM fulfilment WHERE id = 2'));
        self::assertSame('RTS-CTPP-Crit-Art.7', $this->byId(23)['requirement_id']);
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM compliance_requirement WHERE requirement_id = 'RTS-TLPT-Art.17'"));
    }

    #[Test]
    public function an_instance_without_level_two_rows_is_left_alone(): void
    {
        $this->row(1, 'DORA-5.1');
        $this->migrate();
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM compliance_requirement'));
    }
}
