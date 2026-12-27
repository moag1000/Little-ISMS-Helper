<?php

declare(strict_types=1);

namespace App\Tests\Instance;

use App\Tests\Instance\Probe\BrowserMerge;
use App\Tests\Instance\Probe\CoverageCheck;
use App\Tests\Instance\Probe\ServerLogDigest;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * W14, F-A1: the instance's green must mean "measured enough". These cases are the mutation table of
 * {@see CoverageCheck} and of the nightly report (tests/Instance/bin/report.php): a run that stopped at "login failed"
 * (0 cells, no failure counted) was green before; it must be red.
 */
final class CoverageCheckTest extends TestCase
{
    #[Test]
    public function aResultThatStatesNoCoverageIsRed(): void
    {
        self::assertNotSame([], CoverageCheck::failures('rest', ['ok' => true, 'numbers' => ['cells' => 900]]));
        self::assertNotSame([], CoverageCheck::failures('rest', ['ok' => true, 'numbers' => ['cells' => 900], 'expect' => []]));
    }

    #[Test]
    public function aNumberBelowTheExpectationOrMissingIsRed(): void
    {
        $expect = ['cells' => 500, 'sessions' => 16];
        self::assertSame([], CoverageCheck::failures('rest', ['numbers' => ['cells' => 500, 'sessions' => 16], 'expect' => $expect]));
        self::assertCount(1, CoverageCheck::failures('rest', ['numbers' => ['cells' => 0, 'sessions' => 16], 'expect' => $expect]));
        self::assertCount(1, CoverageCheck::failures('rest', ['numbers' => ['cells' => 900], 'expect' => $expect]));
        self::assertCount(2, CoverageCheck::failures('rest', ['numbers' => [], 'expect' => $expect]));
    }

    #[Test]
    public function theBrowserShardsAddUpAndAMissingShardIsRed(): void
    {
        $part = static fn (int $pages, int $max, int $min, array $failures = []): array => [
            'expect' => ['pagesChecked' => $pages], 'ok' => $failures === [], 'failures' => $failures, 'failureCount' => count($failures),
            'numbers' => ['pagesChecked' => $pages, 'axeRuns' => 2 * $pages, 'pagesListed' => 34, 'dashboardQueriesMax' => $max, 'dashboardQueriesMin' => $min, 'myDayQueriesMin' => 0],
            'matrix' => ['queries' => ['dashboard' => ['a' => $max]]], 'axe' => [], 'reflow' => [],
        ];
        $merged = BrowserMerge::merge([1 => $part(250, 500, 470), 2 => $part(264, 540, 480, ['x'])]);
        self::assertSame(514, $merged['expect']['pagesChecked']);
        self::assertSame(514, $merged['numbers']['pagesChecked']);
        self::assertSame(34, $merged['numbers']['pagesListed'], 'page count of the list is not summed');
        self::assertSame(540, $merged['numbers']['dashboardQueriesMax']);
        self::assertSame(470, $merged['numbers']['dashboardQueriesMin']);
        self::assertSame(0, $merged['numbers']['myDayQueriesMin'], 'no shard measured the page: stays 0 (not measured)');
        self::assertFalse($merged['ok']);
        self::assertSame(1, $merged['failureCount']);

        $missing = BrowserMerge::merge([1 => $part(250, 500, 470), 2 => null]);
        self::assertFalse($missing['ok'], 'a shard without a result file is a failure');
        self::assertSame(250, $missing['expect']['pagesChecked']);
    }

    #[Test]
    public function theServerLogDigestNamesTheExceptionAndTheTopOfTheStack(): void
    {
        $log = implode("\n", [
            '[2026-12-25T10:00:00.1+00:00] request.CRITICAL: Uncaught PHP Exception App\\Foo\\BarException: "Boom 17" at /app/src/Foo.php line 42 {"exception":"[object] (App\\Foo\\BarException(code: 0): Boom 17 at /app/src/Foo.php:42)',
            '[stacktrace]',
            '#0 /app/src/Controller/ComplianceController.php(282): App\\Foo->run()',
            '#1 {main}',
            '"}',
            '[2026-12-25T10:00:01.1+00:00] request.WARNING: 404 not found',
            '[2026-12-25T10:00:02.1+00:00] request.CRITICAL: Uncaught PHP Exception App\\Foo\\BarException: "Boom 18" at /app/src/Foo.php line 42 {"exception":"x',
        ]);
        $text = implode("\n", ServerLogDigest::digest($log));
        self::assertStringContainsString('2×', $text, 'two entries of one error are one group with a count');
        self::assertStringContainsString('BarException', $text);
        self::assertStringContainsString('ComplianceController.php(282)', $text, 'the top of the stack is in the summary');
        self::assertStringNotContainsString('404 not found', $text, 'warnings are not errors');
        self::assertSame([], ServerLogDigest::digest('[2026-12-25 10:00:00] request.INFO: fine'));
    }

    #[Test]
    public function everyResultFileASpecWritesIsReadByTheReport(): void
    {
        // C2 (sweep W17): `policy.json` was written for weeks and never read, so a red policy flow stayed invisible.
        $report = (string) file_get_contents(__DIR__ . '/bin/report.php');
        $written = [];
        foreach ([...glob(__DIR__ . '/browser/*.ts') ?: [], ...glob(__DIR__ . '/Probe/*.php') ?: [], __DIR__ . '/ux_report.py'] as $file) {
            preg_match_all("/results['\"]?,\s*['\"](\\w+)\\.json/", (string) file_get_contents($file), $m);
            array_push($written, ...$m[1]);
        }
        self::assertNotSame([], $written, 'the discovery found no result file at all');
        foreach (array_unique($written) as $probe) {
            self::assertMatchesRegularExpression("/'" . $probe . "' =>/", $report, sprintf('%s.json is written but report.php does not list "%s"', $probe, $probe));
        }
    }

    #[Test]
    public function theReportTurnsAnEmptyButFailureFreeRunRed(): void
    {
        $dir = sys_get_temp_dir() . '/w14-report-' . bin2hex(random_bytes(3));
        mkdir($dir . '/results', 0775, true);
        foreach (['rest', 'mcp', 'write', 'runtime', 'browser', 'modals', 'policy', 'ux'] as $probe) {
            file_put_contents($dir . "/results/$probe.json", json_encode([
                'probe' => $probe, 'ok' => true, 'failures' => [], 'failureCount' => 0,
                'numbers' => ['cells' => 0, 'pagesChecked' => 0], 'expect' => ['cells' => 0, 'pagesChecked' => 0], 'matrix' => [],
            ]));
        }
        $run = static fn (): array => (static function (string $dir): array {
            exec(sprintf('INSTANCE_DIR=%s %s %s 2>&1', escapeshellarg($dir), escapeshellarg(PHP_BINARY), escapeshellarg(dirname(__DIR__, 2) . '/tests/Instance/bin/report.php')), $out, $code);

            return [$code, implode("\n", $out)];
        })($dir);

        [$code] = $run();
        self::assertSame(0, $code, 'everything measured at its expectation is green');

        // The browser probe that visited nothing although 70 checks were expected: the old run was green here.
        $browser = json_decode((string) file_get_contents($dir . '/results/browser.json'), true);
        $browser['expect']['pagesChecked'] = 70;
        file_put_contents($dir . '/results/browser.json', json_encode($browser));
        [$code, $text] = $run();
        self::assertSame(1, $code);
        self::assertStringContainsString('COVERAGE browser: "pagesChecked" is 0', $text);
    }
}
