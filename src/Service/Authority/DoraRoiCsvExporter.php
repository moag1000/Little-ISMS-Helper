<?php

declare(strict_types=1);

namespace App\Service\Authority;

use App\Entity\BusinessProcess;
use App\Entity\Tenant;
use App\Repository\Authority\DoraRegisterOfInformationRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\SupplierRepository;
use App\Util\CsvSanitizer;
use DateTimeImmutable;
use ZipArchive;

/**
 * DORA register of information as xBRL-CSV report package for the ESA reporting portal.
 *
 * Structure and rules: Commission Implementing Regulation (EU) 2024/2956 (templates B_01.01 … B_99.01),
 * the EBA guidance "Preparing .csv and .zip files for reporting (DORA module in release 4.0)" and the
 * error classes the ESAs reject on (CSSF guidance on ESA error messages). Columns and closed lists
 * come from {@see DoraRoiCodeLists}; the stand is {@see DoraRoiReferenceDate}.
 *
 * This is the only register export. It fills what the data holds and reports every gap in
 * {@see self::gaps()}; a package with gaps is a draft, not a submission.
 */
final class DoraRoiCsvExporter
{
    private const string TAXONOMY_ENTRY_POINT = 'http://www.eba.europa.eu/eu/fr/xbrl/crr/fws/dora/4.0/mod/dora.json';

    /** Templates the contract data of the suppliers fills; empty means no contract is recorded at all. */
    private const array CONTRACT_TEMPLATES = ['B_02.01', 'B_02.02', 'B_03.01', 'B_03.02', 'B_04.01', 'B_05.02'];

    public function __construct(
        private readonly SupplierRepository $supplierRepository,
        private readonly DoraRoiCodeLists $codeLists,
        private readonly DoraRegisterOfInformationRepository $registerRepository,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly DoraRoiContractTables $contractTables,
    ) {
    }

    /**
     * @return array{tables: array<string, list<array<string, string>>>, gaps: list<array{template: string, column: string, reason: string, subject: string, ref: string}>}
     */
    public function build(Tenant $tenant, ?DateTimeImmutable $now = null): array
    {
        $gaps = [];
        $lei = (string) $tenant->getLeiCode();
        if ($lei === '') {
            $gaps[] = $this->gap('B_01.01', 'c0010', 'missing_lei', (string) $tenant->getName());
        } elseif (!Iso17442::isValid(strtoupper($lei))) {
            $gaps[] = $this->gap('B_01.01', 'c0010', 'invalid_lei', (string) $tenant->getName());
        }
        $country = $this->country($tenant->getAddressCountry());
        if ($country === '') {
            $gaps[] = $this->gap('B_01.01', 'c0030', 'missing_country', (string) $tenant->getName());
        }
        $type = (string) $tenant->getDoraEntityType();
        if ($type === '') {
            $gaps[] = $this->gap('B_01.01', 'c0040', 'missing_entity_type', (string) $tenant->getName());
        }
        $authority = $this->competentAuthority($tenant);
        if ($authority === '') {
            $gaps[] = $this->gap('B_01.01', 'c0050', 'missing_competent_authority', (string) $tenant->getName());
        }
        $assets = (string) $tenant->getDoraTotalAssets();
        if ($assets === '') {
            $gaps[] = $this->gap('B_01.02', 'c0110', 'missing_total_assets', (string) $tenant->getName());
        }

        $name = (string) ($tenant->getLegalName() ?? $tenant->getName());
        $standDay = DoraRoiReferenceDate::forExportDay($now ?? new DateTimeImmutable());
        $stand = $standDay->format('Y-m-d');

        $tables = array_fill_keys($this->codeLists->tables(), []);
        $tables['B_01.01'][] = [
            'c0010' => $lei, 'c0020' => $name, 'c0030' => $country, 'c0040' => $type, 'c0050' => $authority, 'c0060' => $stand,
        ];
        $tables['B_01.02'][] = [
            'c0010' => $lei, 'c0020' => $name, 'c0030' => $country, 'c0040' => $type,
            // Instructions option 4 (no group) ↔ list label "Entities other than entities of the group". Matched by label,
            // not by position; the DPM glossary 2.4.0 lists x21 with exactly this label in the hierarchy list.
            // c0060 (direct parent) is mandatory: an entity without a direct parent repeats its own LEI (EBA Q&A of 28.03.2025).
            'c0050' => 'eba_RP:x21', 'c0060' => $lei,
            'c0070' => $stand, 'c0080' => $this->integrationDate($tenant, $standDay),
            'c0090' => '9999-12-31', // the instructions prescribe this value for an entity not deleted
            'c0100' => $this->currency($tenant), 'c0110' => $assets === '' ? '' : (string) (int) round((float) $assets),
        ];

        foreach ($this->supplierRepository->findByTenantAndDoraRelevant($tenant) as $supplier) {
            $code = strtoupper(trim((string) $supplier->getLeiCode()));
            if ($code === '') {
                // A provider without an identifier would be an empty key: the ESAs reject that, so it stays out and is named.
                $gaps[] = $this->gap('B_05.01', 'c0010', 'missing_provider_lei', (string) $supplier->getName(), 'supplier:' . $supplier->getId());
                continue;
            }
            if (!Iso17442::isValid($code)) {
                $gaps[] = $this->gap('B_05.01', 'c0010', 'invalid_lei', (string) $supplier->getName(), 'supplier:' . $supplier->getId());
            }
            $headCountry = $this->country($supplier->getCountryOfHeadOffice());
            if ($headCountry === '') {
                $gaps[] = $this->gap('B_05.01', 'c0080', 'missing_provider_country', (string) $supplier->getName(), 'supplier:' . $supplier->getId());
            }
            $name = (string) $supplier->getName();
            $tables['B_05.01'][] = $this->contractTables->providerRow($code, $name, $headCountry);

            $contract = $this->contractTables->forSupplier($supplier, $code, $lei, $this->currency($tenant), $standDay);
            foreach ($contract['tables'] as $template => $rows) {
                array_push($tables[$template], ...$rows);
            }
            array_push($gaps, ...$contract['gaps']);
        }

        // A provider that is also a subcontractor (or a subcontractor in several chains) is one row: the identification code is the key.
        $seen = [];
        $tables['B_05.01'] = array_values(array_filter($tables['B_05.01'], static function (array $row) use (&$seen): bool {
            if (isset($seen[$row['c0010']])) {
                return false;
            }
            $seen[$row['c0010']] = true;

            return true;
        }));

        $references = array_count_values(array_column($tables['B_02.01'], 'c0010'));
        foreach ($references as $reference => $count) {
            if ($count > 1) {
                // The reference is the key of the contract templates: a duplicate is rejected.
                $gaps[] = $this->gap('B_02.01', 'c0010', 'duplicate_contract_reference', (string) $reference);
            }
        }
        foreach (self::CONTRACT_TEMPLATES as $template) {
            if ($tables[$template] === []) {
                $gaps[] = $this->gap($template, '', 'template_not_filled', '');
            }
        }

        foreach ($this->businessProcessRepository->findDoraFunctions($tenant) as $process) {
            $row = $this->functionRow($process, $lei, $gaps);
            $tables['B_06.01'][] = $row;
        }
        if ($tables['B_06.01'] === []) {
            $gaps[] = $this->gap('B_06.01', '', 'template_not_filled', '');
        }

        return ['tables' => $tables, 'gaps' => $gaps];
    }

    /** @return list<array{template: string, column: string, reason: string, subject: string, ref: string}> */
    public function gaps(Tenant $tenant): array
    {
        return $this->build($tenant)['gaps'];
    }

    /** Packages the register as ZIP (raw bytes) named after the ESA scheme. */
    public function generateZip(Tenant $tenant, ?DateTimeImmutable $now = null): string
    {
        $now ??= new DateTimeImmutable();
        $package = $this->build($tenant, $now);
        $root = $this->packageName($tenant, $now);

        $zip = new ZipArchive();
        $tmp = tempnam(sys_get_temp_dir(), 'dora-roi-');
        if ($tmp === false || $zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new \App\Exception\Io\IoException('Failed to open the RoI package for writing.');
        }
        $zip->addEmptyDir($root);
        $zip->addEmptyDir($root . '/META-INF');
        $zip->addEmptyDir($root . '/reports');
        foreach ($this->files($tenant, $package['tables'], $now) as $path => $content) {
            $zip->addFromString($root . '/' . $path, $content);
        }
        $zip->close();
        $bytes = file_get_contents($tmp);
        @unlink($tmp);
        if ($bytes === false) {
            throw new \App\Exception\Io\IoException('Failed to read back the RoI package.');
        }

        return $bytes;
    }

    /** SHA-256 over the table payloads (the ZIP itself carries timestamps and is not reproducible). */
    public function computePayloadHash(Tenant $tenant): string
    {
        $tables = $this->build($tenant)['tables'];
        ksort($tables);
        $payload = '';
        foreach ($tables as $template => $rows) {
            $payload .= $template . "\n" . $this->tableCsv($template, $rows) . "\n--\n";
        }

        return hash('sha256', $payload);
    }

    /** `<LEI>.<IND|CON>_<country>_<module>_DORA_<stand>_<yyyymmddHHMMSSmmm>`, without `.zip`. */
    public function packageName(Tenant $tenant, DateTimeImmutable $now): string
    {
        $country = $this->country($tenant->getAddressCountry()) ?: 'XX';

        return sprintf(
            '%s.IND_%s_%s_DORA_%s_%s',
            strtoupper((string) $tenant->getLeiCode()),
            substr($country, -2),
            DoraRoiCodeLists::PACKAGE_MODULE_CODE,
            DoraRoiReferenceDate::forExportDay($now)->format('Y-m-d'),
            $now->format('YmdHis') . substr($now->format('u'), 0, 3),
        );
    }

    /**
     * @param array<string, list<array<string, string>>> $tables
     * @return array<string, string> path inside the package root => content
     */
    private function files(Tenant $tenant, array $tables, DateTimeImmutable $now): array
    {
        $files = [
            'META-INF/reportPackage.json' => $this->json(['documentInfo' => ['documentType' => 'https://xbrl.org/report-package/2023']]),
            'reports/report.json' => $this->json(['documentInfo' => [
                'documentType' => 'https://xbrl.org/2021/xbrl-csv',
                'extends' => [self::TAXONOMY_ENTRY_POINT],
            ]]),
            'reports/parameters.csv' => $this->csv(['name', 'value'], [
                ['entityID', 'rs:' . strtoupper((string) $tenant->getLeiCode()) . '.IND'],
                ['refPeriod', DoraRoiReferenceDate::forExportDay($now)->format('Y-m-d')],
                ['baseCurrency', 'iso4217:' . $this->currency($tenant, false)],
                ['decimalsInteger', '0'],
                ['decimalsMonetary', '-3'],
            ], false),
        ];
        $indicators = [];
        foreach ($tables as $template => $rows) {
            $indicators[] = [$template, 'true']; // the ESAs reject any other value, also for templates without rows
            $files['reports/' . strtolower($template) . '.csv'] = $this->tableCsv($template, $rows);
        }
        $files['reports/FilingIndicators.csv'] = $this->csv(['templateID', 'reported'], $indicators);

        return $files;
    }

    /** @param list<array<string, string>> $rows */
    private function tableCsv(string $template, array $rows): string
    {
        $columns = $this->codeLists->columnsOf($template);

        return $this->csv($columns, array_map(
            static fn (array $row): array => array_map(static fn (string $c): string => $row[$c] ?? '', $columns),
            $rows,
        ));
    }

    /**
     * @param list<string> $header
     * @param list<list<string>> $rows
     * @param bool $sanitize prefix cells that a spreadsheet would read as a formula; off for the fixed parameters, whose
     *                       "-3" the authority reads as a number
     */
    private function csv(array $header, array $rows, bool $sanitize = true): string
    {
        $lines = [];
        foreach ([$header, ...$rows] as $cells) {
            $lines[] = implode(',', array_map(static function (string $cell) use ($sanitize): string {
                $cell = $sanitize ? (string) CsvSanitizer::sanitize($cell) : $cell;

                return preg_match('/[",\r\n]/', $cell) === 1 ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
            }, $cells));
        }

        return implode("\r\n", $lines) . "\r\n";
    }

    /** @param array<string, mixed> $data */
    private function json(array $data): string
    {
        return (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * The competent authority of Art. 46 DORA, from the organisation's supervisory authorities: the first
     * entry that is not one of the security or data protection contacts kept in the same list.
     */
    private function competentAuthority(Tenant $tenant): string
    {
        foreach ($tenant->getSupervisoryAuthorities() ?? [] as $key => $authority) {
            if (in_array(strtoupper((string) $key), ['BSI', 'CSIRT-BUND', 'ENISA', 'LDA'], true)) {
                continue;
            }
            $name = trim($authority['name']);

            return $name !== '' ? $name : (string) $key;
        }

        return '';
    }

    /** Day the entity first appeared in a register: the oldest stand filed so far, else the current stand. */
    private function integrationDate(Tenant $tenant, DateTimeImmutable $stand): string
    {
        $first = $stand;
        foreach ($this->registerRepository->findAllForTenant($tenant) as $record) {
            $day = $record->getReportingDate();
            if ($day !== null && $day < $first) {
                $first = $day;
            }
        }

        return $first->format('Y-m-d');
    }

    /** ISO 3166 alpha-2 as `eba_GA:XX`, empty when unknown or not in the closed list. */
    private function country(?string $iso): string
    {
        $code = 'eba_GA:' . strtoupper(trim((string) $iso));

        return $this->codeLists->isAllowed('B_01.01', 'c0030', $code) ? $code : '';
    }

    private function currency(Tenant $tenant, bool $asCode = true): string
    {
        $iso = strtoupper((string) ($tenant->getReportingCurrency() ?? 'EUR'));
        if (preg_match('/^[A-Z]{3}$/', $iso) !== 1) {
            $iso = 'EUR';
        }

        return $asCode ? 'eba_CU:' . $iso : $iso;
    }

    /**
     * One function of B_06.01 from a business process. Recovery times are the process's own (hours; below one hour
     * counts as 1, as the instructions prescribe); the assessment fields are the ones the process carries for DORA.
     *
     * @param list<array{template: string, column: string, reason: string, subject: string, ref: string}> $gaps
     * @return array<string, string>
     */
    private function functionRow(BusinessProcess $process, string $lei, array &$gaps): array
    {
        $subject = (string) $process->getName();
        $ref = 'business_process:' . $process->getId();
        $activity = (string) $process->getDoraLicensedActivity();
        if ($activity === '' || !$this->codeLists->isAllowed('B_06.01', 'c0020', $activity)) {
            $gaps[] = $this->gap('B_06.01', 'c0020', 'missing_function_activity', $subject, $ref);
            $activity = '';
        }
        $critical = $process->getDoraCriticalOrImportant();
        $criticalCode = '';
        if ($critical === null) {
            $gaps[] = $this->gap('B_06.01', 'c0050', 'missing_function_assessment', $subject, $ref);
        } else {
            $criticalCode = $this->codeByLabel('B_06.01', 'c0050', $critical ? 'Yes' : 'No');
            if ($criticalCode === '') {
                $gaps[] = $this->gap('B_06.01', 'c0050', 'unconfirmed_code', $subject, $ref);
            }
        }
        $assessedAt = $process->getDoraLastAssessmentAt();
        if ($assessedAt === null) {
            $gaps[] = $this->gap('B_06.01', 'c0070', 'missing_function_assessment_date', $subject, $ref);
        }
        $impact = (string) $process->getDoraDiscontinuationImpact();
        $impactCode = '';
        if ($impact === '') {
            $gaps[] = $this->gap('B_06.01', 'c0100', 'missing_function_impact', $subject, $ref);
        } else {
            $impactCode = $this->codeByLabel('B_06.01', 'c0100', ucfirst($impact));
            if ($impactCode === '') {
                $gaps[] = $this->gap('B_06.01', 'c0100', 'unconfirmed_code', $subject, $ref);
            }
        }

        return [
            'c0010' => 'F' . $process->getId(), 'c0020' => $activity, 'c0030' => $subject, 'c0040' => $lei,
            'c0050' => $criticalCode, 'c0060' => (string) $process->getDoraCriticalityReasons(),
            'c0070' => $assessedAt?->format('Y-m-d') ?? '',
            'c0080' => (string) max(1, (int) $process->getRto()), 'c0090' => (string) max(1, (int) $process->getRpo()),
            'c0100' => $impactCode,
        ];
    }

    /** The code whose list label is exactly $label; '' when the list has no such label (never a guess by position). */
    private function codeByLabel(string $table, string $column, string $label): string
    {
        $code = array_search($label, $this->codeLists->allowedValues($table, $column), true);

        return $code === false ? '' : (string) $code;
    }

    /** @return array{template: string, column: string, reason: string, subject: string, ref: string} */
    private function gap(string $template, string $column, string $reason, string $subject, string $ref = ''): array
    {
        return ['template' => $template, 'column' => $column, 'reason' => $reason, 'subject' => $subject, 'ref' => $ref];
    }
}
