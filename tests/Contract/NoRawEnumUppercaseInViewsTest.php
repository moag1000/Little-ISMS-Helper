<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * `value|upper` prints the stored word ("HIGH", "IN_PROGRESS") in every language: on pages, in mails and in the
 * notifications that go to authorities (#1661). Status and severity words have their own tables.
 */
final class NoRawEnumUppercaseInViewsTest extends TestCase
{
    #[Test]
    public function noTemplatePrintsAStoredStatusOrSeverityInCapitals(): void
    {
        $found = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!str_ends_with((string) $file, '.twig') || str_contains((string) $file, '/templates/dev/') || str_contains((string) $file, '/monitoring/')) {
                continue;
            }
            foreach (file((string) $file) as $no => $line) {
                if (preg_match('/\b(?:severity|status|treatmentStrategy)(?:\.value)?\s*\|\s*upper\b/', $line) === 1) {
                    $found[] = substr((string) $file, strlen(__DIR__ . '/../../templates/')) . ':' . ($no + 1);
                }
            }
        }

        self::assertSame([], $found, "Use |status_label or the severity translation instead of |upper");
    }
}
