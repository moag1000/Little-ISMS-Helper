<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Service\PolicyWizard\Terms\PolicyTerms;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Begriffe und Fristen (config/policy_parameters/terms.yaml), over every policy template of every norm, German and
 * English:
 *
 * - complete: every open time word a policy uses ("zeitnah", "promptly", "anlassbezogen") is a defined term or one
 *   of its synonyms — no word without a central definition;
 * - once: the definitions stand in the Leitlinie (ISO top_level), with every word and synonym and the value from the
 *   security profile; no other policy carries a term value;
 * - no break: a sentence that pairs a term with a longer period than the term's default ("unverzüglich, spätestens
 *   72 Stunden") reads as a second, looser definition. Counted per policy domain (term_looser) beside the synonyms
 *   texts still use (synonym), and sentences in which staff or suppliers report a security event only
 *   "unverzüglich" (report_chain: the legal clock starts with their awareness, so they report "sofort"); the counts sit in Fixtures/policy_term_findings.json and may only go down — the
 *   rework of each topic (N4) brings them to zero. `UPDATE_POLICY_TERM_BASELINE=1` rewrites the file.
 */
final class PolicyTermsContractTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';
    private const string BASELINE = __DIR__ . '/Fixtures/policy_term_findings.json';

    /**
     * Every open word for a period, a cadence or a quality a policy text could use — found by the inventory of
     * 2026-12-04 over all templates plus the usual alternatives. A word here that a text uses must be defined.
     *
     * @var array<string, list<string>>
     */
    private const array OPEN_WORDS = [
        'de' => [
            'sofort', 'unmittelbar', 'umgehend', 'unverzüglich', 'ohne schuldhaftes Zögern', 'ohne Verzögerung',
            'baldmöglichst', 'schnellstmöglich', 'so bald wie möglich', 'möglichst schnell', 'alsbald', 'in Kürze',
            'zeitnah', 'kurzfristig', 'zügig', 'rechtzeitig', 'frühzeitig', 'regelmäßig', 'periodisch',
            'turnusmäßig', 'wiederkehrend', 'in angemessenen Abständen', 'von Zeit zu Zeit', 'laufend',
            'kontinuierlich', 'fortlaufend', 'ständig', 'fristgerecht', 'zeitgerecht', 'fristgemäß', 'anlassbezogen',
            'ad hoc', 'angemessen',
        ],
        'en' => [
            'immediately', 'without undue delay', 'without delay', 'promptly', 'as soon as possible',
            'as soon as practicable', 'shortly', 'timely', 'in a timely manner', 'in good time', 'regularly',
            'regular', 'periodically', 'periodic', 'recurring', 'at appropriate intervals', 'from time to time',
            'continuously', 'continuous', 'ongoing', 'continual', 'on time', 'event-driven', 'ad hoc',
            'appropriate',
        ],
    ];

    /** A sentence about the report to an authority: it keeps the law's words ("unverzüglich, in jedem Fall innerhalb von 72 Stunden"). */
    private const array AUTHORITY = [
        'de' => '/\b(Behörde|Behoerde|BSI|BaFin|Aufsicht|CSIRT|zuständige|zustaendige|Frühwarnung|Fruehwarnung)\p{L}*/iu',
        'en' => '/\b(authorit|BSI|BaFin|supervis|CSIRT|competent|early warning)\p{L}*/iu',
    ];

    private const string PERIOD = '/(\d+)\s*(Stunden|Std\.|h|hours|Arbeitstagen|Arbeitstage|Werktagen|Werktage|working days|business days|Kalendertagen|Tagen|Tage|days)\b/iu';

    #[Test]
    public function every_open_time_word_a_policy_uses_is_defined(): void
    {
        $terms = self::terms();
        $undefined = [];
        foreach (['de', 'en'] as $locale) {
            $defined = array_map(static fn (array $e): string => mb_strtolower($e['word']), $terms->words($locale));
            $text = implode("\n", self::policyTexts($locale));
            foreach (self::OPEN_WORDS[$locale] as $word) {
                if (!\in_array(mb_strtolower($word), $defined, true) && preg_match(PolicyTerms::pattern($word, $locale), $text) === 1) {
                    $undefined[] = "{$locale}: {$word}";
                }
            }
        }

        self::assertSame([], $undefined, "Open words without a definition in config/policy_parameters/terms.yaml:\n" . implode("\n", $undefined));
    }

    #[Test]
    public function the_leitlinie_defines_every_term_once(): void
    {
        $terms = self::terms();
        foreach (['de', 'en'] as $locale) {
            $iso = self::flatten(Yaml::parseFile(self::ROOT . "/translations/policy_iso27001.{$locale}.yaml"));
            $leitlinie = $iso['policy.iso27001.top_level.v1.body'] ?? '';
            self::assertNotSame('', $leitlinie);
            foreach ($terms->words($locale) as $entry) {
                self::assertMatchesRegularExpression(PolicyTerms::pattern($entry['word'], $locale), $leitlinie, "{$locale}: the Leitlinie does not define „{$entry['word']}“");
            }
            // A legal term keeps its legal meaning: its row says so, the value beside it is only an internal limit.
            foreach ($terms->legalTerms() as $key) {
                $word = ($terms->all() + PolicyTerms::MEANINGS)[$key]['words'][$locale];
                $marker = $locale === 'de' ? 'Rechtsbegriff' : 'legal term';
                self::assertMatchesRegularExpression('/(\|\s*|\*\*)' . preg_quote($word, '/') . '(\*\*)? \(' . $marker . '/u', $leitlinie, "{$locale}: „{$word}“ is not marked as a legal term");
            }
            foreach ($terms->all() as $key => $definition) {
                $variable = $definition['template_slot']['interpolate'];
                self::assertStringContainsString('{{ ' . $variable . ' }}', $leitlinie, "{$locale}: no value for {$key} in the Leitlinie");
                foreach (self::policyTexts($locale) as $domain => $text) {
                    $own = $domain === 'policy_iso27001' ? str_replace($leitlinie, '', $text) : $text;
                    self::assertStringNotContainsString($variable, $own, "{$locale}: {$domain} states {$key} a second time");
                }
            }
        }
    }

    #[Test]
    public function the_profile_order_and_the_defaults_hold(): void
    {
        $terms = self::terms();
        self::assertSame([], $terms->orderViolations([]), 'the defaults contradict each other');
        // Mutation: "sofort" longer than "unverzüglich" is refused.
        self::assertSame(
            [['term' => 'term_immediately', 'limit' => 'term_without_delay']],
            $terms->orderViolations(['term_immediately' => 48]),
        );
        foreach ($terms->all() as $key => $definition) {
            self::assertContains($definition['unit'] ?? null, ['hours', 'working_days', 'months'], "{$key}: unit");
            self::assertSame('terms', $definition['category'] ?? null, "{$key}: category");
            self::assertIsString($definition['words']['de'] ?? null, "{$key}: German word");
            self::assertIsString($definition['words']['en'] ?? null, "{$key}: English word");
        }
    }

    #[Test]
    public function term_findings_do_not_grow(): void
    {
        $actual = $this->findings();
        ksort($actual);
        if (getenv('UPDATE_POLICY_TERM_BASELINE') === '1') {
            file_put_contents(self::BASELINE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
            self::markTestSkipped('baseline rewritten');
        }
        /** @var array<string, int> $baseline */
        $baseline = json_decode((string) file_get_contents(self::BASELINE), true, flags: JSON_THROW_ON_ERROR);

        $problems = [];
        foreach ($actual as $key => $count) {
            $allowed = $baseline[$key] ?? 0;
            if ($count !== $allowed) {
                $problems[] = $count > $allowed ? "{$key}: {$count} (allowed {$allowed}) — new finding" : "{$key}: {$count} (baseline {$allowed}) — lower the baseline";
            }
        }
        foreach (array_diff_key($baseline, $actual) as $key => $count) {
            $problems[] = "{$key}: 0 (baseline {$count}) — remove the stale entry";
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Test]
    public function only_the_fixed_terms_of_norms_and_laws_are_left_out(): void
    {
        $de = PolicyTerms::withoutFixedPhrases('Die kontinuierliche Verbesserung und die kontinuierliche Überwachung.', 'de');
        self::assertStringNotContainsString('Verbesserung', $de);
        self::assertMatchesRegularExpression(PolicyTerms::pattern('kontinuierlich'), $de);
        $en = PolicyTerms::withoutFixedPhrases('Continual improvement through continual monitoring.', 'en');
        self::assertStringNotContainsString('improvement', $en);
        self::assertMatchesRegularExpression(PolicyTerms::pattern('continual', 'en'), $en);
    }

    #[Test]
    public function the_looser_rule_sees_what_it_is_meant_to_see(): void
    {
        $terms = self::terms();
        self::assertSame(1, self::looser($terms, 'de', 'Das Team wird unverzüglich, spätestens innerhalb von 72 Stunden informiert.'));
        self::assertSame(0, self::looser($terms, 'de', 'Die Behörde wird unverzüglich, in jedem Fall innerhalb von 72 Stunden informiert.'));
        self::assertSame(0, self::looser($terms, 'de', 'Die Leitung wird unverzüglich informiert, spätestens nach 4 Stunden.'));
        self::assertSame(1, self::looser($terms, 'en', 'Report promptly and within 5 business days.'));
        self::assertSame(0, self::looser($terms, 'de', 'Das Protokoll wird 72 Stunden aufbewahrt.'));
    }

    #[Test]
    public function the_report_chain_rule_sees_what_it_is_meant_to_see(): void
    {
        $terms = self::terms();
        self::assertSame(1, self::slowReport($terms, 'de', 'Mitarbeitende melden vermutete Sicherheitsereignisse unverzüglich.'));
        self::assertSame(1, self::slowReport($terms, 'en', 'Suppliers report security incidents without undue delay.'));
        self::assertSame(0, self::slowReport($terms, 'de', 'Mitarbeitende melden vermutete Sicherheitsereignisse sofort.'));
        // The legal duty towards the authority keeps the law's words.
        self::assertSame(0, self::slowReport($terms, 'de', 'Die Frühwarnung an das BSI erfolgt unverzüglich, spätestens nach 24 Stunden.'));
    }

    /**
     * Sentences in which someone inside the reporting chain (staff, supplier) reports a security event "unverzüglich":
     * the legal deadlines run from their awareness, so a day of internal slack can use them up (DelVO (EU) 2025/301
     * Art. 5(1)(a), NIS-2 Art. 23(4)(a)). The Leitlinie says "sofort" for this; sentences about the report to an
     * authority are left out, they keep the law's wording.
     */
    private static function slowReport(PolicyTerms $terms, string $locale, string $text): int
    {
        $report = $locale === 'de' ? '/\bmeld\p{L}*/iu' : '/\breport\p{L}*/iu';
        $event = $locale === 'de'
            ? '/(sicherheitsereignis|sicherheitsvorf|vorf(ä|ae)ll|ereignis|verlust|diebstahl|schwachstelle)/iu'
            : '/\b(security events?|security incidents?|incidents?|events?|loss|theft|vulnerabilit\p{L}*)\b/iu';
        $authority = self::AUTHORITY[$locale];
        $slow = array_filter($terms->words($locale), static fn (array $e): bool => $e['term'] === 'term_without_delay');
        $count = 0;
        foreach (preg_split('/(?<=[.;!?])\s+|\n+/u', $text) ?: [] as $sentence) {
            if (preg_match($report, $sentence) !== 1 || preg_match($event, $sentence) !== 1 || preg_match($authority, $sentence) === 1) {
                continue;
            }
            foreach ($slow as $entry) {
                if (preg_match(PolicyTerms::pattern($entry['word'], $locale), $sentence) === 1) {
                    ++$count;
                    break;
                }
            }
        }

        return $count;
    }

    /** @return array<string, int> "rule|locale|domain" => count */
    private function findings(): array
    {
        $terms = self::terms();
        $found = [];
        foreach (['de', 'en'] as $locale) {
            $leitlinie = self::flatten(Yaml::parseFile(self::ROOT . "/translations/policy_iso27001.{$locale}.yaml"))['policy.iso27001.top_level.v1.body'] ?? '';
            foreach (self::policyTexts($locale) as $domain => $text) {
                $text = str_replace($leitlinie, '', $text); // the definitions name every synonym on purpose
                $synonyms = 0;
                $plain = PolicyTerms::withoutFixedPhrases($text, $locale); // "kontinuierliche Verbesserung" is the norm's term
                foreach ($terms->words($locale) as $entry) {
                    if (!$entry['canonical']) {
                        $synonyms += preg_match_all(PolicyTerms::pattern($entry['word'], $locale), $plain);
                    }
                }
                if ($synonyms > 0) {
                    $found["synonym|{$locale}|{$domain}"] = $synonyms;
                }
                $looser = self::looser($terms, $locale, $text);
                if ($looser > 0) {
                    $found["term_looser|{$locale}|{$domain}"] = $looser;
                }
                $chain = self::slowReport($terms, $locale, $text);
                if ($chain > 0) {
                    $found["report_chain|{$locale}|{$domain}"] = $chain;
                }
            }
        }

        return $found;
    }

    /** Sentences that pair a deadline term with a period longer than the term's default. */
    private static function looser(PolicyTerms $terms, string $locale, string $text): int
    {
        $limits = [];
        foreach ($terms->words($locale) as $entry) {
            $definition = $terms->all()[$entry['term']] ?? null;
            if ($definition !== null && \in_array($definition['unit'], ['hours', 'working_days'], true)) {
                $limits[$entry['word']] = (int) $definition['default'] * ($definition['unit'] === 'working_days' ? 8 : 1);
            }
        }
        $count = 0;
        foreach (preg_split('/(?<=[.;!?])\s+|\n+/u', $text) ?: [] as $sentence) {
            $limit = null;
            foreach ($limits as $word => $hours) {
                if (preg_match(PolicyTerms::pattern($word, $locale), $sentence) === 1) {
                    $limit = $limit === null ? $hours : min($limit, $hours);
                }
            }
            // The law's own pair of legal term and maximum period is no second definition: the term keeps its legal meaning.
            if ($limit === null || preg_match(self::AUTHORITY[$locale], $sentence) === 1
                || preg_match_all(self::PERIOD, $sentence, $m, PREG_SET_ORDER) === 0) {
                continue;
            }
            foreach ($m as [, $number, $unit]) {
                $unit = mb_strtolower($unit);
                $hours = (int) $number * match (true) {
                    \in_array($unit, ['stunden', 'std.', 'h', 'hours'], true) => 1,
                    str_starts_with($unit, 'arbeitstag'), str_starts_with($unit, 'werktag'), \in_array($unit, ['working days', 'business days'], true) => 8,
                    default => 24,
                };
                if ($hours > $limit) {
                    ++$count;
                    break;
                }
            }
        }

        return $count;
    }

    private static function terms(): PolicyTerms
    {
        return new PolicyTerms(self::ROOT . '/config/policy_parameters/terms.yaml');
    }

    /** @return array<string, string> domain => every text of the domain in the locale */
    private static function policyTexts(string $locale): array
    {
        $texts = [];
        foreach (glob(self::ROOT . "/translations/policy_*.{$locale}.yaml") ?: [] as $file) {
            $domain = basename($file, ".{$locale}.yaml");
            if ($domain !== 'policy_wizard') { // the wizard's own UI, not policy text
                $texts[$domain] = implode("\n", self::flatten(Yaml::parseFile($file)));
            }
        }

        return $texts;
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
