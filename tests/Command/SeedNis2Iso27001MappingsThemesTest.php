<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\SeedNis2Iso27001MappingsCommand;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * #1711: the letters of Art. 21(2) follow the directive and the catalogue (d supply chain, f effectiveness,
 * g hygiene and training, h cryptography). A control of the wrong theme counted as full cover.
 */
final class SeedNis2Iso27001MappingsThemesTest extends TestCase
{
    /** @return array<string, list<string>> */
    private function targetsByLetter(): array
    {
        $byLetter = [];
        $rows = (new \ReflectionClass(SeedNis2Iso27001MappingsCommand::class))->newInstanceWithoutConstructor()->mappings();
        foreach ($rows as $row) {
            if (preg_match('/^NIS2-21\.2\.([a-j])$/', $row['source'], $m) === 1) {
                $byLetter[$m[1]][] = $row['target'];
            }
        }

        return $byLetter;
    }

    #[Test]
    public function theLettersCarryTheirOwnTheme(): void
    {
        $t = $this->targetsByLetter();

        self::assertSame(['A.5.19', 'A.5.20', 'A.5.21', 'A.5.22', 'A.5.23'], $t['d']);
        self::assertSame(['A.5.35', 'A.5.36'], $t['f']);
        self::assertSame(['A.6.3', 'A.8.7'], $t['g']);
        self::assertSame(['A.8.24'], $t['h']);
        self::assertContains('A.8.8', $t['e']);
        foreach (['A.6.1', 'A.6.2', 'A.6.4', 'A.6.5', 'A.6.6'] as $hr) {
            self::assertContains($hr, $t['i']);
        }
    }
}
