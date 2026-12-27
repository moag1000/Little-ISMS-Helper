<?php

declare(strict_types=1);

// Adds the shards of the browser probe up to results/browser.json: php tests/Instance/bin/merge-browser.php [shards=2]
// (see Probe/BrowserMerge). Without any browser.<k>.json (an unsharded run) it leaves browser.json alone.
require dirname(__DIR__, 3) . '/vendor/autoload.php';

$dir = (getenv('INSTANCE_DIR') ?: dirname(__DIR__, 3) . '/var/instance') . '/results';
$count = (int) ($argv[1] ?? 2);
$parts = [];
$any = false;
for ($k = 1; $k <= $count; ++$k) {
    $file = sprintf('%s/browser.%d.json', $dir, $k);
    $parts[$k] = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $any = $any || $parts[$k] !== null;
}
if (!$any && is_file($dir . '/browser.json')) {
    exit(0);
}
file_put_contents($dir . '/browser.json', json_encode(\App\Tests\Instance\Probe\BrowserMerge::merge($parts), JSON_PRETTY_PRINT));
