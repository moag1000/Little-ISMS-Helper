<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1769: "65.4 %" next to "65,4 %" — a percentage is written by fa_percent, in the notation of the page. */
final class PercentNotationTest extends TestCase
{
    /** Files whose number is read by a script or sits in a Markdown guide. */
    private const EXEMPT = ['admin/policy_style/_tab_branding.html.twig', 'mris/audit_report_pdf.html.twig'];

    #[Test]
    public function noTemplateBuildsAPercentageFromRoundOrNumberFormat(): void
    {
        $found = [];
        $root = \dirname(__DIR__, 2) . '/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if (!str_ends_with((string) $file, '.twig')) {
                continue;
            }
            $rel = substr((string) $file, \strlen($root) + 1);
            if (\in_array($rel, self::EXEMPT, true)) {
                continue;
            }
            foreach (file((string) $file) as $no => $line) {
                if (preg_match("/\\|(round|number_format)(\\([^)]*\\))?\\s*(~\\s*' ?%'|\\}\\}\\s?%)/", $line)) {
                    $found[] = $rel . ':' . ($no + 1);
                }
            }
        }

        self::assertSame([], $found, 'use |fa_percent instead of round/number_format plus a percent sign');
    }

    /** #1831: "65.4%" on a German page — a value with a percent sign glued on by the template prints the raw number. */
    #[Test]
    public function noTemplateGluesAPercentSignOntoARawValue(): void
    {
        $found = [];
        $root = \dirname(__DIR__, 2) . '/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if (!str_ends_with((string) $file, '.twig')) {
                continue;
            }
            $rel = substr((string) $file, \strlen($root) + 1);
            if (\in_array($rel, self::EXEMPT, true)) {
                continue;
            }
            foreach (file((string) $file) as $no => $line) {
                // a CSS length in a style attribute is not text on the page
                if (preg_match("/~\\s*' ?%'|\\}\\}\\s?%/", $line) && !preg_match('/[\\s"]--[\\w-]+:|width:/', $line)) {
                    $found[] = $rel . ':' . ($no + 1);
                }
            }
        }

        self::assertSame([], $found, 'use |fa_percent instead of gluing a percent sign onto a value');
    }

    /** Output that reads the same in every language: a chart series for a script, not a number on the page. */
    private const DECIMALS_FOR_SCRIPTS = ['compliance/mapping_quality/dashboard.html.twig'];

    /** #1769: "32.5 Tage" and "1.234,50" on an English page: a number on the page is written by fa_number, fa_percent or fa_money. */
    #[Test]
    public function noTemplatePrintsADecimalNumberFromRoundOrNumberFormat(): void
    {
        $found = [];
        $root = \dirname(__DIR__, 2) . '/templates';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root)) as $file) {
            if (!str_ends_with((string) $file, '.twig')) {
                continue;
            }
            $rel = substr((string) $file, \strlen($root) + 1);
            if (\in_array($rel, [...self::EXEMPT, ...self::DECIMALS_FOR_SCRIPTS], true)) {
                continue;
            }
            foreach (file((string) $file) as $no => $line) {
                if (preg_match('/\{\{[^}]*\|\s*(round|number_format)\(\s*[1-9]/', $line)) {
                    $found[] = $rel . ':' . ($no + 1);
                }
            }
        }

        self::assertSame([], $found, 'print decimals with |fa_number, |fa_percent or |fa_money');
    }
}
