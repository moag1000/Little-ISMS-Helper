<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyParameter;

use App\Service\PolicyParameter\PolicyParameterCatalog;
use App\Service\PolicyParameter\PolicyParameterVariables;
use App\Service\PolicyWizard\PolicyVariableSubstitutor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * One reporting channel for security events: one value in the security profile, the same words in every text that
 * names it, and no silent green when nobody has set it (the open marker blocks the approval).
 */
final class SecurityEventReportChannelTest extends TestCase
{
    private const string SLOT = 'isms.report.channel';

    private function variables(): PolicyParameterVariables
    {
        return new PolicyParameterVariables(new PolicyParameterCatalog(\dirname(__DIR__, 3) . '/config/policy_parameters'));
    }

    #[Test]
    public function an_unset_channel_has_no_default_and_leaves_the_text_open(): void
    {
        $vars = $this->variables()->build([]);
        self::assertArrayHasKey(self::SLOT, $vars);
        self::assertNull($vars[self::SLOT]);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id, array $p): string => '[zu ergänzen: ' . $p['%name%'] . ']',
        );
        $body = PolicyVariableSubstitutor::apply('melden über {{ ' . self::SLOT . ' }}.', $vars, $translator);

        self::assertSame([self::SLOT], PolicyVariableSubstitutor::openNames($body));
    }

    #[Test]
    public function a_set_channel_reaches_the_text(): void
    {
        $vars = $this->variables()->build(['security_event_report_channel' => 'meldung@example.org']);

        self::assertSame('meldung@example.org', $vars[self::SLOT]);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function languages(): iterable
    {
        // [language, vague wording, staff-report sentence, legal clock sentence (authority, recipients, interim)]
        yield 'de' => ['de', '/Meldewege\b/u', '/\bmeld(?:en|et)\b|gemeldet/u',
            '/Behörde|Aufsicht|Empfänger der Dienste|Zwischenmeldung|Betroffene/u'];
        yield 'en' => ['en', '/reporting channels\b|defined reporting channel/u', '/\breport(?:s|ed)?\b/u',
            '/authorit|Recipients of the services|intermediate|data subjects|supervisory/u'];
    }

    /**
     * @return list<string> the sentences of the domain's texts
     */
    private static function sentences(string $lang): array
    {
        $file = \dirname(__DIR__, 3) . '/translations/policy_iso27001.' . $lang . '.yaml';
        $out = [];
        $lines = (string) preg_replace('~\{\{#(dora|nis2|nis2_reporting|gdpr)\}\}.*?\{\{/\1\}\}~su', '', (string) file_get_contents($file));
        foreach (explode("\n", $lines) as $line) {
            // Labels and placeholders of the tailoring fields are form text, not policy text.
            if (preg_match('/^\s*(label|placeholder):/', $line) === 1) {
                continue;
            }
            foreach (preg_split('/(?<=[.;:])\s+/u', trim($line)) ?: [] as $sentence) {
                $out[] = $sentence;
            }
        }

        return $out;
    }

    #[Test]
    #[DataProvider('languages')]
    public function the_texts_name_the_value_and_no_vague_channel(string $lang, string $vague, string ...$unused): void
    {
        $sentences = self::sentences($lang);

        $named = array_filter($sentences, static fn (string $s): bool => str_contains($s, '{{ ' . self::SLOT . ' }}'));
        self::assertGreaterThanOrEqual(3, \count($named), 'staff, incident and handling texts name the channel by value');

        $vagueOnes = array_map(
            static fn (string $s): string => mb_substr($s, 0, 100),
            array_values(array_filter($sentences, static fn (string $s): bool => preg_match($vague, $s) === 1)),
        );
        self::assertSame([], $vagueOnes, 'no vague "known reporting channels" beside the value');
    }

    #[Test]
    #[DataProvider('languages')]
    public function staff_and_suppliers_report_immediately_never_without_undue_delay(
        string $lang,
        string $vague,
        string $staffReport,
        string $legalClock,
    ): void {
        $legal = $lang === 'de' ? '/unverzüglich/u' : '/without undue delay/u';
        $wrong = [];
        foreach (self::sentences($lang) as $s) {
            if (preg_match($legal, $s) === 1 && preg_match($staffReport, $s) === 1 && preg_match($legalClock, $s) !== 1) {
                $wrong[] = mb_substr($s, 0, 120);
            }
        }

        // A staff report starts the legal clock: "sofort", the legal term stays for what the organisation owes the authority.
        self::assertSame([], $wrong);
    }
}
