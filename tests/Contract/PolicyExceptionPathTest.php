<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * One way to deviate from a policy: the exception procedure of the information security policy (a time-limited
 * risk acceptance in the risk register, approved under the risk methodology). A specific policy may name
 * exceptions only by pointing to that procedure; it must not invent its own approver, register or period.
 */
final class PolicyExceptionPathTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function locales(): iterable
    {
        yield 'de' => ['de', 'Ausnahme', 'Informationssicherheits-Leitlinie'];
        yield 'en' => ['en', 'xception', 'information security policy'];
    }

    #[Test]
    #[DataProvider('locales')]
    public function specificPoliciesOnlyPointToTheLeitlinieForExceptions(string $locale, string $word, string $pointer): void
    {
        $strings = Yaml::parseFile(__DIR__ . "/../../translations/policy_iso27001.{$locale}.yaml");
        $problems = [];
        foreach ($strings['policy']['iso27001'] as $topic => $template) {
            $body = (string) ($template['v1']['body'] ?? '');
            if ($topic === 'top_level' || $body === '') {
                continue;
            }
            $body = (string) preg_replace(['/\{\{[#\/][a-z0-9_]+\}\}/', '/^#+ .*$/m'], '', $body); // markers and headings
            foreach (preg_split('/(?<=[.;:])\s+|\R/u', $body) ?: [] as $sentence) {
                if (!str_contains($sentence, $word) || str_contains($sentence, $pointer)) {
                    continue;
                }
                // The one permission-level notion (a right outside a role) is no deviation path.
                if (str_contains($sentence, 'Einzelrechte') || str_contains($sentence, 'Individual rights')) {
                    continue;
                }
                $problems[] = $locale . ' ' . $topic . ': ' . mb_substr(trim($sentence), 0, 120);
            }
        }
        self::assertSame([], $problems, 'exceptions must follow the Leitlinie procedure');
    }

    #[Test]
    #[DataProvider('locales')]
    public function theLeitlinieNamesTheOnePathAndNoSecondRegister(string $locale, string $word, string $pointer): void
    {
        $body = (string) Yaml::parseFile(__DIR__ . "/../../translations/policy_iso27001.{$locale}.yaml")['policy']['iso27001']['top_level']['v1']['body'];

        self::assertStringContainsString($locale === 'de' ? 'Risikoregister' : 'risk register', $body);
        self::assertStringContainsString($locale === 'de' ? 'Risikomethodik genehmigt' : 'approved under the risk methodology', $body);
    }
}
