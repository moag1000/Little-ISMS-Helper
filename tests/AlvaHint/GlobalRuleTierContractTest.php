<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * W12: My Day asks only the tier-1 global rules (`getAllTenantGlobalHints(onlyTier: 1)`) instead of
 * evaluating every rule and throwing the other tiers away. That is only the same answer while a rule's
 * `priorityTier()` is the tier of the hints it builds — read from the source of every global rule.
 */
final class GlobalRuleTierContractTest extends TestCase
{
    #[Test]
    public function aGlobalRulesTierIsTheTierOfItsHints(): void
    {
        $checked = 0;
        $broken = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src/AlvaHint/Rule'));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (!str_contains($source, 'extends AbstractGlobalAlvaHintRule') && !str_contains($source, 'implements GlobalAlvaHintRuleInterface')) {
                continue;
            }
            ++$checked;
            $ruleTier = preg_match('/function priorityTier\(\): int\s*\{\s*return (\d);/', $source, $m) === 1 ? (int) $m[1] : 3; // default of the base class
            preg_match_all('/priorityTier:\s*(\w+)/', $source, $hints);
            if ($hints[1] === []) {
                $hintTiers = [3]; // AlvaHint default
            } else {
                $hintTiers = array_map(static fn (string $t): int|string => ctype_digit($t) ? (int) $t : $t, $hints[1]);
            }
            foreach ($hintTiers as $tier) {
                if ($tier !== $ruleTier) {
                    $broken[] = sprintf('%s: rule tier %d, hint tier %s', $file->getFilename(), $ruleTier, (string) $tier);
                }
            }
        }

        self::assertGreaterThan(30, $checked, 'The scan found no global rules — the path or pattern changed.');
        self::assertSame([], $broken, 'A global rule whose hint tier differs from priorityTier() would vanish from (or leak into) My Day.');
    }
}
