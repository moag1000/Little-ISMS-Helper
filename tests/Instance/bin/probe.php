<?php

declare(strict_types=1);

// Runs one probe against the running instance: php tests/Instance/bin/probe.php rest|mcp|write
// INSTANCE_URL (default http://127.0.0.1:8000), INSTANCE_DIR (default var/instance). Exit 1 when a probe failed.
use App\Tests\Instance\Probe\McpProbe;
use App\Tests\Instance\Probe\RestProbe;
use App\Tests\Instance\Probe\RuntimeProbe;
use App\Tests\Instance\Probe\WriteProbe;

require dirname(__DIR__, 3) . '/vendor/autoload.php';

$base = rtrim(getenv('INSTANCE_URL') ?: 'http://127.0.0.1:8000', '/');
$dir = getenv('INSTANCE_DIR') ?: dirname(__DIR__, 3) . '/var/instance';
$which = $argv[1] ?? '';
$result = match ($which) {
    'rest' => (new RestProbe($base, $dir))->run(),
    'mcp' => (new McpProbe($base, $dir))->run(),
    'runtime' => (new RuntimeProbe($base, $dir))->run(),
    'write' => (new WriteProbe($base, $dir))->run(),
    default => throw new InvalidArgumentException('usage: probe.php rest|mcp|write|runtime'),
};
$result->write($dir . '/results');
exit($result->failureCount() === 0 ? 0 : 1);
