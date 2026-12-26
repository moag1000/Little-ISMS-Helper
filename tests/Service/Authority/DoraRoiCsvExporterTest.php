<?php

declare(strict_types=1);

namespace App\Tests\Service\Authority;

use App\Entity\BusinessProcess;
use App\Entity\DoraSubcontractor;
use App\Entity\Supplier;
use App\Entity\SupplierDoraContract;
use App\Entity\Tenant;
use App\Repository\Authority\DoraRegisterOfInformationRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\SupplierRepository;
use App\Service\Authority\DoraRoiCodeLists;
use App\Service\Authority\DoraRoiContractTables;
use App\Service\Authority\DoraRoiCsvExporter;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The register package has to pass the ESA technical checks (structure, file names, headers,
 * filing indicators, keys), so these tests read the ZIP the way the portal does.
 */
#[AllowMockObjectsWithoutExpectations]
final class DoraRoiCsvExporterTest extends TestCase
{
    private const string LEI = '529900T8BM49AURSDO55';

    private Tenant $tenant;
    private SupplierRepository $supplierRepo;
    private DoraRoiCodeLists $lists;
    private DoraRegisterOfInformationRepository $registers;
    private BusinessProcessRepository $processes;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->tenant = new Tenant();
        $this->tenant->setName('ACME Bank');
        $this->tenant->setLeiCode(self::LEI);
        $this->tenant->setAddressCountry('DE');
        $this->now = new DateTimeImmutable('2026-03-10 09:15:30.123456');
        $this->lists = new DoraRoiCodeLists(__DIR__ . '/../../../config/dora_roi');
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([]);
        $this->registers = $this->createMock(DoraRegisterOfInformationRepository::class);
        $this->registers->method('findAllForTenant')->willReturn([]);
        $this->processes = $this->createMock(BusinessProcessRepository::class);
        $this->processes->method('findDoraFunctions')->willReturn([]);
    }

    private function exporter(): DoraRoiCsvExporter
    {
        return new DoraRoiCsvExporter($this->supplierRepo, $this->lists, $this->registers, $this->processes, new DoraRoiContractTables($this->lists));
    }

    private function supplier(string $name, ?string $lei, ?string $country = 'IE'): Supplier
    {
        $s = new Supplier();
        $s->setName($name);
        $s->setLeiCode($lei);
        $s->setCountryOfHeadOffice($country);

        return $s;
    }

    /** @return array<string, string> path => content */
    private function unzip(): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'roi-test-');
        file_put_contents($tmp, $this->exporter()->generateZip($this->tenant, $this->now));
        $zip = new ZipArchive();
        self::assertTrue($zip->open($tmp));
        $files = [];
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $files[(string) $zip->getNameIndex($i)] = (string) $zip->getFromIndex($i);
        }
        $zip->close();
        unlink($tmp);

        return $files;
    }

    #[Test]
    public function packageNameFollowsTheEsaSchemeWithStandOfThePreviousYear(): void
    {
        self::assertSame(
            self::LEI . '.IND_DE_DORA010100_DORA_2025-12-31_20260310091530123',
            $this->exporter()->packageName($this->tenant, $this->now),
        );
    }

    #[Test]
    public function zipHasRootFolderNamedLikeTheZipWithReportsAndMetaInf(): void
    {
        $root = $this->exporter()->packageName($this->tenant, $this->now);
        $files = $this->unzip();

        foreach (['META-INF/reportPackage.json', 'reports/report.json', 'reports/parameters.csv', 'reports/FilingIndicators.csv', 'reports/b_01.01.csv'] as $path) {
            self::assertArrayHasKey($root . '/' . $path, $files, $path);
        }
        foreach (array_keys($files) as $path) {
            self::assertStringStartsWith($root . '/', $path);
        }
    }

    #[Test]
    public function parametersMatchTheFileName(): void
    {
        $files = $this->unzip();
        $root = $this->exporter()->packageName($this->tenant, $this->now);
        $lines = preg_split('/\r\n/', trim($files[$root . '/reports/parameters.csv']));

        self::assertSame('name,value', $lines[0]);
        self::assertSame('entityID,rs:' . self::LEI . '.IND', $lines[1]);
        self::assertSame('refPeriod,2025-12-31', $lines[2]);
        self::assertSame('decimalsMonetary,-3', $lines[5], 'a leading apostrophe would make the rounding a text');
        self::assertStringContainsString('2025-12-31', $root);
    }

    #[Test]
    public function everyFilingIndicatorIsTrueAlsoForEmptyTemplates(): void
    {
        $files = $this->unzip();
        $root = $this->exporter()->packageName($this->tenant, $this->now);
        $lines = preg_split('/\r\n/', trim($files[$root . '/reports/FilingIndicators.csv']));

        self::assertSame('templateID,reported', array_shift($lines));
        self::assertSame($this->lists->tables(), array_map(static fn (string $l): string => explode(',', $l)[0], $lines));
        foreach ($lines as $line) {
            self::assertStringEndsWith(',true', $line);
        }
    }

    #[Test]
    public function tableHeadersAreExactlyTheTaxonomyColumns(): void
    {
        $files = $this->unzip();
        $root = $this->exporter()->packageName($this->tenant, $this->now);

        foreach ($this->lists->tables() as $template) {
            $header = strtok($files[$root . '/reports/' . strtolower($template) . '.csv'], "\r\n");
            self::assertSame(implode(',', $this->lists->columnsOf($template)), $header, $template);
        }
    }

    #[Test]
    public function entityRowCarriesLeiCountryAndStand(): void
    {
        $files = $this->unzip();
        $root = $this->exporter()->packageName($this->tenant, $this->now);
        $rows = preg_split('/\r\n/', trim($files[$root . '/reports/b_01.01.csv']));

        self::assertSame(self::LEI . ',ACME Bank,eba_GA:DE,,,2025-12-31', $rows[1]);
    }

    #[Test]
    public function entityTypeAuthorityAndAssetsFillTheEntityTemplates(): void
    {
        $this->tenant->setDoraEntityType('eba_CT:x12');
        $this->tenant->setDoraTotalAssets('1250000000.00');
        $this->tenant->setSupervisoryAuthorities([
            'BSI' => ['name' => 'BSI', 'email' => 'a@b.c'],
            'BaFin' => ['name' => 'Bundesanstalt für Finanzdienstleistungsaufsicht', 'email' => 'a@b.c'],
        ]);

        $build = $this->exporter()->build($this->tenant);

        self::assertSame('eba_CT:x12', $build['tables']['B_01.01'][0]['c0040']);
        self::assertSame('Bundesanstalt für Finanzdienstleistungsaufsicht', $build['tables']['B_01.01'][0]['c0050']);
        self::assertSame('eba_RP:x21', $build['tables']['B_01.02'][0]['c0050']);
        self::assertSame(self::LEI, $build['tables']['B_01.02'][0]['c0060'], 'no direct parent: the entity repeats its own LEI');
        self::assertSame('9999-12-31', $build['tables']['B_01.02'][0]['c0090']);
        self::assertSame('1250000000', $build['tables']['B_01.02'][0]['c0110']);
        $reasons = array_column($build['gaps'], 'reason');
        self::assertNotContains('missing_entity_type', $reasons);
        self::assertNotContains('missing_competent_authority', $reasons);
        self::assertNotContains('missing_total_assets', $reasons);
    }

    #[Test]
    public function theEntityTypesOfTheTenantAreExactlyTheClosedListOfTheTaxonomy(): void
    {
        $list = array_keys($this->lists->allowedValues('B_01.01', 'c0040'));
        sort($list);
        $mine = Tenant::DORA_ENTITY_TYPES;
        sort($mine);

        self::assertSame($list, $mine);
        self::assertSame([], array_diff($list, array_keys($this->lists->allowedValues('B_01.02', 'c0040'))));
    }

    #[Test]
    public function providerWithLeiIsWrittenAndOneWithoutIsLeftOutAndNamed(): void
    {
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([
            $this->supplier('Cloud, Inc.', '5493001KJTIIGC8Y1R12'),
            $this->supplier('No Code Ltd', null),
        ]);

        $build = $this->exporter()->build($this->tenant);

        self::assertCount(1, $build['tables']['B_05.01']);
        self::assertSame('5493001KJTIIGC8Y1R12', $build['tables']['B_05.01'][0]['c0010']);
        self::assertSame('eba_GA:IE', $build['tables']['B_05.01'][0]['c0080']);
        $reasons = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['subject'], $build['gaps']);
        self::assertContains('missing_provider_lei:No Code Ltd', $reasons);
        $files = $this->unzip();
        $root = $this->exporter()->packageName($this->tenant, $this->now);
        self::assertStringContainsString('"Cloud, Inc."', $files[$root . '/reports/b_05.01.csv']);
        self::assertStringNotContainsString('No Code Ltd', $files[$root . '/reports/b_05.01.csv']);
    }

    #[Test]
    public function everyEnumeratedValueWrittenIsInTheClosedList(): void
    {
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$this->supplier('P', '5493001KJTIIGC8Y1R12', 'XX')]);
        $build = $this->exporter()->build($this->tenant);

        foreach ($build['tables'] as $template => $rows) {
            foreach ($rows as $row) {
                foreach ($row as $column => $value) {
                    if ($this->lists->allowedValues($template, $column) !== [] && $value !== '') {
                        self::assertTrue($this->lists->isAllowed($template, $column, $value), "$template $column $value");
                    }
                }
            }
        }
        // An unknown country is not invented: the cell stays empty and the gap is named.
        self::assertSame('', $build['tables']['B_05.01'][0]['c0080']);
    }

    #[Test]
    public function gapsNameWhatIsMissingInsteadOfPretendingTheRegisterIsComplete(): void
    {
        $reasons = array_column($this->exporter()->gaps($this->tenant), 'reason');

        self::assertContains('missing_entity_type', $reasons);
        self::assertContains('missing_competent_authority', $reasons);
        self::assertContains('template_not_filled', $reasons);
    }

    #[Test]
    public function payloadHashIsDeterministic(): void
    {
        self::assertSame(
            $this->exporter()->computePayloadHash($this->tenant),
            $this->exporter()->computePayloadHash($this->tenant),
        );
    }

    #[Test]
    public function functionComesFromTheProcessAndMissingAssessmentIsAGapNotAGuess(): void
    {
        $complete = (new BusinessProcess())->setName('Payments')->setRto(0)->setRpo(6)->setDoraFunction(true)
            ->setDoraLicensedActivity('eba_TA:qx277')->setDoraCriticalOrImportant(true)->setDoraCriticalityReasons('Settlement')
            ->setDoraLastAssessmentAt(new DateTimeImmutable('2026-02-01'))->setDoraDiscontinuationImpact('high');
        $open = (new BusinessProcess())->setName('Reporting')->setRto(4)->setRpo(4)->setDoraFunction(true);
        $this->processes = $this->createMock(BusinessProcessRepository::class);
        $this->processes->method('findDoraFunctions')->willReturn([$complete, $open]);

        $build = $this->exporter()->build($this->tenant);

        $row = $build['tables']['B_06.01'][0];
        self::assertSame('eba_TA:qx277', $row['c0020']);
        self::assertSame(self::LEI, $row['c0040']);
        self::assertSame('eba_BT:x28', $row['c0050']);
        self::assertSame('1', $row['c0080'], 'below one hour counts as 1');
        self::assertSame('6', $row['c0090']);
        self::assertSame('eba_ZZ:x793', $row['c0100']);
        $openRow = $build['tables']['B_06.01'][1];
        self::assertSame('', $openRow['c0050'], 'not assessed is not written as "No"');
        $reasons = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['subject'], $build['gaps']);
        foreach (['missing_function_activity', 'missing_function_assessment', 'missing_function_assessment_date', 'missing_function_impact'] as $reason) {
            self::assertContains($reason . ':Reporting', $reasons);
            self::assertNotContains($reason . ':Payments', $reasons);
        }
        self::assertNotContains('template_not_filled', array_column(array_filter($build['gaps'], static fn (array $g): bool => $g['template'] === 'B_06.01'), 'reason'));
    }

    #[Test]
    public function contractRowsComeFromTheSupplierAndGapsNameWhatIsMissing(): void
    {
        $function = (new BusinessProcess())->setName('Payments')->setRto(4)->setRpo(4)->setDoraFunction(true)->setDoraCriticalOrImportant(true);
        $full = $this->supplier('Cloud Inc', '5493001KJTIIGC8Y1R12');
        $contract = (new SupplierDoraContract())
            ->setReference('C-1')->setArrangementType('eba_CO:x1')->setAnnualCost('12000.40')
            ->setServiceType('eba_TA:S19')->setStartDate(new DateTimeImmutable('2024-01-01'))
            ->setNoticeDaysEntity(90)->setNoticeDaysProvider(180)->setGoverningLawCountry('DE')
            ->setServiceCountry('IE')->setDataStored(true)->setDataStorageCountry('IE')
            ->setDataManagementCountry('IE')->setDataSensitivity('high')->setReliance('material')
            ->addSupportedFunction($function);
        $full->addDoraContract($contract);
        $bare = $this->supplier('Bare Ltd', '529900T8BM49AURSDO66');
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$full, $bare]);

        $build = $this->exporter()->build($this->tenant);

        self::assertSame('eba_CO:x1', $build['tables']['B_02.01'][0]['c0020']);
        self::assertSame('12000', $build['tables']['B_02.01'][0]['c0050']);
        $row = $build['tables']['B_02.02'][0];
        self::assertSame('C-1', $row['c0010']);
        self::assertSame('9999-12-31', $row['c0080'], 'unlimited contract');
        self::assertSame('eba_BT:x28', $row['c0140']);
        self::assertSame('eba_ZZ:x793', $row['c0170']);
        self::assertSame('eba_ZZ:x796', $row['c0180']);
        self::assertSame('eba_GA:IE', $row['c0130']);
        self::assertSame('eba_ZZ:x839', $build['tables']['B_04.01'][0]['c0030']);
        self::assertSame('true', $build['tables']['B_03.01'][0]['c0030'], 'the Link column gives a key-only row its fact');
        self::assertSame('Not Applicable', $build['tables']['B_04.01'][0]['c0040'], 'the branch code is a key: typed Not Applicable');
        self::assertSame('Not applicable', $build['tables']['B_02.01'][0]['c0030'], 'standalone arrangement: typed Not applicable');
        self::assertCount(1, $build['tables']['B_03.02']);
        $reasons = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['subject'], $build['gaps']);
        self::assertContains('missing_contract:Bare Ltd', $reasons);
        self::assertNotContains('missing_critical_contract_field:Cloud Inc', $reasons);
        self::assertNotContains('missing_supported_function:Cloud Inc', $reasons);

        $contract->setReliance(null)->setDataSensitivity(null);
        $reasons = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['subject'], $this->exporter()->build($this->tenant)['gaps']);
        self::assertContains('missing_critical_contract_field:Cloud Inc', $reasons, 'critical function demands the reliance level');
    }

    #[Test]
    public function aProviderWithSeveralContractsGetsOneRowSetPerContract(): void
    {
        $function = (new BusinessProcess())->setName('Payments')->setRto(4)->setRpo(4)->setDoraFunction(true)->setDoraCriticalOrImportant(true);
        $supplier = $this->supplier('Cloud Inc', '5493001KJTIIGC8Y1R12');
        $supplier->addDoraContract((new SupplierDoraContract())->setReference('C-1')->setServiceType('eba_TA:S19')->addSupportedFunction($function));
        $supplier->addDoraContract((new SupplierDoraContract())->setReference('C-2')->setServiceType('eba_TA:S01'));
        // Ended before the stand 2025-12-31: not part of the register (EBA Q&A no. 52).
        $supplier->addDoraContract((new SupplierDoraContract())->setReference('C-OLD')->setServiceType('eba_TA:S01')->setEndDate(new DateTimeImmutable('2025-06-01'))->addSupportedFunction($function));
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$supplier]);

        $build = $this->exporter()->build($this->tenant);

        self::assertSame(['C-1', 'C-2'], array_column($build['tables']['B_02.01'], 'c0010'), 'the ended contract is left out');
        self::assertSame(['C-1', 'C-2'], array_column($build['tables']['B_03.02'], 'c0010'));
        self::assertSame(['C-1'], array_column($build['tables']['B_02.02'], 'c0010'), 'only a contract with a supported function has service rows');
        $subjects = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['subject'], $build['gaps']);
        self::assertContains('missing_supported_function:Cloud Inc – C-2', $subjects, 'the gap names the contract');
        self::assertNotContains('duplicate_contract_reference', array_column($build['gaps'], 'reason'));
    }

    #[Test]
    public function aCompletePackageHasFilledUniqueAndReferencedKeys(): void
    {
        $this->tenant->setDoraEntityType('eba_CT:x12');
        $this->tenant->setDoraTotalAssets('1250000000.00');
        $this->tenant->setSupervisoryAuthorities(['BaFin' => ['name' => 'Bundesanstalt für Finanzdienstleistungsaufsicht', 'email' => 'a@b.c']]);
        $pay = (new BusinessProcess())->setName('Payments')->setRto(4)->setRpo(1)->setDoraFunction(true)->setDoraLicensedActivity('eba_TA:qx277')
            ->setDoraCriticalOrImportant(true)->setDoraCriticalityReasons('Payments')->setDoraLastAssessmentAt(new DateTimeImmutable('2026-02-01'))->setDoraDiscontinuationImpact('high');
        $plain = (new BusinessProcess())->setName('Reporting')->setRto(24)->setRpo(24)->setDoraFunction(true)->setDoraLicensedActivity('eba_TA:qx277')
            ->setDoraCriticalOrImportant(false)->setDoraLastAssessmentAt(new DateTimeImmutable('2026-02-01'))->setDoraDiscontinuationImpact('low');
        $id = new \ReflectionProperty(BusinessProcess::class, 'id');
        $id->setValue($pay, 1);
        $id->setValue($plain, 2);
        $cloud = $this->supplier('Cloud Inc', '5493001KJTIIGC8Y1R12')->setSubstitutability('medium')->setLastDoraAuditDate(new DateTimeImmutable('2026-01-15'));
        $cloud->addDoraContract((new SupplierDoraContract())->setReference('K-1')->setArrangementType('eba_CO:x1')->setAnnualCost('120000')->setServiceType('eba_TA:S19')
            ->setStartDate(new DateTimeImmutable('2023-01-01'))->setNoticeDaysEntity(90)->setNoticeDaysProvider(180)->setGoverningLawCountry('DE')->setServiceCountry('IE')
            ->setDataStored(true)->setDataStorageCountry('IE')->setDataManagementCountry('IE')->setDataSensitivity('high')->setReliance('material')
            ->setSubstitutability('eba_ZZ:x961')->setReintegration('eba_ZZ:x966')->setAlternativesIdentified(false)->addSupportedFunction($pay)->addSupportedFunction($plain));
        $cloud->addDoraContract((new SupplierDoraContract())->setReference('K-2')->setArrangementType('eba_CO:x1')->setAnnualCost('8000')->setServiceType('eba_TA:S01')
            ->setStartDate(new DateTimeImmutable('2024-06-01'))->setEndDate(new DateTimeImmutable('2026-06-01'))->addSupportedFunction($plain));
        $first = (new DoraSubcontractor())->setName('Datacentre GmbH')->setLeiCode('529900T8BM49AURSDO55')->setTier(2)->setCountry('DE');
        $first->setParentSupplier($cloud);
        $second = (new DoraSubcontractor())->setName('Power AG')->setLeiCode('5493001KJTIIGC8Y1R12')->setTier(3)->setCountry('DE');
        $second->setParentSupplier($cloud)->setParentSubcontractor($first);
        $cloud->getSubcontractors()->add($first);
        $cloud->getSubcontractors()->add($second);
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$cloud]);
        $this->processes = $this->createMock(BusinessProcessRepository::class);
        $this->processes->method('findDoraFunctions')->willReturn([$pay, $plain]);

        $build = $this->exporter()->build($this->tenant);

        self::assertSame([], $build['gaps'], 'the data is complete');
        $keyOf = static fn (array $row, array $columns): array => array_map(static fn (string $c): string => $row[$c] ?? '', $columns);
        foreach ($build['tables'] as $template => $rows) {
            $keys = $this->lists->keys($template);
            $seen = [];
            foreach ($rows as $row) {
                $key = $keyOf($row, $keys['primary']);
                self::assertNotContains('', $key, $template . ': a key cell is empty (the authority rejects the file)');
                self::assertArrayNotHasKey(implode("\x1f", $key), $seen, $template . ': duplicate key ' . implode(' / ', $key));
                $seen[implode("\x1f", $key)] = true;
            }
        }
        foreach ($build['tables'] as $template => $rows) {
            foreach ($this->lists->keys($template)['references'] as $reference) {
                $targetColumns = $this->lists->keys($reference['target'])['primary'];
                $targetKeys = array_map(static fn (array $r): string => implode("\x1f", $keyOf($r, $targetColumns)), $build['tables'][$reference['target']]);
                foreach ($rows as $row) {
                    $value = $keyOf($row, $reference['columns']);
                    if ($value === array_fill(0, count($value), '') || $value === ['Not applicable']) {
                        continue; // not given, or "Not applicable" as the EBA Q&A of 28.03.2025 prescribes for B_02.01.0030
                    }
                    self::assertContains(implode("\x1f", $value), $targetKeys, sprintf('%s %s points to no row of %s', $template, implode('+', $reference['columns']), $reference['target']));
                }
            }
        }
    }

    #[Test]
    public function aLeiWithAWrongCheckDigitIsNamedAsGap(): void
    {
        $this->tenant->setLeiCode('529900T8BM49AURSDO56');
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$this->supplier('Cloud Inc', '5493001KJTIIGC8Y1R13')]);

        $reasons = array_map(static fn (array $g): string => $g['reason'] . ':' . $g['template'], $this->exporter()->build($this->tenant)['gaps']);

        self::assertContains('invalid_lei:B_01.01', $reasons);
        self::assertContains('invalid_lei:B_05.01', $reasons);
    }

    #[Test]
    public function supplierContractConstantsEqualTheTaxonomyLists(): void
    {
        self::assertEqualsCanonicalizing(array_keys($this->lists->allowedValues('B_02.01', 'c0020')), SupplierDoraContract::ARRANGEMENT_TYPES);
        self::assertEqualsCanonicalizing(array_keys($this->lists->allowedValues('B_02.02', 'c0060')), SupplierDoraContract::SERVICE_TYPES);
    }

    #[Test]
    public function chainAndAssessmentComeFromTheSupplierAndOnlyForCriticalFunctions(): void
    {
        $critical = (new BusinessProcess())->setName('Payments')->setRto(4)->setRpo(4)->setDoraFunction(true)
            ->setDoraCriticalOrImportant(true)->setDoraDiscontinuationImpact('medium');
        $plain = (new BusinessProcess())->setName('Canteen')->setRto(4)->setRpo(4)->setDoraFunction(true)->setDoraCriticalOrImportant(false);
        $direct = $this->supplier('Cloud Inc', '5493001KJTIIGC8Y1R12')
            ->setSubstitutability('hard')->setLastDoraAuditDate(new DateTimeImmutable('2025-06-01'));
        $direct->addDoraContract((new SupplierDoraContract())->setReference('C-1')->setServiceType('eba_TA:S19')
            ->setReintegration('eba_ZZ:x966')->setAlternativesIdentified(false)->addSupportedFunction($critical));
        $sub = (new DoraSubcontractor())->setName('Sub Co')->setLeiCode('529900T8BM49AURSDO77')->setTier(2);
        $sub->setParentSupplier($direct);
        $direct->getSubcontractors()->add($sub);
        $other = $this->supplier('Other Ltd', '529900T8BM49AURSDO88');
        $other->addDoraContract((new SupplierDoraContract())->setReference('C-2')->setServiceType('eba_TA:S01')->addSupportedFunction($plain));
        $this->supplierRepo = $this->createMock(SupplierRepository::class);
        $this->supplierRepo->method('findByTenantAndDoraRelevant')->willReturn([$direct, $other]);

        $build = $this->exporter()->build($this->tenant);

        $chain = array_values(array_filter($build['tables']['B_05.02'], static fn (array $r): bool => $r['c0010'] === 'C-1'));
        self::assertSame(['1', '2'], array_column($chain, 'c0050'));
        self::assertSame('5493001KJTIIGC8Y1R12', $chain[0]['c0060'], 'the direct provider is its own recipient, the column is a key and cannot be empty');
        self::assertSame('eba_qCO:qx2000', $chain[0]['c0070']);
        $providers = array_column($build['tables']['B_05.01'], 'c0010');
        self::assertContains('529900T8BM49AURSDO77', $providers, 'a subcontractor of a chain is a provider of its own in B_05.01');
        self::assertSame($providers, array_values(array_unique($providers)));
        self::assertSame('5493001KJTIIGC8Y1R12', $chain[1]['c0060'], 'the subcontractor serves the direct provider');
        self::assertCount(1, $build['tables']['B_07.01'], 'only the service for a critical function is assessed');
        $row = $build['tables']['B_07.01'][0];
        self::assertSame('C-1', $row['c0010']);
        self::assertSame('', $row['c0050'], 'hard does not map to one list entry and is not guessed');
        self::assertSame('eba_ZZ:x792', $row['c0100'], 'impact is the one assessed on the function');
        self::assertSame('eba_BT:x29', $row['c0110']);
        self::assertSame('eba_BT:x29', $row['c0080'], 'no exit plan');
        $reasons = array_column($build['gaps'], 'reason');
        self::assertContains('missing_substitutability', $reasons);
        self::assertNotContains('missing_last_audit', $reasons);
    }

    #[Test]
    public function assessmentConstantsEqualTheTaxonomyLists(): void
    {
        self::assertEqualsCanonicalizing(array_keys($this->lists->allowedValues('B_07.01', 'c0050')), SupplierDoraContract::SUBSTITUTABILITIES);
        self::assertEqualsCanonicalizing(array_keys($this->lists->allowedValues('B_07.01', 'c0060')), SupplierDoraContract::SUBSTITUTABILITY_REASONS);
        self::assertEqualsCanonicalizing(array_keys($this->lists->allowedValues('B_07.01', 'c0090')), SupplierDoraContract::REINTEGRATIONS);
    }
}
