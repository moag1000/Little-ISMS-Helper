<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The ISO 27001 requirement catalogue carries exactly the 93 Annex A controls of ISO/IEC 27001:2022
 * with the numbers and titles of ISO/IEC 27002:2022 (table of contents of the publisher preview,
 * VDE Verlag, checked 2026-12-05). `tests/Fixtures/iso27001_2022_annex_a.txt` is that list; a
 * catalogue row with a wrong title or a missing / extra control turns this red.
 */
final class Iso27001CatalogueMatchesStandardTest extends TestCase
{
    /** Short form the standard's own table uses for one title, accepted for the catalogue's long form. */
    private const array ACCEPTED_LONG_FORMS = [
        'A.5.34' => 'Privacy and protection of personally identifiable information',
    ];

    /** @return array<string, string> number => title */
    private static function standard(): array
    {
        $controls = [];
        foreach (file(__DIR__ . '/../Fixtures/iso27001_2022_annex_a.txt', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) as $line) {
            [$number, $title] = explode(' ', $line, 2);
            $controls[$number] = $title;
        }

        return $controls;
    }

    /** @return array<string, string> number => title as the loader writes it */
    private static function catalogue(string $loader = 'LoadIso27001RequirementsCommand'): array
    {
        $source = (string) file_get_contents(__DIR__ . '/../../src/Command/' . $loader . '.php');
        $pattern = $loader === 'LoadIso27001AnnexAFullCommand'
            ? "/'(A\\.\\d+\\.\\d+)'\\s*=>\\s*'([^']*)'/"
            : "/'id' => '(A\\.\\d+\\.\\d+)', 'title' => '([^']*)'/";
        preg_match_all($pattern, $source, $matches, \PREG_SET_ORDER);
        $controls = [];
        foreach ($matches as $match) {
            $controls[$match[1]] = $match[2];
        }

        return $controls;
    }

    /** @return iterable<string, array{string}> */
    public static function loaders(): iterable
    {
        yield 'requirements loader' => ['LoadIso27001RequirementsCommand'];
        yield 'annex A full loader' => ['LoadIso27001AnnexAFullCommand'];
    }

    #[Test]
    #[DataProvider('loaders')]
    public function catalogueHasExactlyTheNinetyThreeControlsOfTheStandard(string $loader): void
    {
        $standard = self::standard();
        $catalogue = self::catalogue($loader);

        self::assertCount(93, $standard, 'reference list is the 93 controls of Annex A');
        self::assertSame([], array_values(array_diff_key($standard, $catalogue)), 'controls missing in the catalogue');
        self::assertSame([], array_values(array_diff_key($catalogue, $standard)), 'catalogue controls the standard does not have');
    }

    #[Test]
    #[DataProvider('loaders')]
    public function catalogueTitlesMatchTheStandard(string $loader): void
    {
        $standard = self::standard();
        $wrong = [];
        foreach (self::catalogue($loader) as $number => $title) {
            $expected = $standard[$number] ?? null;
            if ($expected !== null && strcasecmp($title, $expected) !== 0 && (self::ACCEPTED_LONG_FORMS[$number] ?? null) !== $title) {
                $wrong[$number] = sprintf('catalogue "%s" / standard "%s"', $title, $expected);
            }
        }

        self::assertSame([], $wrong);
    }
}
