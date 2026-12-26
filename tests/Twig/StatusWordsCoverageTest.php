<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\StatusLabelExtension;
use App\Twig\StatusVocabulary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Every status and level word the tone table knows (StatusVocabulary) has a label in German and in English, and the
 * German label is not the stored word. A status that is added to the tone table without a label would print as
 * `in_progress` on a page.
 */
final class StatusWordsCoverageTest extends TestCase
{
    /** Words that are the same in German. */
    private const array SAME_IN_GERMAN = ['normal', 'minimal'];

    #[Test]
    public function everyWordOfTheToneTableHasAGermanAndAnEnglishLabel(): void
    {
        $root = \dirname(__DIR__, 2) . '/translations/';
        $words = array_filter(
            array_keys(StatusVocabulary::STATUS_WORDS + StatusVocabulary::SEVERITY),
            static fn (int|string $w): bool => !is_numeric($w),
        );
        self::assertNotEmpty($words);

        $missing = [];
        foreach (['de', 'en'] as $locale) {
            $table = Yaml::parseFile($root . 'status_words.' . $locale . '.yaml')['status_word'] ?? [];
            foreach ($words as $word) {
                $label = $table[$word] ?? null;
                if (!\is_string($label) || $label === '') {
                    $missing[] = $word . ' (' . $locale . ')';
                } elseif ($locale === 'de' && strtolower($label) === $word && !\in_array($word, self::SAME_IN_GERMAN, true)) {
                    $missing[] = $word . ' (de: label is the stored word)';
                }
            }
        }

        self::assertSame([], $missing, 'Status words without a label in translations/status_words.*.yaml');
    }

    #[Test]
    public function theFilterNamesKnownWordsAndLeavesNamesAloneInStrictMode(): void
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id): string => $id === 'status_word.in_progress' ? 'In Bearbeitung' : $id,
        );
        $filter = new StatusLabelExtension($translator);

        self::assertSame('In Bearbeitung', $filter->label('in_progress'));
        self::assertSame('Some value', $filter->label('some_value'));
        self::assertSame('some_value', $filter->label('some_value', true), 'strict: an unknown word is not touched');
        self::assertSame('prod', $filter->label('prod', true), 'strict: a user-chosen name stays as typed');
        self::assertSame('', $filter->label(null));
        self::assertNull($filter->label(null, true));
    }
}
