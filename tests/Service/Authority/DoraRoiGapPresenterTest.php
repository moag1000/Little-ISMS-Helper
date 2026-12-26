<?php

declare(strict_types=1);

namespace App\Tests\Service\Authority;

use App\Service\Authority\DoraRoiGapPresenter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Yaml\Yaml;

final class DoraRoiGapPresenterTest extends TestCase
{
    private function presenter(): DoraRoiGapPresenter
    {
        $urls = $this->createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn (string $route, array $params = []): string => '/' . $route . ($params === [] ? '' : '/' . implode(',', $params)));

        return new DoraRoiGapPresenter($urls);
    }

    #[Test]
    public function everyGapLinksToTheWhereItIsMaintained(): void
    {
        $gap = static fn (string $template, string $ref = ''): array => ['template' => $template, 'column' => 'c0010', 'reason' => 'x', 'subject' => 'S', 'ref' => $ref];

        $rows = $this->presenter()->present([
            $gap('B_02.01', 'supplier:7'),
            $gap('B_06.01', 'business_process:12'),
            $gap('B_01.01'),
            $gap('B_06.01'),
            $gap('B_02.02'),
        ]);

        self::assertSame(
            ['/app_supplier_edit/7', '/app_business_process_edit/12', '/admin_tenant_compliance_settings_current', '/app_business_process_index', '/app_supplier_index'],
            array_column($rows, 'url'),
        );
    }

    #[Test]
    public function everyReasonTheExportersEmitHasAGermanAndEnglishText(): void
    {
        $reasons = [];
        foreach (['DoraRoiCsvExporter', 'DoraRoiContractTables'] as $class) {
            $source = (string) file_get_contents(__DIR__ . '/../../../src/Service/Authority/' . $class . '.php');
            preg_match_all("/'((?:missing|duplicate|overarching|unconfirmed|template)_[a-z_]+)'/", $source, $m);
            $reasons = [...$reasons, ...$m[1]];
        }
        self::assertContains('missing_critical_contract_field', $reasons, 'the scan finds the reasons');
        foreach (['de', 'en'] as $locale) {
            $texts = Yaml::parseFile(__DIR__ . '/../../../translations/eu_authorities.' . $locale . '.yaml')['dora']['roi']['gap'];
            foreach (array_unique($reasons) as $reason) {
                self::assertArrayHasKey($reason, $texts, "$locale text for $reason");
            }
        }
    }
}
