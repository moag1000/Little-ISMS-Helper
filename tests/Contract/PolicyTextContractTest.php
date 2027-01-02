<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Service\PolicyWizard\NormMap\WovenPolicyText;
use App\Service\PolicyWizard\PolicyTranslationDomains;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Dauertest for the texts of the policy generator (N2 of the 2026-12 review): what the
 * clean-up removes must not grow back. Each rule counts its findings per policy; the
 * counts of today sit in Fixtures/policy_text_findings.json and may only go down.
 *
 * - foreign_norm: an ISO base text (what an ISO-only organisation gets) names another
 *   norm or law (DORA, NIS-2, BSI, DSGVO, …). Those belong in the extension catalogues,
 *   which add them only when the organisation adopted the norm.
 * - fixed_period: an ISO base text states a period (24 Stunden, 12 Monate) as text
 *   instead of a `{{ variable }}`, so what the organisation set never reaches it.
 * - transliteration: a German policy text spells a word without its umlaut or ß
 *   ("gemaess", "fuer"). Counted against a fixed word list (Fixtures/policy_transliterations.txt,
 *   also the list the mechanical clean-up N3 works from), so correcting one text does not raise
 *   the count of another; the list is found by comparing with the corrected spellings in the
 *   policy texts and grows with the update run below.
 * - untranslated: an English policy text still carries German (function words such as "und",
 *   "gemäß", "binnen", or an umlaut word). Counted per domain; a translated text has none.
 * - generator_meta: a line about how the text was made ("Sprache: Deutsch (Sie-Form)")
 *   instead of policy content.
 *
 * Every policy and topic is discovered from the template catalogue and the translation
 * domains, so a new template is covered without touching this test. A finding below its
 * baseline fails as well: lower the count in the fixture in the same change
 * (`UPDATE_POLICY_TEXT_BASELINE=1 bin/phpunit tests/Contract/PolicyTextContractTest.php`
 * rewrites it and adds newly found transliterations to the word list; the counts must only shrink).
 */
final class PolicyTextContractTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string BASELINE = __DIR__ . '/Fixtures/policy_text_findings.json';
    private const string WORD_LIST = __DIR__ . '/Fixtures/policy_transliterations.txt';

    private const string FOREIGN_NORM = '/\b(DORA|NIS-?2|NIS2UmsuCG|BSIG|BSI|IT-Grundschutz|Grundschutz|DSGVO|GDPR|BDSG|KRITIS|TISAX|C5)\b/u';
    private const string FIXED_PERIOD = '/\b\d+\s*(Stunden|Tagen|Tage|Werktagen|Wochen|Monaten|Monate|Jahren|Jahre|hours|days|business days|weeks|months|years)\b/u';
    private const string GENERATOR_META = '/(^|\|)\s*[*_-]*\s*(Sprache|Language|Edition|Tonalität|Tone|Anrede)\s*[*_]*\s*:/mu';

    private const string GERMAN_IN_ENGLISH = '/\b(und|oder|nicht|werden|wird|sind|für|gemäß|binnen|Diese|Richtlinie|Geltungsbereich|Anhang|Tage|Stunden|Monate)\b|\p{L}*[äöüß]\p{L}*/u';

    #[Test]
    public function policy_texts_do_not_grow_back_what_the_clean_up_removes(): void
    {
        if (getenv('UPDATE_POLICY_TEXT_BASELINE') === '1') {
            $words = array_unique(array_merge(self::wordList(), $this->detectedTransliterations()));
            sort($words);
            file_put_contents(self::WORD_LIST, implode("\n", $words) . "\n");
            $actual = $this->findings();
            ksort($actual);
            file_put_contents(self::BASELINE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
            self::markTestSkipped('baseline rewritten');
        }

        $actual = $this->findings();
        /** @var array<string, int> $baseline */
        $baseline = json_decode((string) file_get_contents(self::BASELINE), true, flags: JSON_THROW_ON_ERROR);

        $problems = [];
        foreach ($actual as $key => $count) {
            $allowed = $baseline[$key] ?? 0;
            if ($count > $allowed) {
                $problems[] = "{$key}: {$count} (allowed {$allowed}) — new finding";
            } elseif ($count < $allowed) {
                $problems[] = "{$key}: {$count} (baseline {$allowed}) — lower the baseline";
            }
        }
        foreach (array_diff_key($baseline, $actual) as $key => $count) {
            $problems[] = "{$key}: 0 (baseline {$count}) — remove the stale entry";
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Test]
    public function the_rules_see_what_they_are_meant_to_see(): void
    {
        // Mutation table: each line is a text the rule must catch / must let pass.
        self::assertMatchesRegularExpression(self::FOREIGN_NORM, 'gemäß DORA Art. 9');
        self::assertMatchesRegularExpression(self::FOREIGN_NORM, 'nach NIS-2 und BSIG § 30');
        self::assertDoesNotMatchRegularExpression(self::FOREIGN_NORM, 'gemäß ISO/IEC 27001 A.5.15 (Dorado)');
        self::assertMatchesRegularExpression(self::FIXED_PERIOD, 'innerhalb von 24 Stunden');
        self::assertMatchesRegularExpression(self::FIXED_PERIOD, 'every 12 months');
        self::assertDoesNotMatchRegularExpression(self::FIXED_PERIOD, 'alle {{ review.interval_months }} Monate');
        self::assertMatchesRegularExpression(self::GENERATOR_META, "**Sprache:** Deutsch (Sie-Form)");
        self::assertMatchesRegularExpression(self::GENERATOR_META, '*Norm-Anker: A.5.9 | Edition: 1 | Sprache: Deutsch*');
        self::assertDoesNotMatchRegularExpression(self::GENERATOR_META, 'Die Sprache der Verträge ist Deutsch.');

        self::assertMatchesRegularExpression(self::GERMAN_IN_ENGLISH, '### Anhang DE — Change Management Policy');
        self::assertMatchesRegularExpression(self::GERMAN_IN_ENGLISH, 'Leaver werden binnen 24 Stunden gesperrt');
        self::assertDoesNotMatchRegularExpression(self::GERMAN_IN_ENGLISH, 'Leavers are deprovisioned within 24 hours.');

        $corpus = ['gemäß' => true, 'für' => true, 'Maßnahme' => true];
        self::assertSame(['gemaess', 'Massnahme'], self::transliterations('gemaess der Massnahme, Prozess', $corpus));
        self::assertSame([], self::transliterations('Masse, aktuell, neue Steuer', $corpus));
    }

    /** @return array<string, int> "rule|locale|policy" => count */
    private function findings(): array
    {
        $found = [];
        $add = static function (string $key, int $count) use (&$found): void {
            if ($count > 0) {
                $found[$key] = ($found[$key] ?? 0) + $count;
            }
        };

        // ISO base texts: what every ISO organisation gets, whatever else it adopted.
        foreach (['de', 'en'] as $locale) {
            $strings = self::strings('iso27001', $locale);
            foreach (SeedIsoPolicyTemplatesCommand::TEMPLATES as $row) {
                $prefix = 'policy.iso27001.' . $row['translation_topic'] . '.';
                // As an ISO-only organisation gets it: sentences woven in for further norms ({{#dora}}…{{/dora}}) dropped.
                $text = WovenPolicyText::resolveBlocks(implode("\n", array_filter($strings, static fn (string $k): bool => str_starts_with($k, $prefix), ARRAY_FILTER_USE_KEY)), []);
                self::assertNotSame('', $text, "no text for {$row['key']} ({$locale})");
                $add("foreign_norm|{$locale}|{$row['topic']}", preg_match_all(self::FOREIGN_NORM, $text));
                $add("fixed_period|{$locale}|{$row['topic']}", preg_match_all(self::FIXED_PERIOD, $text));
            }
        }

        // Every policy text of every standard: language and generator meta.
        $list = array_fill_keys(self::wordList(), true);
        foreach (self::policyTexts() as $domain => $text) {
            $add("transliteration|de|{$domain}", \count(array_filter(
                preg_split('/[^\p{L}]+/u', $text) ?: [],
                static fn (string $w): bool => isset($list[$w]),
            )));
            $add("generator_meta|de|{$domain}", preg_match_all(self::GENERATOR_META, $text));
            $enFile = self::ROOT . '/translations/' . $domain . '.en.yaml';
            if (is_file($enFile)) {
                $enText = implode("\n", self::flatten(Yaml::parseFile($enFile)));
                $add("generator_meta|en|{$domain}", preg_match_all(self::GENERATOR_META, $enText));
                $add("untranslated|en|{$domain}", preg_match_all(self::GERMAN_IN_ENGLISH, $enText));
            }
        }

        return $found;
    }

    /** @return array<string, string> domain => German policy text */
    private static function policyTexts(): array
    {
        $texts = [];
        foreach (glob(self::ROOT . '/translations/policy_*.de.yaml') ?: [] as $file) {
            $domain = basename($file, '.de.yaml');
            if ($domain !== 'policy_wizard') { // the wizard's own UI, not policy text
                $texts[$domain] = implode("\n", self::flatten(Yaml::parseFile($file)));
            }
        }

        return $texts;
    }

    /** @return list<string> */
    private static function wordList(): array
    {
        return array_values(array_filter(array_map('trim', file(self::WORD_LIST) ?: [])));
    }

    /** @return list<string> transliterated words in the policy texts, found against their corrected spellings */
    private function detectedTransliterations(): array
    {
        $texts = self::policyTexts();
        $corpus = [];
        foreach ($texts as $text) {
            foreach (preg_split('/[^\p{L}]+/u', $text) ?: [] as $word) {
                if (preg_match('/[äöüÄÖÜß]/u', $word)) {
                    $corpus[$word] = true;
                }
            }
        }
        $found = [];
        foreach ($texts as $text) {
            foreach (self::transliterations($text, $corpus) as $word) {
                $found[$word] = true;
            }
        }

        return array_keys($found);
    }

    /**
     * Words spelt with ae/oe/ue/ss whose umlaut/ß spelling occurs in the policy texts —
     * "gemaess" (gemäß exists), not "aktuell" or "Prozess" (no "aktüll", no "Prozeß").
     *
     * @param array<string, true> $corpus words with umlaut or ß
     *
     * @return list<string>
     */
    private static function transliterations(string $text, array $corpus): array
    {
        $hits = [];
        foreach (preg_split('/[^\p{L}]+/u', $text) ?: [] as $word) {
            if (!preg_match('/ae|oe|ue|Ae|Oe|Ue|ss/', $word)) {
                continue;
            }
            foreach (self::spellings($word) as $candidate) {
                if ($candidate !== $word && isset($corpus[$candidate])) {
                    $hits[] = $word;
                    break;
                }
            }
        }

        return $hits;
    }

    /**
     * Every way to read ae/oe/ue/ss in $word as ä/ö/ü/ß (each occurrence on or off).
     *
     * @return list<string>
     */
    private static function spellings(string $word): array
    {
        $parts = preg_split('/(ae|oe|ue|Ae|Oe|Ue|ss)/', $word, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$word];
        $map = ['ae' => 'ä', 'oe' => 'ö', 'ue' => 'ü', 'Ae' => 'Ä', 'Oe' => 'Ö', 'Ue' => 'Ü', 'ss' => 'ß'];
        $results = [''];
        foreach ($parts as $part) {
            $options = isset($map[$part]) ? [$part, $map[$part]] : [$part];
            $next = [];
            foreach ($results as $prefix) {
                foreach ($options as $option) {
                    $next[] = $prefix . $option;
                }
            }
            $results = \count($next) > 64 ? \array_slice($next, 0, 64) : $next;
        }

        return $results;
    }

    /** @return array<string, string> translation key => text, over every domain of the standard */
    private static function strings(string $standard, string $locale): array
    {
        $strings = [];
        foreach (PolicyTranslationDomains::for($standard) as $domain) {
            $file = self::ROOT . "/translations/{$domain}.{$locale}.yaml";
            if (is_file($file)) {
                $strings += self::flatten(Yaml::parseFile($file));
            }
        }

        return $strings;
    }

    /** @return array<string, string> */
    private static function flatten(mixed $node, string $prefix = ''): array
    {
        if (\is_string($node)) {
            return [$prefix => $node];
        }
        if (!\is_array($node)) {
            return [];
        }
        $out = [];
        foreach ($node as $key => $value) {
            $out += self::flatten($value, $prefix === '' ? (string) $key : $prefix . '.' . $key);
        }

        return $out;
    }
}
