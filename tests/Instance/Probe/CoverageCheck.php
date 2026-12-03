<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * The probe's check of itself (W14): a result is only worth its green when it measured enough. Every probe states in
 * `expect` the least a complete run reaches (cells, calls, pages, scenarios — computed from the run's own inputs); a
 * number below it, a missing number or a result without any statement is a failure of its own. Before this, a run
 * that ended at "login failed" had 0 cells and stayed red only because failures were counted.
 */
final class CoverageCheck
{
    /**
     * @param array<string, mixed> $result decoded `<probe>.json`
     * @return list<string>
     */
    public static function failures(string $probe, array $result): array
    {
        $expect = $result['expect'] ?? null;
        if (!is_array($expect) || $expect === []) {
            return [sprintf('%s: the result states no coverage (`expect`) — a green run could have measured nothing', $probe)];
        }
        $failures = [];
        $numbers = is_array($result['numbers'] ?? null) ? $result['numbers'] : [];
        foreach ($expect as $key => $least) {
            $actual = $numbers[$key] ?? null;
            if (!is_numeric($actual)) {
                $failures[] = sprintf('COVERAGE %s: "%s" was not measured (expected at least %s)', $probe, $key, $least);
            } elseif ($actual < $least) {
                $failures[] = sprintf('COVERAGE %s: "%s" is %s, a complete run reaches at least %s', $probe, $key, $actual, $least);
            }
        }

        return $failures;
    }
}
