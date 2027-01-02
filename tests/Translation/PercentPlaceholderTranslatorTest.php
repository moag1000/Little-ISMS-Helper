<?php

declare(strict_types=1);

namespace App\Tests\Translation;

use App\Translation\PercentPlaceholderTranslator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;

/** #1831: "65.4 %" on a German page — a percent written behind a placeholder follows the notation of the page. */
final class PercentPlaceholderTranslatorTest extends TestCase
{
    private function translator(string $locale): PercentPlaceholderTranslator
    {
        $inner = new Translator($locale);
        $inner->addLoader('array', new ArrayLoader());
        $inner->addResource('array', [
            'a' => 'Gesamtkonformität von %compliance% %.',
            'b' => 'Quote %rate%%',
            'c' => '%done% von %total% fertig',
            'd' => '%a% %b% stehen',
            'e' => 'Quote (%p%%%)',
            'f' => '%count% Eintrag|%count% Einträge',
            'g' => 'Anteil %text%%',
        ], 'de');
        $inner->addResource('array', ['a' => 'Overall %compliance%%.'], 'en');

        return new PercentPlaceholderTranslator($inner);
    }

    #[Test]
    public function aNumberBehindWhichTheTextWritesPercentFollowsTheGermanNotation(): void
    {
        $t = $this->translator('de');
        self::assertSame("Gesamtkonformität von 65,4\u{a0}%.", $t->trans('a', ['%compliance%' => 65.43]));
        self::assertSame("Quote 83\u{a0}%", $t->trans('b', ['%rate%' => '83']));
        self::assertSame("Quote (12,5\u{a0}%)", $t->trans('e', ['%p%' => 12.5]));
    }

    #[Test]
    public function theEnglishNotationHasNoSpaceAndOnePercentSign(): void
    {
        self::assertSame('Overall 65.4%.', $this->translator('en')->trans('a', ['%compliance%' => 65.43]));
    }

    #[Test]
    public function otherTextsAreUntouched(): void
    {
        $t = $this->translator('de');
        self::assertSame('3 von 5 fertig', $t->trans('c', ['%done%' => 3, '%total%' => 5]));
        self::assertSame('1 Eintrag', $t->trans('f', ['%count%' => 1]));
        // a second placeholder is not mistaken for a percent sign
        self::assertSame('2 7 stehen', $t->trans('d', ['%a%' => 2, '%b%' => 7]));
        // a value that is no number is printed as given
        self::assertSame('Anteil viel%', $t->trans('g', ['%text%' => 'viel']));
    }
}
