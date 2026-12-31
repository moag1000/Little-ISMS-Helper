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
}
