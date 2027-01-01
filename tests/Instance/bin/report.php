<?php

declare(strict_types=1);

// Summarises the probe results of one instance run: php tests/Instance/bin/report.php
// Reads var/instance/results/{rest,mcp,browser,ux}.json, and — when INSTANCE_PREVIOUS points at the results folder
// of the last run — shows every number with its change and lists the REST matrix cells that changed.
// Writes summary.md (job summary / issue text) and summary.json (for the next run and for other threads:
// "Mein Tag" statements per role live under probes.browser.numbers). Exit 1 when a probe is red.
$dir = (getenv('INSTANCE_DIR') ?: dirname(__DIR__, 3) . '/var/instance') . '/results';
$previousDir = getenv('INSTANCE_PREVIOUS') ?: '';

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$load = static function (string $dir, string $name): ?array {
    $file = $dir . '/' . $name . '.json';

    return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
};

$probes = [
    'rest' => 'REST', 'mcp' => 'MCP', 'write' => 'Schreibpfade (erlaubt, mit Rücklesen)', 'runtime' => 'Laufzeit (Restore, Import, Scheduler, Mail, MFA)',
    'browser' => 'Browser (axe, Reflow 320 px, Abfragen)', 'modals' => 'Dialoge (Tastatur)', 'policy' => 'Richtlinienfluss (erzeugen, freigeben, bestätigen)', 'ux' => 'UX-Nachtbericht',
];
$md = ["# Testinstanz — Nachtlauf\n"];
$summary = ['probes' => [], 'ok' => true];
$serverError = false;

foreach ($probes as $name => $title) {
    $now = $load($dir, $name);
    $before = $previousDir !== '' ? $load($previousDir, $name) : null;
    if ($now === null) {
        $md[] = "## $title\n\n**nicht gelaufen** (kein Ergebnis in `$dir/$name.json`)\n";
        $summary['probes'][$name] = ['ok' => false, 'failureCount' => 1, 'numbers' => [], 'missing' => true];
        $summary['ok'] = false;
        continue;
    }
    // The probe's own verdict is not enough: it must also have measured what a complete run measures (W14).
    $coverage = $name === 'ux' ? [] : \App\Tests\Instance\Probe\CoverageCheck::failures($name, $now);
    if ($coverage !== []) {
        $now['failures'] = [...$coverage, ...$now['failures']];
        $now['failureCount'] += count($coverage);
        $now['ok'] = false;
    }
    $summary['probes'][$name] = ['ok' => $now['ok'], 'failureCount' => $now['failureCount'], 'numbers' => $now['numbers']];
    $summary['ok'] = $summary['ok'] && $now['ok'];
    $md[] = sprintf("## %s — %s\n", $title, $now['ok'] ? 'grün' : '**rot** (' . $now['failureCount'] . ')');
    if ($now['numbers'] !== []) {
        $md[] = "| Zahl | jetzt | Änderung |\n|---|---:|---:|";
        foreach ($now['numbers'] as $key => $value) {
            $old = $before['numbers'][$key] ?? null;
            $delta = is_numeric($value) && is_numeric($old) ? sprintf('%+d', $value - $old) : '—';
            $md[] = sprintf('| %s | %s | %s |', $key, $value, $delta);
        }
        $md[] = '';
    }
    // Group by the message without digits/ids: one example plus a count, so 99 findings of three kinds are readable
    // (the first 25 lines used to hide the rest).
    $groups = [];
    foreach ($now['failures'] as $failure) {
        $serverError = $serverError || preg_match('/HTTP 5\d\d|\(5\d\d\)|Internal Server Error|\b5xx\b/', (string) $failure) === 1;
        $text = str_replace(["\n", '|'], [' ', '\\|'], (string) $failure);
        $key = preg_replace('/[0-9]+/', '#', mb_substr($text, 0, 60)) ?? $text;
        $groups[$key] ??= ['example' => $text, 'count' => 0];
        ++$groups[$key]['count'];
    }
    uasort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);
    foreach (array_slice($groups, 0, 25) as $group) {
        $md[] = sprintf('- %d× %s', $group['count'], $group['example']);
    }
    if (count($groups) > 25) {
        $md[] = sprintf('- … und %d weitere Gruppen (Artefakt `instance-results`)', count($groups) - 25);
    }
    $md[] = '';

    if ($name === 'rest' && $before !== null) {
        $changed = [];
        foreach ($now['matrix'] as $operation => $cells) {
            foreach ($cells as $who => $status) {
                $old = $before['matrix'][$operation][$who] ?? null;
                if ($old !== null && $old !== $status) {
                    $changed[] = sprintf('%s als %s: %d → %d', $operation, $who, $old, $status);
                }
            }
        }
        $md[] = sprintf("**REST-Matrix seit dem letzten Lauf geändert:** %d Zellen\n", count($changed));
        foreach (array_slice($changed, 0, 20) as $line) {
            $md[] = '- ' . $line;
        }
        $md[] = '';
        $summary['probes']['rest']['changedCells'] = count($changed);
    }
}

// A 5xx without its cause is a second run: name the exception from the server's own log (the artifact is not reachable
// from cloud threads). Only the tail, only error entries.
if ($serverError) {
    $logFile = dirname(__DIR__, 3) . '/var/log/instance.log';
    $tail = is_file($logFile) ? (string) file_get_contents($logFile, false, null, max(0, (int) filesize($logFile) - 4_000_000)) : '';
    $digest = \App\Tests\Instance\Probe\ServerLogDigest::digest($tail);
    $md[] = "## Server-Log zu den 5xx (Fehlereinträge, Kopf des Stacks)\n";
    $md[] = $digest === [] ? 'Kein Fehlereintrag in `var/log/instance.log` (Ausnahme nicht protokolliert oder Log leer).' : implode("\n", $digest);
    $md[] = '';
}

// Counting pilot of a write guard (WriteObserver): per write path, how many rows would the entity's own rules refuse at flush time.
// Informs only; nothing here turns the run red.
$observed = dirname(__DIR__, 3) . '/var/instance/write-observer.jsonl';
if (is_file($observed)) {
    $paths = [];
    foreach (file($observed, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $row = json_decode($line, true);
        if (!is_array($row)) {
            continue;
        }
        $path = (string) ($row['path'] ?? '?');
        $paths[$path]['checked'] = ($paths[$path]['checked'] ?? 0) + (int) ($row['checked'] ?? 0);
        foreach ($row['violating'] ?? [] as $v) {
            $paths[$path]['violating'] = ($paths[$path]['violating'] ?? 0) + 1;
            $key = $v['entity'] . '.' . implode(',', $v['props']) . ' (' . $v['op'] . ')';
            $paths[$path]['top'][$key] = ($paths[$path]['top'][$key] ?? 0) + 1;
        }
    }
    uasort($paths, static fn (array $a, array $b): int => ($b['violating'] ?? 0) <=> ($a['violating'] ?? 0));
    $md[] = "## Schreibwächter (zählend): Zeilen, die die Regeln der Entität am Flush abgelehnt hätten, je Weg\n";
    $md[] = '| Weg | geprüfte Zeilen | davon verletzend | häufigster Fall |';
    $md[] = '|---|---|---|---|';
    foreach (array_slice($paths, 0, 25, true) as $path => $data) {
        $top = $data['top'] ?? [];
        arsort($top);
        $md[] = sprintf('| `%s` | %d | %d | %s |', $path, $data['checked'] ?? 0, $data['violating'] ?? 0, $top === [] ? '–' : '`' . array_key_first($top) . '` ×' . reset($top));
    }
    $summary['writeObserver'] = ['paths' => count($paths), 'checked' => array_sum(array_column($paths, 'checked')), 'violating' => array_sum(array_map(static fn (array $p): int => $p['violating'] ?? 0, $paths))];
    $md[] = '';
}

@mkdir($dir, 0775, true);
file_put_contents($dir . '/summary.md', implode("\n", $md));
file_put_contents($dir . '/summary.json', json_encode($summary, JSON_PRETTY_PRINT));
echo implode("\n", $md), "\n";
exit($summary['ok'] ? 0 : 1);
