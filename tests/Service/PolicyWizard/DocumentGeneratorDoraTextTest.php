<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\PolicyTemplate;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\DocumentGenerator;
use App\Service\PolicyWizard\DoraExtensionCatalogue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The DORA supplements of the ISO topic policies are DORA prose kept in the DORA
 * translation domain. The generator looked for them in the ISO domains only, so a DORA
 * organisation never got one (the unit test mocked the translator and could not see it).
 * This test runs the real translator: every topic of the DORA catalogue gets its text,
 * under a heading in the policy's language, in front of the closing note.
 */
final class DocumentGeneratorDoraTextTest extends KernelTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function topics(): iterable
    {
        foreach (['de', 'en'] as $locale) {
            foreach (array_keys(DoraExtensionCatalogue::EXTENSIONS) as $topic) {
                yield "{$topic} {$locale}" => [$topic, $locale];
            }
        }
    }

    #[Test]
    #[DataProvider('topics')]
    public function dora_supplement_is_appended_with_real_translations(string $topic, string $locale): void
    {
        self::bootKernel();
        $generator = static::getContainer()->get(DocumentGenerator::class);
        $localeSwitcher = static::getContainer()->get(LocaleSwitcher::class);

        $template = (new PolicyTemplate())->setStandard('iso27001')->setTopic($topic);
        $run = (new WizardRun())->setStandardsAdopted(['iso27001', 'dora']);
        $body = "# Policy\n\nRules.\n\n---\n*Closing note.*";

        $result = $localeSwitcher->runWithLocale(
            $locale,
            static fn (): string => $generator->appendDoraExtensionIfApplicable($template, $body, $run),
        );

        self::assertNotSame($body, $result, "no DORA text for {$topic} ({$locale})");
        self::assertStringNotContainsString('dora_extension', $result, 'raw translation key printed');
        self::assertMatchesRegularExpression('/\n## .*DORA/u', $result);
        self::assertStringEndsWith("---\n*Closing note.*\n", $result, 'supplement belongs in front of the closing note');
        if ($locale === 'en') {
            self::assertStringNotContainsString('Erweiterung', $result);
        }
    }

    #[Test]
    public function without_dora_nothing_is_appended(): void
    {
        self::bootKernel();
        $generator = static::getContainer()->get(DocumentGenerator::class);
        $template = (new PolicyTemplate())->setStandard('iso27001')->setTopic('top_level');
        $run = (new WizardRun())->setStandardsAdopted(['iso27001']);

        self::assertSame('# Policy', $generator->appendDoraExtensionIfApplicable($template, '# Policy', $run));
    }
}
