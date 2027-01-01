<?php

declare(strict_types=1);

namespace App\Tests\Service;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * my_day.*.yaml has the root key "my_day", so every key the code asks for in the
 * domain "my_day" must start with "my_day." and exist in both languages.
 * A key without the prefix shows up raw on the page (nightly run, 1 Jan 2027).
 */
final class MyDayTranslationKeysTest extends TestCase
{
    #[Test]
    public function everyKeyAskedInTheMyDayDomainExistsInBothLanguages(): void
    {
        $root = \dirname(__DIR__, 2);
        $asked = [];
        foreach ((new Finder())->files()->in($root . '/src')->name('*.php') as $file) {
            if (preg_match_all('/->trans\(\s*\'([a-z0-9_.]*[a-z0-9_])\'[^;]*?\'my_day\'\s*\)/s', $file->getContents(), $m)) {
                foreach ($m[1] as $key) {
                    $asked[$key] = $file->getRelativePathname();
                }
            }
        }
        self::assertNotSame([], $asked, 'the scan found no keys: the pattern is broken');

        foreach (['de', 'en'] as $lang) {
            $flat = $this->flatten(Yaml::parseFile($root . '/translations/my_day.' . $lang . '.yaml'));
            foreach ($asked as $key => $where) {
                self::assertArrayHasKey($key, $flat, sprintf('%s asks for "%s" in my_day.%s.yaml, which does not exist there', $where, $key, $lang));
            }
        }
    }

    /** @param array<string, mixed> $tree @return array<string, true> */
    private function flatten(array $tree, string $prefix = ''): array
    {
        $out = [];
        foreach ($tree as $k => $v) {
            $path = $prefix === '' ? (string) $k : $prefix . '.' . $k;
            if (\is_array($v)) {
                $out += $this->flatten($v, $path);
            } else {
                $out[$path] = true;
            }
        }

        return $out;
    }
}
