<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * Twig's `default` filter replaces `false` as well as "missing". `x|default(true)` therefore turns every switched-off
 * option back on (a hidden anchor shown, a disabled watermark printed). `x ?? true` only fills in what is missing.
 */
final class FalseSettingsTest extends KernelTestCase
{
    #[Test]
    public function aSwitchedOffAnchorIsNotShown(): void
    {
        self::bootKernel();
        $twig = self::getContainer()->get('twig');
        self::assertInstanceOf(Environment::class, $twig);

        $html = $twig->createTemplate(
            "{% import '_components/_fa_anchor_bar.html.twig' as bar %}{{ bar.render([{id: 'links', label: 'Links'}, {id: 'gone', label: 'Gone', show: false}]) }}",
        )->render([]);

        self::assertStringContainsString('#links', $html);
        self::assertStringNotContainsString('#gone', $html);
    }

    #[Test]
    public function noTemplateTurnsFalseIntoTrueWithDefault(): void
    {
        $hits = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2) . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), '.twig')
                && preg_match('/\|\s*default\(\s*true\s*\)/', (string) file_get_contents($file->getPathname()))) {
                $hits[] = substr($file->getPathname(), \strlen(\dirname(__DIR__, 2)) + 1);
            }
        }

        self::assertSame([], $hits, 'Use `x ?? true`: `|default(true)` turns a switched-off option (false) back on.');
    }
}
