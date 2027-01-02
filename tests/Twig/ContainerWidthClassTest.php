<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Bootstrap's `.container` sets `max-width` per breakpoint and beats a single `.u-mw-*` class,
 * so a page with both classes lost its width limit (public supplier questionnaire, OAuth pages,
 * API tokens; found after #1812). Every such combination needs its own `.container.u-mw-*` rule.
 */
#[CoversNothing]
final class ContainerWidthClassTest extends TestCase
{
    public function testEveryContainerWithWidthClassHasACombinedRule(): void
    {
        $root = \dirname(__DIR__, 2);
        $css = (string) file_get_contents($root . '/assets/styles/app.css');
        $missing = [];
        $found = 0;

        foreach ((new Finder())->files()->in($root . '/templates')->name('*.twig') as $file) {
            preg_match_all('/class="([^"]*)"/', $file->getContents(), $attrs);
            foreach ($attrs[1] as $classes) {
                $tokens = preg_split('/\s+/', trim($classes)) ?: [];
                if (!\in_array('container', $tokens, true)) {
                    continue;
                }
                foreach ($tokens as $token) {
                    if (str_starts_with($token, 'u-mw-')) {
                        ++$found;
                        if (!str_contains($css, '.container.' . $token . ' ')) {
                            $missing[$token . ' (' . $file->getRelativePathname() . ')'] = true;
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(0, $found, 'The scan finds no container with a width class; the test would be empty.');
        self::assertSame([], array_keys($missing), 'Missing ".container.u-mw-*" rule in assets/styles/app.css.');
    }
}
