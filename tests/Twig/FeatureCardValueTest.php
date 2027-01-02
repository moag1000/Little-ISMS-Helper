<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * #1827: the card must not guess at text. "850.000" (already formatted, thousands
 * separator) was re-read as a decimal and shown as "850,0".
 */
final class FeatureCardValueTest extends KernelTestCase
{
    /** @return iterable<string, array{mixed, string}> */
    public static function values(): iterable
    {
        yield 'formatted text with thousands dot stays' => ['850.000', '850.000'];
        yield 'english thousands text stays' => ['850,000', '850,000'];
        yield 'computed float gets German decimal comma' => [65.4, '65,4'];
        yield 'whole float has no decimal place' => [260.0, '260'];
        yield 'integer stays' => [260, '260'];
    }

    #[Test]
    #[DataProvider('values')]
    public function valueIsShownAsGiven(mixed $value, string $expected): void
    {
        self::bootKernel();
        $html = self::getContainer()->get('twig')
            ->createTemplate('{% import "_components/_fa_feature_card.html.twig" as m %}{{ m.render({label: "x", value: v}) }}')
            ->render(['v' => $value]);

        self::assertMatchesRegularExpression('#fa-feature-card__value">' . preg_quote($expected, '#') . '</span>#', $html);
    }
}
