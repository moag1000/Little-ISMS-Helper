<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * `logCustom($action, $entityType, …)`: the audit log prints both words as they are stored. Swapped or key-like
 * words ("data_breach_workflow_started" as the entity type, "document.version") showed up as raw words on the page
 * (#1488). A literal entity type is a class-like name: Incident, DocumentVersion.
 */
final class AuditEntityTypeIsAClassNameTest extends TestCase
{
    #[Test]
    public function everyLiteralEntityTypeReadsLikeAClassName(): void
    {
        $bad = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.php')) {
                continue;
            }
            $code = (string) file_get_contents((string) $file);
            $found = [];
            preg_match_all("/logCustom\(\s*(?:action:\s*)?(?:'[^']*'|\\$\w+(?:->\w+)*|[\w:]+)\s*,\s*(?:entityType:\s*)?'([^']*)'/", $code, $positional);
            preg_match_all("/logCustom\(\s*action:[^;]*?entityType:\s*'([^']*)'/s", $code, $named);
            foreach ([...$positional[1], ...$named[1]] as $type) {
                $found[$type] = true;
            }
            foreach (array_keys($found) as $type) {
                if (preg_match('/^[A-Z][A-Za-z0-9]*(\\\\[A-Z][A-Za-z0-9]*)*$/', (string) $type) !== 1) {
                    $bad[] = substr((string) $file, strlen(dirname(__DIR__, 2)) + 1) . ': ' . $type;
                }
            }
        }

        self::assertSame([], $bad, "These entity types are not class-like names (swapped with the action, or a translation-key style):\n" . implode("\n", $bad));
    }
}
