<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * The job summary must name the exception behind a 5xx without the artifact (its download is blocked from cloud threads):
 * the error entries of the instance log, grouped by their first line, each with the class, the message and the top of
 * the stack trace. Pure text in, lines out, so the mutation table in CoverageCheckTest can pin it.
 */
final class ServerLogDigest
{
    /**
     * @return list<string> markdown lines, empty when the log holds no error entry
     */
    public static function digest(string $log, int $groups = 5, int $stackLines = 10): array
    {
        $entries = [];
        $current = null;
        foreach (explode("\n", $log) as $line) {
            if (preg_match('/^\[\d{4}-\d{2}-\d{2}[T ]/', $line) === 1) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = preg_match('/\.(CRITICAL|ERROR|ALERT|EMERGENCY):/', $line) === 1 ? [$line] : null;
            } elseif ($current !== null) {
                $current[] = $line;
            }
        }
        if ($current !== null) {
            $entries[] = $current;
        }
        $seen = [];
        foreach ($entries as $entry) {
            // Same error, other ids/times/numbers: one group with a count.
            // The key is the message before the JSON context: the context carries the varying part (ids, trace).
            $message = (string) preg_replace('/^\[[^\]]*\]\s*/', '', (string) strstr($entry[0] . ' {', ' {', true));
            $key = (string) preg_replace('/[0-9a-f]{8,}|\d+/', '#', substr($message, 0, 200));
            $seen[$key]['count'] = ($seen[$key]['count'] ?? 0) + 1;
            $seen[$key]['entry'] ??= $entry;
        }
        uasort($seen, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
        $md = [];
        foreach (array_slice($seen, 0, $groups) as $group) {
            $lines = array_slice($group['entry'], 0, 1 + $stackLines);
            $md[] = sprintf('- %d× `%s`', $group['count'], str_replace('`', "'", mb_substr((string) $lines[0], 0, 600)));
            foreach (array_slice($lines, 1) as $trace) {
                if (trim($trace) !== '') {
                    $md[] = '  ' . str_replace('`', "'", mb_substr(trim($trace), 0, 240));
                }
            }
        }

        return $md;
    }
}
