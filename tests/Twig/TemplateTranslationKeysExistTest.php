<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * A key written out in a template with its domain (`'risk.title'|trans({}, 'risk')`) has to exist in that domain, in
 * German and in English. A missing key prints as the raw key on the page; no page test reads every key.
 * (Keys put together at run time are covered where they are built, e.g. by the enum tests.)
 */
final class TemplateTranslationKeysExistTest extends TestCase
{
    #[Test]
    public function everyWrittenOutKeyExistsInItsDomain(): void
    {
        $root = \dirname(__DIR__, 2);
        $catalogue = ['de' => [], 'en' => []];
        foreach (['de', 'en'] as $locale) {
            foreach (glob($root . '/translations/*.' . $locale . '.yaml') ?: [] as $file) {
                $domain = explode('.', basename($file))[0];
                $catalogue[$locale][$domain] = self::flatten(Yaml::parseFile($file) ?? []);
            }
        }

        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            $source = (string) preg_replace('/\{#.*?#\}/s', '', (string) file_get_contents($file->getPathname()));
            if (!preg_match_all('/\'([A-Za-z0-9_\-]+(?:\.[A-Za-z0-9_\-]+)+)\'\s*\|\s*trans\(\s*(?:\{(?:[^{}]|\{[^{}]*\})*\})?\s*,\s*\'([A-Za-z0-9_\-]+)\'\s*\)/', $source, $m, \PREG_SET_ORDER)) {
                continue;
            }
            foreach ($m as [, $key, $domain]) {
                foreach (['de', 'en'] as $locale) {
                    if (!isset($catalogue[$locale][$domain][$key])) {
                        $missing[$domain . ' ' . $key . ' (' . $locale . ')'] = substr($file->getPathname(), \strlen($root) + 1);
                    }
                }
            }
        }

        ksort($missing);
        self::assertSame([], $missing, 'Template keys without a translation (they would print as raw keys).');
    }

    /** @return array<string, true> */
    private static function flatten(mixed $tree, string $prefix = ''): array
    {
        $out = [];
        if (!\is_array($tree)) {
            return $out;
        }
        foreach ($tree as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            if (\is_array($value)) {
                $out += self::flatten($value, $path);
            } else {
                $out[$path] = true;
            }
        }

        return $out;
    }
}
