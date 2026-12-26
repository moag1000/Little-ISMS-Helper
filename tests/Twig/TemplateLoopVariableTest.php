<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `{% for _key in list %}` looks harmless, but Twig fills `_key` with the loop index after the value, so the
 * variable holds 0, 1, 2 … (admin AI page showed "suggestions.kind.0", and saved indexes as use-case keys).
 * The names Twig uses itself must not be loop variables.
 */
final class TemplateLoopVariableTest extends TestCase
{
    #[Test]
    public function noLoopUsesAVariableNameTwigFillsItself(): void
    {
        $offenders = [];
        $root = dirname(__DIR__, 2) . '/templates';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.twig')) {
                continue;
            }
            $source = (string) file_get_contents((string) $file);
            if (preg_match_all('/\{%-?\s*for\s+(_key|_seq|_iterated|_parent|_context)\s+in\b/', $source, $m) > 0) {
                $offenders[] = substr((string) $file, strlen($root) + 1) . ' (' . implode(', ', $m[1]) . ')';
            }
        }

        self::assertSame([], $offenders, "A loop variable with a Twig-internal name holds the index, not the value:\n" . implode("\n", $offenders));
    }
}
