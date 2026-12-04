<?php

declare(strict_types=1);

/*
 * Code style (CLAUDE.md: PSR-12). CI runs `php-cs-fixer fix --dry-run` with this file and fails on
 * any file in src/ or tests/ that is not PSR-12 (no baseline since the one-off reformat F1, 2026-12).
 * Fix a file with `vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php <file>`.
 */

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__)
    ->exclude(['vendor', 'node_modules', 'var', 'public', 'assets', 'migrations', 'config', 'docs', 'translations', 'templates'])
    ->path(['#^src/#', '#^tests/#'])
    // Gate rule fixtures keep the spellings they test (e.g. `TRUE` as a default): they are mutations, not code.
    ->notPath('#^tests/PHPStan/Rule/Gate/Fixtures/#')
;

return (new PhpCsFixer\Config())
    ->setRules([
        '@PSR12' => true,
    ])
    ->setFinder($finder)
    ->setUnsupportedPhpVersionAllowed(true)
;
