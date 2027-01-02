<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * A migration that changes or deletes rows runs once on every installation, on data nobody chose: rows that are in
 * use (a foreign key that restricts the delete), rows a person edited by hand, rows that are already right. Green on
 * an empty database proves none of it (#1171, #1718). So every such migration, from the cut-off on, is named in a test
 * that runs it against rows of those kinds.
 *
 * Older migrations are not listed here: they ran. The rule starts with the first migration after this test.
 */
final class DataChangingMigrationHasATestTest extends TestCase
{
    /** Migrations with a version below this were written before the rule and are not held to it. */
    private const string FROM_VERSION = '20270102000000';

    private const string DATA_STATEMENT = '~\b(DELETE\s+FROM|UPDATE\s+`?\w+`?\s+SET|TRUNCATE\s+TABLE)\b~i';

    #[Test]
    public function everyDataChangingMigrationFromTheCutOffIsNamedInATest(): void
    {
        $root = \dirname(__DIR__, 2);
        $tests = '';
        foreach ((new Finder())->files()->in($root . '/tests')->name('*.php')->notPath('Migrations/DataChangingMigrationHasATestTest.php') as $file) {
            $tests .= $file->getContents();
        }

        $untested = [];
        foreach ((new Finder())->files()->in($root . '/migrations')->name('Version*.php') as $file) {
            if (!preg_match('~^Version(\d{14})~', $file->getFilename(), $version) || $version[1] < self::FROM_VERSION) {
                continue;
            }
            if (!preg_match(self::DATA_STATEMENT, $file->getContents())) {
                continue;
            }
            $class = $file->getBasename('.php');
            if (!str_contains($tests, $class)) {
                $untested[] = $class;
            }
        }

        self::assertSame([], $untested, "Migrations that change or delete rows without a test that runs them on rows in use and rows edited by hand (name the migration class in that test):\n" . implode("\n", $untested));
    }

    #[Test]
    public function theStatementPatternSeesTheStatementsItIsMeantFor(): void
    {
        self::assertSame(1, preg_match(self::DATA_STATEMENT, "\$this->addSql('DELETE FROM compliance_mapping WHERE x = 1');"));
        self::assertSame(1, preg_match(self::DATA_STATEMENT, "\$this->addSql('UPDATE `user` SET a = 1');"));
        self::assertSame(0, preg_match(self::DATA_STATEMENT, "\$this->addSql('ALTER TABLE user ADD x INT');"));
    }
}
