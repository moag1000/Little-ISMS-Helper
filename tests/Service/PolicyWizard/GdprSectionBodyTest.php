<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Service\PolicyWizard\GdprSectionCatalogue;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * GDPR sections become DocumentSections of an ISO policy that the DPO approves, so every
 * catalogue row must target an ISO topic that is still generated and have text in DE and EN —
 * otherwise the section is silently dropped (e.g. after merging policies).
 */
final class GdprSectionBodyTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    #[Test]
    public function every_gdpr_section_has_authored_text_on_a_real_iso_topic(): void
    {
        $topics = array_column(SeedIsoPolicyTemplatesCommand::TEMPLATES, 'topic');
        foreach (GdprSectionCatalogue::SECTIONS as $row) {
            self::assertContains($row['iso_topic'], $topics, "GDPR section {$row['section_key']} targets no ISO topic");
            foreach (['de', 'en'] as $lang) {
                self::assertNotSame(
                    '',
                    self::lookup("policy_privacy_sections.{$lang}.yaml", GdprSectionCatalogue::bodyKey($row['iso_topic'], $row['section_key'])),
                    "gdpr/{$lang}: {$row['section_key']}",
                );
            }
        }
        foreach (['de', 'en'] as $lang) {
            self::assertNotSame('', self::lookup("policy_privacy_batch1.{$lang}.yaml", 'policy.gdpr.iso_a534_thin_host.v1.body'), "A.5.34 host/{$lang}");
        }
    }

    private static function lookup(string $file, string $key): string
    {
        $path = self::ROOT . '/translations/' . $file;
        if (!is_file($path)) {
            return '';
        }
        $node = Yaml::parseFile($path);
        foreach (explode('.', $key) as $segment) {
            if (!is_array($node) || !array_key_exists($segment, $node)) {
                return '';
            }
            $node = $node[$segment];
        }

        return is_string($node) ? $node : '';
    }
}
