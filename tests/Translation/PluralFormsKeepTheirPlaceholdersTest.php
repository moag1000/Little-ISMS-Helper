<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * #1766: a text with singular and plural form ("one|many", chosen by %count%) is split at the bar. Every form
 * must be a whole sentence with the same placeholders (only %count% may differ); otherwise the singular loses
 * its end or the plural its subject, as `mfa_role_count` once lost the role name.
 */
final class PluralFormsKeepTheirPlaceholdersTest extends TestCase
{
    #[Test]
    public function everyFormOfAPluralTextCarriesTheSamePlaceholders(): void
    {
        $problems = [];
        $checked = 0;
        foreach (glob(\dirname(__DIR__, 2) . '/translations/*.{de,en}.yaml', GLOB_BRACE) ?: [] as $file) {
            $this->walk(Yaml::parseFile($file), basename($file), '', $problems, $checked);
        }

        self::assertGreaterThan(20, $checked, 'the test finds the plural texts');
        self::assertSame([], $problems, 'Each form of a plural text needs the same placeholders (except %count%).');
    }

    /**
     * @param array<mixed>|string|int|float|bool|null $node
     * @param list<string> $problems
     */
    private function walk(mixed $node, string $file, string $path, array &$problems, int &$checked): void
    {
        if (is_array($node)) {
            foreach ($node as $key => $value) {
                $this->walk($value, $file, $path === '' ? (string) $key : $path . '.' . $key, $problems, $checked);
            }

            return;
        }
        if (!is_string($node) || !str_contains($node, '%count%') || !str_contains($node, '|')) {
            return;
        }
        $forms = explode('|', $node);
        $sets = array_map(static function (string $form): string {
            preg_match_all('/%(?!count%)\w+%/', $form, $m);
            $names = array_unique($m[0]);
            sort($names);

            return implode(',', $names);
        }, $forms);
        ++$checked;
        if (count(array_unique($sets)) > 1) {
            $problems[] = $file . ' ' . $path . ': ' . mb_substr($node, 0, 100);
        }
    }
}
