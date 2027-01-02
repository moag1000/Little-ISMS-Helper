<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\NumberFormatExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class NumberFormatExtensionTest extends TestCase
{
    private function ext(string $locale): NumberFormatExtension
    {
        $stack = new RequestStack();
        $request = new Request();
        $request->setLocale($locale);
        $stack->push($request);

        return new NumberFormatExtension($stack);
    }

    private static function plain(string $s): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $s);
    }

    #[Test]
    public function germanPageUsesGermanSeparatorsAndTheEuroAfterTheAmount(): void
    {
        self::assertSame('25.900 €', self::plain($this->ext('de')->money(25900)));
        self::assertSame('1.500,00 €', self::plain($this->ext('de')->money(1500, 2)));
        self::assertSame('3,5', $this->ext('de')->number(3.5, 1));
    }

    #[Test]
    public function englishPageUsesEnglishSeparators(): void
    {
        self::assertSame('€25,900', $this->ext('en')->money(25900));
        self::assertSame('3.5', $this->ext('en')->number(3.5, 1));
    }

    #[Test]
    public function aReportCanStayGermanWhateverTheReaderSpeaks(): void
    {
        self::assertSame('1.500,00 €', self::plain($this->ext('en')->money(1500, 2, 'de')));
    }

    #[Test]
    public function aTrimmedNumberHasNoDecimalsWhenItIsWhole(): void
    {
        self::assertSame('0', $this->ext('de')->number(0.0, 1, null, true));
        self::assertSame('2,5', $this->ext('de')->number(2.5, 1, null, true));
        self::assertSame('0,0', $this->ext('de')->number(0.0, 1));
    }

    #[Test]
    public function noNumberIsAnEmptyTextNotZero(): void
    {
        self::assertSame('', $this->ext('de')->money(null));
        self::assertSame('', $this->ext('de')->number('abc'));
    }

    #[Test]
    public function aPercentageFollowsTheLanguageAndKeepsAtMostOneDecimal(): void
    {
        self::assertSame("65,4\u{a0}%", $this->ext('de')->percent(65.43));
        self::assertSame('65.4%', $this->ext('en')->percent(65.43));
        self::assertSame("82\u{a0}%", $this->ext('de')->percent(82.0));
        self::assertSame('82%', $this->ext('en')->percent('82'));
        self::assertSame('', $this->ext('de')->percent('abc'));
    }

    #[Test]
    public function noTemplateHardCodesOneLanguagesSeparatorsOrTheEuroSign(): void
    {
        $hits = [];
        $root = \dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($file->getPathname())) ?: [] as $n => $line) {
                if (preg_match("/number_format\\(\\d, *'\\.', *','\\)/", $line)
                    || preg_match("/number_format\\([^)]*\\)[^{}]*\\}\\}\\s*(€|EUR)/", $line)
                    || preg_match("/(€|EUR)\\s*\\{\\{[^}]*number_format/", $line)) {
                    $hits[] = substr($file->getPathname(), \strlen($root) + 1) . ':' . ($n + 1);
                }
            }
        }

        self::assertSame([], $hits, 'Print amounts with `|fa_money` and counts with `|fa_number` (they follow the language of the page).');
    }
}
