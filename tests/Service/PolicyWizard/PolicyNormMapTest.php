<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Service\PolicyWizard\NormMap\PolicyNormMap;
use App\Service\PolicyWizard\NormMap\WovenPolicyText;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The norm map (`config/policy_norm_map.yaml`) and the texts it describes stay in step: every
 * section it names exists in the German and English text, every ISO control the template links
 * has a row, every sentence woven in for a norm has that norm's rows (and every norm a name for
 * the table), and an ISO-only organisation gets none of the other norms' sentences.
 */
final class PolicyNormMapTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    #[Test]
    public function theMapAndTheTextsAgree(): void
    {
        $map = (new PolicyNormMap(self::ROOT . '/config/policy_norm_map.yaml'))->all();
        self::assertNotSame([], $map);
        $templates = array_column(SeedIsoPolicyTemplatesCommand::TEMPLATES, null, 'topic');
        $problems = [];

        foreach ($map as $topic => $norms) {
            foreach (['de', 'en'] as $locale) {
                $body = self::body($templates[$topic]['translation_topic'] ?? $topic, $locale);
                preg_match_all('/^## (\d+)\./m', $body, $headings);
                foreach ($norms as $norm => $references) {
                    foreach ($references as $reference => $sections) {
                        foreach (array_diff($sections, array_map('intval', $headings[1])) as $missing) {
                            $problems[] = "{$topic} {$locale}: {$norm} {$reference} names section {$missing}, the text has none";
                        }
                    }
                    if (self::normName($norm, $locale) === null) {
                        $problems[] = "{$locale}: no table name for {$norm} (policy_wizard.document.norm_table.standard)";
                    }
                }
                preg_match_all('/\{\{#([a-z0-9_]+)\}\}/', $body, $woven);
                foreach (array_diff(array_unique($woven[1]), array_keys($norms), [WovenPolicyText::NIS2_REPORTING]) as $norm) {
                    $problems[] = "{$topic} {$locale}: a sentence is woven in for {$norm}, the map has no row for it";
                }
                self::assertDoesNotMatchRegularExpression('/\(A\.\d+\.\d+/', $body, "{$topic} {$locale}: norm references belong in the table");
            }
            $linked = $templates[$topic]['linked_annex_a_controls'] ?? [];
            foreach (array_diff($linked, array_keys($norms['iso27001'] ?? [])) as $control) {
                $problems[] = "{$topic}: the template links {$control}, the table has no row for it";
            }
        }

        self::assertSame([], $problems, implode("\n", $problems));
    }

    #[Test]
    public function blocksStayOnlyForAdoptedNorms(): void
    {
        $text = "- eins\n{{#dora}}- nur DORA{{/dora}}\n- zwei\nSatz.{{#c5}} Nur C5.{{/c5}} Ende.";

        self::assertSame("- eins\n- zwei\nSatz. Ende.", WovenPolicyText::resolveBlocks($text, []));
        self::assertSame("- eins\n- nur DORA\n- zwei\nSatz. Nur C5. Ende.", WovenPolicyText::resolveBlocks($text, ['dora', 'c5']));
    }

    #[Test]
    public function rowsAreThoseOfTheAdoptedNorms(): void
    {
        $map = new PolicyNormMap(self::ROOT . '/config/policy_norm_map.yaml');

        self::assertSame(['iso27001'], array_keys($map->rowsFor('access_control', [])));
        self::assertSame(['iso27001', 'dora'], array_keys($map->rowsFor('access_control', ['dora', 'bcm'])));
    }

    /**
     * Reporting chains of the incident policy (primary texts read 2026-12-25: BSIG § 28 Abs. 6 Nr. 1, § 32, § 35 at
     * gesetze-im-internet.de; DSGVO Art. 33, 34; delegated regulation (EU) 2025/301 Art. 5 in docs/compliance/rechtstexte):
     * a financial undertaking under DORA is outside §§ 30–39 BSIG, so its text carries the DORA chain only — never both.
     */
    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('locales')]
    public function theIncidentTextCarriesOneReportingChainPerNormSet(string $locale, string $nis2Chain, string $doraChain, string $gdprChain): void
    {
        $body = self::body('incident_management', $locale);

        $nis2 = WovenPolicyText::resolveBlocks($body, ['nis2']);
        self::assertStringContainsString($nis2Chain, $nis2);
        self::assertStringNotContainsString($doraChain, $nis2);

        $both = WovenPolicyText::resolveBlocks($body, ['nis2', 'dora']);
        self::assertStringContainsString($doraChain, $both);
        self::assertStringNotContainsString($nis2Chain, $both, 'a DORA entity does not report twice');

        self::assertStringNotContainsString($nis2Chain, WovenPolicyText::resolveBlocks($body, []));
        self::assertStringNotContainsString($gdprChain, WovenPolicyText::resolveBlocks($body, ['nis2', 'dora']));
        self::assertStringContainsString($gdprChain, WovenPolicyText::resolveBlocks($body, ['gdpr']));
    }

    /** @return iterable<string, array{string, string, string, string}> */
    public static function locales(): iterable
    {
        yield 'de' => ['de', 'Fortschrittsmeldung', 'Zwischenmeldung spätestens 72 Stunden nach der Erstmeldung', 'binnen 72 Stunden nach Kenntnis gemeldet'];
        yield 'en' => ['en', 'progress report', 'intermediate report no later than 72 hours after the initial notification', 'within 72 hours of becoming aware'];
    }

    #[Test]
    public function aDoraEntityHasNoNis2RowsAndNoNis2SentencesBecauseTheBsigExcludesIt(): void
    {
        $map = new PolicyNormMap(self::ROOT . '/config/policy_norm_map.yaml');

        $nis2 = $map->rowsFor('incident_management', ['nis2'])['nis2'];
        self::assertArrayHasKey('BSIG § 32', $nis2);
        self::assertArrayHasKey('Art. 23', $nis2);
        self::assertArrayNotHasKey('nis2', $map->rowsFor('incident_management', ['nis2', 'dora']), '§ 28 Abs. 6 Nr. 1 BSIG: no NIS-2 rows for DORA');
        self::assertArrayHasKey('dora', $map->rowsFor('incident_management', ['nis2', 'dora']));
        self::assertArrayHasKey('Art. 33, 34', $map->rowsFor('incident_management', ['gdpr'])['gdpr']);

        $templates = array_column(SeedIsoPolicyTemplatesCommand::TEMPLATES, null, 'topic');
        foreach (array_keys($map->all()) as $topic) {
            foreach (['de', 'en'] as $locale) {
                $body = self::body($templates[$topic]['translation_topic'] ?? $topic, $locale);
                self::assertSame(
                    WovenPolicyText::resolveBlocks($body, ['dora']),
                    WovenPolicyText::resolveBlocks($body, ['nis2', 'dora']),
                    "{$topic} {$locale}: NIS-2 sentences must not stand in a DORA entity's text",
                );
            }
        }
    }

    private static function body(string $topic, string $locale): string
    {
        $strings = Yaml::parseFile(self::ROOT . "/translations/policy_iso27001.{$locale}.yaml");

        return (string) ($strings['policy']['iso27001'][$topic]['v1']['body'] ?? '');
    }

    private static function normName(string $norm, string $locale): ?string
    {
        $strings = Yaml::parseFile(self::ROOT . "/translations/policy_wizard.{$locale}.yaml");

        return $strings['policy_wizard']['document']['norm_table']['standard'][$norm] ?? null;
    }
}
