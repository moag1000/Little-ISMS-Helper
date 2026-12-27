<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Yaml\Yaml;

/**
 * A flash message is either a translation key or text that was translated before it was added.
 * A literal sentence in `addFlash()` is shown untranslated to every user, and a key that no
 * translation file knows is shown raw. Both used to slip through because the page still rendered.
 */
final class FlashMessagesTranslatedContractTest extends TestCase
{
    private const string FLASH = '/addFlash\(\s*[\'"][a-z]+[\'"],\s*([\'"])(.*?)\1\s*[,)]/s';

    #[Test]
    public function noFlashIsALiteralSentence(): void
    {
        $literals = [];
        foreach ($this->flashLiterals() as $file => $messages) {
            foreach ($messages as $message) {
                if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $message) !== 1) {
                    $literals[] = $file . ': ' . $message;
                }
            }
        }

        self::assertSame([], $literals, "Flash text must be a translation key:\n" . implode("\n", $literals));
    }

    #[Test]
    public function everyFlashKeyExistsInGermanAndEnglish(): void
    {
        $missing = [];
        foreach (['de', 'en'] as $locale) {
            $keys = $this->translationKeys($locale);
            foreach ($this->flashLiterals() as $file => $messages) {
                foreach ($messages as $message) {
                    if (preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $message) === 1 && !isset($keys[$message])) {
                        $missing[$message . ' (' . $locale . ')'] = $file;
                    }
                }
            }
        }

        self::assertSame([], $missing, "Flash keys without translation:\n" . print_r($missing, true));
    }

    /** @return array<string, list<string>> file => flash literals */
    private function flashLiterals(): array
    {
        $found = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../src/Controller')->name('*.php') as $file) {
            if (preg_match_all(self::FLASH, $file->getContents(), $m) > 0) {
                $found[$file->getRelativePathname()] = $m[2];
            }
        }

        return $found;
    }

    /** @return array<string, true> every key of every domain, dotted, in one locale */
    private function translationKeys(string $locale): array
    {
        $keys = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../translations')->name('*.' . $locale . '.yaml') as $file) {
            $this->flatten((array) Yaml::parse($file->getContents()), '', $keys);
        }

        return $keys;
    }

    /**
     * @param array<array-key, mixed> $tree
     * @param array<string, true> $keys
     */
    private function flatten(array $tree, string $prefix, array &$keys): void
    {
        foreach ($tree as $key => $value) {
            $path = $prefix === '' ? (string) $key : $prefix . '.' . $key;
            $keys[$path] = true;
            if (is_array($value)) {
                $this->flatten($value, $path, $keys);
            }
        }
    }
}
