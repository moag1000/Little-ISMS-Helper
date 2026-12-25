<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Command\LoadIso22301RequirementsCommand;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The shipped ISO-22301 catalogue must carry the clause numbers and titles of ISO 22301:2019: every
 * requirement id is a clause of the pinned outline, every outline clause the catalogue claims has the
 * same title (a "General (...)" label for the x.1 clauses is allowed), and every outline clause is covered.
 * Outline only, no normative text (fixtures/frameworks/iso22301-2019-outline.json).
 */
final class Iso22301CatalogueOutlineTest extends TestCase
{
    /** @return array<string, string> clause number => title of the catalogue */
    private function catalogue(): array
    {
        $command = new LoadIso22301RequirementsCommand($this->createStub(EntityManagerInterface::class));
        $rows = (new \ReflectionMethod($command, 'getIso22301Requirements'))->invoke($command);
        $out = [];
        foreach ($rows as $row) {
            $out[substr((string) $row['id'], strlen('ISO22301-'))] = (string) $row['title'];
        }

        return $out;
    }

    /** @return array<string, string> */
    private function outline(): array
    {
        $json = json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/frameworks/iso22301-2019-outline.json'), true, 8, \JSON_THROW_ON_ERROR);

        return $json['clauses'];
    }

    private static function norm(string $title): string
    {
        return str_replace('business continuity management system', 'bcms', mb_strtolower(trim($title)));
    }

    #[Test]
    public function catalogue_and_outline_name_the_same_clauses(): void
    {
        self::assertSame([], array_values(array_diff(array_keys($this->catalogue()), array_keys($this->outline()))), 'catalogue clause not in ISO 22301:2019');
        self::assertSame([], array_values(array_diff(array_keys($this->outline()), array_keys($this->catalogue()))), 'ISO 22301:2019 clause missing in catalogue');
    }

    #[Test]
    public function every_title_is_the_title_of_its_clause(): void
    {
        foreach ($this->catalogue() as $number => $title) {
            $official = self::norm($this->outline()[$number]);
            $ours = self::norm($title);
            if ($official === 'general') {
                self::assertStringStartsWith('general', $ours, "clause $number");
                continue;
            }
            self::assertSame($official, $ours, "clause $number: catalogue title differs from ISO 22301:2019");
        }
    }
}
