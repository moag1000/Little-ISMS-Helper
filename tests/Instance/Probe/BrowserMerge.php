<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * The browser probe runs in shards (PAGES_SHARD in pages.spec.ts), each writing `browser.<k>.json`. This adds the parts
 * up to the one `browser.json` the report reads: counts add, query extremes stay extremes, failures concatenate, and a
 * part that is missing is a failure of its own — the expectation (`pagesChecked`) is the sum of what every shard must
 * reach, so a shard that died halfway is red through the coverage check as well.
 */
final class BrowserMerge
{
    private const array MAX = ['myDayQueriesMax', 'dashboardQueriesMax', 'complianceQueriesMax'];
    private const array MIN = ['myDayQueriesMin', 'dashboardQueriesMin', 'complianceQueriesMin'];
    private const array SAME = ['pagesListed', 'pagesSkippedNoRecord'];

    /**
     * @param array<int, array<string, mixed>|null> $parts decoded `browser.<k>.json` by shard number, null = file missing
     * @return array<string, mixed>
     */
    public static function merge(array $parts): array
    {
        $out = ['probe' => 'browser', 'expect' => ['pagesChecked' => 0], 'ok' => true, 'failures' => [], 'failureCount' => 0, 'numbers' => [], 'matrix' => ['queries' => []], 'axe' => [], 'reflow' => []];
        foreach ($parts as $shard => $part) {
            if ($part === null) {
                $out['failures'][] = sprintf('browser shard %d wrote no result (the process died or never started)', $shard);
                $out['failureCount']++;
                $out['ok'] = false;
                continue;
            }
            $out['expect']['pagesChecked'] += (int) ($part['expect']['pagesChecked'] ?? 0);
            $out['ok'] = $out['ok'] && ($part['ok'] ?? false) === true;
            $out['failureCount'] += (int) ($part['failureCount'] ?? 0);
            array_push($out['failures'], ...($part['failures'] ?? []));
            foreach ($part['numbers'] ?? [] as $key => $value) {
                $have = $out['numbers'][$key] ?? null;
                $out['numbers'][$key] = match (true) {
                    in_array($key, self::SAME, true) => $value,
                    in_array($key, self::MAX, true) => $have === null ? $value : max($have, $value),
                    // A shard without the page reports 0 for its minimum: only a measured value counts.
                    in_array($key, self::MIN, true) => $value === 0 ? ($have ?? 0) : ($have === null || $have === 0 ? $value : min($have, $value)),
                    default => ($have ?? 0) + $value,
                };
            }
            foreach ($part['matrix']['queries'] ?? [] as $page => $perRole) {
                $out['matrix']['queries'][$page] = ($out['matrix']['queries'][$page] ?? []) + $perRole;
            }
            array_push($out['axe'], ...($part['axe'] ?? []));
            array_push($out['reflow'], ...($part['reflow'] ?? []));
        }
        $out['failures'] = array_slice($out['failures'], 0, 200);

        return $out;
    }
}
