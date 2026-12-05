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
                foreach (array_diff(array_unique($woven[1]), array_keys($norms)) as $norm) {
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
