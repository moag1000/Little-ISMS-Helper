<?php

declare(strict_types=1);

namespace App\Tests\Frontend;

use PHPUnit\Framework\TestCase;

/**
 * #1662: the "Verknüpfungen" block showed a black square because the icon name `asset` has no mask in the icon sheet.
 * Every icon the block can name must be defined there.
 */
final class EntityLinksIconsTest extends TestCase
{
    public function testEveryIconOfTheLinksBlockIsDefinedInTheIconSheet(): void
    {
        $root = \dirname(__DIR__, 2);
        $template = (string) file_get_contents($root . '/templates/_components/_fa_entity_links.html.twig');
        self::assertSame(1, preg_match('/set _icons = \{(.*?)\}/s', $template, $map), 'icon map not found');
        preg_match_all("/:\s*'([a-z0-9-]+)'/", $map[1], $names);
        self::assertNotEmpty($names[1]);

        $sheet = (string) file_get_contents($root . '/assets/styles/fairy-aurora-icons.css');
        foreach (array_unique($names[1]) as $name) {
            self::assertMatchesRegularExpression(
                '/\.fa-icon--' . preg_quote($name, '/') . '\s*\{\s*--fa-icon:/',
                $sheet,
                sprintf('icon "%s" of the links block has no definition (renders as a black square)', $name),
            );
        }
    }
}
