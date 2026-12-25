<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Service\Compliance\Iso22301Rekey;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use DoctrineMigrations\Version20261225100000_Iso22301ClauseNumbers;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The ISO 22301 clause correction moves an assessment WITH its substance: the fulfilment stays on the same
 * row id while the clause number changes; the chain 8.3.2 -> 8.3.3 -> 8.3.4 -> 8.3.5 does not trip the
 * unique key; the row without a clause of its own (old 8.2.3 "Time frames") stays as LEGACY-… when
 * referenced and goes when not.
 */
final class Iso22301ClauseNumbersMigrationTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE compliance_framework (id INTEGER PRIMARY KEY, code VARCHAR(50))');
        $this->db->executeStatement('CREATE TABLE compliance_requirement (id INTEGER PRIMARY KEY, framework_id INTEGER NOT NULL, requirement_id VARCHAR(50) NOT NULL, title VARCHAR(255) NOT NULL DEFAULT \'\', description CLOB NOT NULL DEFAULT \'\', category VARCHAR(100), priority VARCHAR(50) NOT NULL DEFAULT \'high\', UNIQUE (framework_id, requirement_id))');
        $this->db->executeStatement('CREATE TABLE fulfilment (id INTEGER PRIMARY KEY, requirement_id INTEGER NOT NULL REFERENCES compliance_requirement (id), percentage INTEGER NOT NULL)');
        $this->db->executeStatement("INSERT INTO compliance_framework (id, code) VALUES (1, 'ISO-22301'), (2, 'DORA')");
    }

    private function row(int $id, string $requirementId, int $framework = 1): void
    {
        $this->db->executeStatement(
            'INSERT INTO compliance_requirement (id, framework_id, requirement_id, title, description) VALUES (?, ?, ?, ?, ?)',
            [$id, $framework, $requirementId, 'old title', 'old description'],
        );
    }

    private function migrate(): void
    {
        require_once __DIR__ . '/../../../migrations/Version20261225100000_Iso22301ClauseNumbers.php';
        $migration = new Version20261225100000_Iso22301ClauseNumbers($this->db, new NullLogger());
        $migration->up($this->db->createSchemaManager()->introspectSchema());
        foreach ($migration->getSql() as $query) {
            $this->db->executeStatement($query->getStatement(), $query->getParameters());
        }
    }

    private function idOf(int $id): ?string
    {
        $v = $this->db->fetchOne('SELECT requirement_id FROM compliance_requirement WHERE id = ?', [$id]);

        return $v === false ? null : (string) $v;
    }

    #[Test]
    public function fulfilment_stays_on_its_row_while_the_clause_number_changes(): void
    {
        $this->row(1, 'ISO22301-8.2.2');
        $this->row(2, 'ISO22301-8.2.3'); // time frames: no clause, referenced
        $this->row(3, 'ISO22301-8.2.4'); // risk assessment -> 8.2.3
        $this->row(4, 'ISO22301-8.3.2'); // selection -> 8.3.3
        $this->row(5, 'ISO22301-8.3.3'); // resources -> 8.3.4
        $this->row(6, 'ISO22301-8.3.4'); // protection -> 8.3.5
        $this->row(7, 'ISO22301-8.4.4');
        $this->row(8, 'ISO22301-8.2.3', 2); // another framework, same id: untouched
        $this->db->executeStatement('INSERT INTO fulfilment (id, requirement_id, percentage) VALUES (1, 3, 70), (2, 4, 55), (3, 2, 30)');

        $this->migrate();

        self::assertSame('ISO22301-8.2.2', $this->idOf(1));
        self::assertSame('ISO22301-8.2.3', $this->idOf(3));
        self::assertSame('ISO22301-8.3.3', $this->idOf(4));
        self::assertSame('ISO22301-8.3.4', $this->idOf(5));
        self::assertSame('ISO22301-8.3.5', $this->idOf(6));
        self::assertSame('ISO22301-8.4.4', $this->idOf(7));
        self::assertSame('ISO22301-8.2.3', $this->idOf(8), 'only the ISO-22301 framework is touched');
        self::assertSame(3, (int) $this->db->fetchOne('SELECT requirement_id FROM fulfilment WHERE id = 1'), 'fulfilment still on its row');
        self::assertSame(70, (int) $this->db->fetchOne('SELECT percentage FROM fulfilment WHERE id = 1'), 'no value touched');

        self::assertSame(Iso22301Rekey::legacyId('ISO22301-8.2.3'), $this->idOf(2));
        self::assertStringStartsWith('ENTFALLEN', (string) $this->db->fetchOne('SELECT description FROM compliance_requirement WHERE id = 2'));
    }

    #[Test]
    public function an_unreferenced_row_without_clause_is_removed(): void
    {
        $this->row(2, 'ISO22301-8.2.3');
        $this->row(3, 'ISO22301-8.2.4');

        $this->migrate();

        self::assertNull($this->idOf(2));
        self::assertSame('ISO22301-8.2.3', $this->idOf(3));
    }

    #[Test]
    public function an_instance_without_the_framework_is_left_alone(): void
    {
        $this->db->executeStatement("DELETE FROM compliance_framework WHERE code = 'ISO-22301'");
        $this->row(8, 'ISO22301-8.2.3', 2);

        $this->migrate();

        self::assertSame('ISO22301-8.2.3', $this->idOf(8));
    }
}
