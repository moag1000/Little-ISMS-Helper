<?php

declare(strict_types=1);

namespace App\Service\Authority;

use App\Entity\Supplier;
use App\Entity\SupplierDoraContract;
use DateTimeImmutable;

/**
 * The contract rows of the register of information (B_02.01, B_02.02, B_03.01, B_03.02, B_04.01), the service chain (B_05.02) and the assessment (B_07.01) for one provider,
 * from the contract data on the supplier. The entity signing the contract and the entity using the service are the
 * organisation itself, so those templates need no input of their own. Codes of closed lists come from
 * {@see DoraRoiCodeLists}; where the data does not say, the cell stays empty and a gap names it.
 */
final class DoraRoiContractTables
{
    private const array RELIANCE_LABELS = [
        'not_significant' => 'Not significant',
        'low' => 'Low reliance',
        'material' => 'Material reliance',
        'full' => 'Full reliance',
    ];

    public function __construct(private readonly DoraRoiCodeLists $codeLists)
    {
    }

    /**
     * @return array{tables: array<string, list<array<string, string>>>, gaps: list<array{template: string, column: string, reason: string, subject: string, ref: string}>}
     */
    public function forSupplier(Supplier $supplier, string $providerCode, string $entityLei, string $currencyCode, DateTimeImmutable $stand): array
    {
        $tables = ['B_02.01' => [], 'B_02.02' => [], 'B_03.01' => [], 'B_03.02' => [], 'B_04.01' => [], 'B_05.01' => [], 'B_05.02' => [], 'B_07.01' => []];
        $gaps = [];
        $contracts = $supplier->getDoraContracts();
        if ($contracts->isEmpty()) {
            $gaps[] = ['template' => 'B_02.01', 'column' => 'c0010', 'reason' => 'missing_contract', 'subject' => (string) $supplier->getName(), 'ref' => 'supplier:' . $supplier->getId()];
        }
        foreach ($contracts as $contract) {
            $one = $this->forContract($supplier, $contract, $contracts->count() > 1, $providerCode, $entityLei, $currencyCode, $stand);
            foreach ($one['tables'] as $template => $rows) {
                array_push($tables[$template], ...$rows);
            }
            array_push($gaps, ...$one['gaps']);
        }

        // The chain is the provider's, so its gaps repeat for every contract: name each once.
        return ['tables' => $tables, 'gaps' => array_values(array_unique($gaps, SORT_REGULAR))];
    }

    /**
     * @return array{tables: array<string, list<array<string, string>>>, gaps: list<array{template: string, column: string, reason: string, subject: string, ref: string}>}
     */
    private function forContract(Supplier $supplier, SupplierDoraContract $contract, bool $several, string $providerCode, string $entityLei, string $currencyCode, DateTimeImmutable $stand): array
    {
        $tables = ['B_02.01' => [], 'B_02.02' => [], 'B_03.01' => [], 'B_03.02' => [], 'B_04.01' => [], 'B_05.01' => [], 'B_05.02' => [], 'B_07.01' => []];
        $gaps = [];
        // With several contracts the gap names the contract, so the person knows which row of the list to open.
        $subject = (string) $supplier->getName() . ($several ? ' – ' . (trim((string) $contract->getReference()) ?: '?') : '');
        $ref = 'supplier:' . $supplier->getId();
        $gap = static function (string $template, string $column, string $reason) use (&$gaps, $subject, $ref): void {
            $gaps[] = ['template' => $template, 'column' => $column, 'reason' => $reason, 'subject' => $subject, 'ref' => $ref];
        };

        // A contract that ended before the stand is not part of the register (EBA Q&A of 28.03.2025, no. 52); the end date of
        // the others is the one in the contract, and the reason for a termination stays empty.
        $end = $contract->getEndDate();
        if ($end !== null && $end < $stand) {
            return ['tables' => $tables, 'gaps' => []];
        }

        $reference = trim((string) $contract->getReference());
        if ($reference === '') {
            // The reference is the key of every contract template: without it no row can be written.
            $gap('B_02.01', 'c0010', 'missing_contract_reference');

            return ['tables' => $tables, 'gaps' => $gaps];
        }

        $type = $this->allowed('B_02.01', 'c0020', (string) $contract->getArrangementType());
        if ($type === '') {
            $gap('B_02.01', 'c0020', 'missing_arrangement_type');
        } elseif ($type === 'eba_CO:x3') {
            $gap('B_02.01', 'c0030', 'overarching_reference_not_captured');
        }
        $cost = (string) $contract->getAnnualCost();
        if ($cost === '') {
            $gap('B_02.01', 'c0050', 'missing_annual_cost');
        }
        $tables['B_02.01'][] = [
            // The column is a foreign key and cannot stay empty: a standalone or overarching arrangement reports "Not applicable"
            // (typed, there is no list entry; EBA Q&A of 28.03.2025 on B_02.01.0030). Subsequent or associated ones need the
            // overarching reference, which is not captured (gap above).
            'c0010' => $reference, 'c0020' => $type, 'c0030' => $type === 'eba_CO:x3' ? '' : 'Not applicable', 'c0040' => $currencyCode,
            'c0050' => $cost === '' ? '' : (string) (int) round((float) $cost),
        ];
        // A table of keys only has no fact in the file: the taxonomy adds the "Link" column for that, which carries true (as in the
        // EBA sample package); without it the row would not be integrated.
        $tables['B_03.01'][] = ['c0010' => $reference, 'c0020' => $entityLei, 'c0030' => 'true'];
        $tables['B_03.02'][] = ['c0010' => $reference, 'c0020' => $providerCode, 'c0030' => 'eba_qCO:qx2000'];
        // B_04.01.0040 is a key: "Not Applicable" is typed in when the entity is not a branch (EBA Q&A of 28.03.2025).
        $tables['B_04.01'][] = ['c0010' => $reference, 'c0020' => $entityLei, 'c0030' => $this->label('B_04.01', 'c0030', 'not a branch'), 'c0040' => 'Not Applicable'];

        $service = $this->allowed('B_02.02', 'c0060', (string) $contract->getServiceType());
        if ($service === '') {
            $gap('B_02.02', 'c0060', 'missing_service_type');
        }

        $functions = $contract->getSupportedFunctions();
        if ($functions->isEmpty()) {
            $gap('B_02.02', 'c0050', 'missing_supported_function');
        }
        $critical = false;
        foreach ($functions as $function) {
            $critical = $critical || $function->getDoraCriticalOrImportant() === true;
        }

        $tables['B_05.02'][] = ['c0010' => $reference, 'c0020' => $service, 'c0030' => $providerCode, 'c0040' => 'eba_qCO:qx2000', 'c0050' => '1', 'c0060' => $providerCode, 'c0070' => 'eba_qCO:qx2000'];
        // B_05.02.0060 is a key: a direct provider (rank 1) names itself as the recipient (EBA Q&A of 28.03.2025).
        // Subcontractors only for a service that supports a critical or important function (EBA Q&A of 28.03.2025, no. 70, 79, 110).
        foreach ($critical ? $supplier->getSubcontractors() : [] as $sub) {
            $subCode = strtoupper(trim((string) $sub->getLeiCode()));
            if ($subCode === '') {
                // An identifier is the key of the chain row: without it the subcontractor cannot be written, so it is named.
                $gaps[] = ['template' => 'B_05.02', 'column' => 'c0030', 'reason' => 'missing_subcontractor_lei', 'subject' => (string) $sub->getName(), 'ref' => $ref];

                continue;
            }
            if (!Iso17442::isValid($subCode)) {
                $gaps[] = ['template' => 'B_05.01', 'column' => 'c0010', 'reason' => 'invalid_lei', 'subject' => (string) $sub->getName(), 'ref' => $ref];
            }
            $parent = $sub->getParentSubcontractor();
            $recipient = $parent === null ? $providerCode : strtoupper(trim((string) $parent->getLeiCode()));
            if ($recipient === '') {
                $gaps[] = ['template' => 'B_05.02', 'column' => 'c0060', 'reason' => 'missing_subcontractor_lei', 'subject' => (string) $parent?->getName(), 'ref' => $ref];
            }
            // A subcontractor of the chain is an ICT third-party service provider of its own (instructions B_05.01 c): it gets its row there.
            $subCountry = $this->country($sub->getCountry());
            if ($subCountry === '') {
                $gaps[] = ['template' => 'B_05.01', 'column' => 'c0080', 'reason' => 'missing_provider_country', 'subject' => (string) $sub->getName(), 'ref' => $ref];
            }
            $tables['B_05.01'][] = $this->providerRow($subCode, (string) $sub->getName(), $subCountry);
            // The chain belongs to the contract's service, so its type is the contract's (B_05.02.0020).
            $tables['B_05.02'][] = [
                'c0010' => $reference, 'c0020' => $service, 'c0030' => $subCode, 'c0040' => 'eba_qCO:qx2000',
                'c0050' => (string) $sub->getTier(), 'c0060' => $recipient, 'c0070' => $recipient === '' ? '' : 'eba_qCO:qx2000',
            ];
        }
        $start = $contract->getStartDate();
        if ($start === null) {
            $gap('B_02.02', 'c0070', 'missing_contract_start');
        }


        // Obligations that apply when the service supports a critical or important function (instructions B_02.02).
        $stored = $contract->getDataStored();
        $storageCountry = $this->country($contract->getDataStorageCountry());
        $sensitivity = $this->label('B_02.02', 'c0170', ucfirst((string) $contract->getDataSensitivity()));
        $reliance = $this->label('B_02.02', 'c0180', self::RELIANCE_LABELS[(string) $contract->getReliance()] ?? '');
        $law = $this->country($contract->getGoverningLawCountry());
        $serviceCountry = $this->country($contract->getServiceCountry());
        $management = $this->country($contract->getDataManagementCountry());
        if ($critical) {
            foreach ([
                'c0100' => $contract->getNoticeDaysEntity() !== null, 'c0110' => $contract->getNoticeDaysProvider() !== null,
                'c0120' => $law !== '', 'c0130' => $serviceCountry !== '', 'c0140' => $stored !== null,
                'c0160' => $management !== '', 'c0180' => $reliance !== '',
            ] as $column => $present) {
                if (!$present) {
                    $gap('B_02.02', $column, 'missing_critical_contract_field');
                }
            }
            if ($stored === true) {
                foreach (['c0150' => $storageCountry !== '', 'c0170' => $sensitivity !== ''] as $column => $present) {
                    if (!$present) {
                        $gap('B_02.02', $column, 'missing_critical_contract_field');
                    }
                }
            }
        }

        if ($critical) {
            $tables['B_07.01'][] = $this->assessmentRow($supplier, $contract, $reference, $providerCode, $service, array_values($functions->toArray()), $gap);
        }

        // c0130, c0150 and c0160 are keys and cannot stay empty: the list has "Not applicable" for a service that supports no
        // critical function, stores no data or processes none (EBA Q&A of 28.03.2025 on B_02.02.0130, .0150, .0160).
        $notApplicable = $this->codeLists->isAllowed('B_02.02', 'c0130', 'eba_GA:qx2007') ? 'eba_GA:qx2007' : '';
        foreach ($functions as $function) {
            $tables['B_02.02'][] = [
                'c0010' => $reference, 'c0020' => $entityLei, 'c0030' => $providerCode, 'c0040' => 'eba_qCO:qx2000',
                'c0050' => 'F' . $function->getId(), 'c0060' => $service,
                'c0070' => $start?->format('Y-m-d') ?? '', 'c0080' => $end?->format('Y-m-d') ?? '9999-12-31', 'c0090' => '',
                'c0100' => (string) $contract->getNoticeDaysEntity(), 'c0110' => (string) $contract->getNoticeDaysProvider(),
                'c0120' => $law, 'c0130' => $function->getDoraCriticalOrImportant() === true && $serviceCountry !== '' ? $serviceCountry : $notApplicable,
                'c0140' => $stored === null ? '' : $this->label('B_02.02', 'c0140', $stored ? 'Yes' : 'No'),
                'c0150' => $stored === true && $storageCountry !== '' ? $storageCountry : $notApplicable, 'c0160' => $management !== '' ? $management : $notApplicable,
                'c0170' => $stored === true ? $sensitivity : '', 'c0180' => $reliance,
            ];
        }

        return ['tables' => $tables, 'gaps' => $gaps];
    }

    /**
     * B_07.01: only for a service that supports a critical or important function. Last audit and exit plan are the
     * supplier's own data, the impact of discontinuing is the highest impact assessed on the supported functions.
     *
     * @param list<\App\Entity\BusinessProcess> $functions
     * @return array<string, string>
     */
    private function assessmentRow(Supplier $supplier, SupplierDoraContract $contract, string $reference, string $providerCode, string $service, array $functions, \Closure $gap): array
    {
        $substitutability = $this->allowed('B_07.01', 'c0050', (string) $contract->getSubstitutability());
        if ($substitutability === '') {
            // The supplier's earlier easy/medium rating maps exactly; "hard" does not (not substitutable or highly complex).
            $substitutability = match ($supplier->getSubstitutability()) {
                'easy' => $this->label('B_07.01', 'c0050', 'Easily substitutable'),
                'medium' => $this->label('B_07.01', 'c0050', 'Medium complexity in terms of substitutability'),
                default => '',
            };
        }
        if ($substitutability === '') {
            $gap('B_07.01', 'c0050', 'missing_substitutability');
        }
        $reason = $this->allowed('B_07.01', 'c0060', (string) $contract->getSubstitutabilityReason());
        $difficult = [$this->label('B_07.01', 'c0050', 'Not substitutable'), $this->label('B_07.01', 'c0050', 'Highly complex substitutability')];
        if ($reason === '' && $substitutability !== '' && in_array($substitutability, $difficult, true)) {
            $gap('B_07.01', 'c0060', 'missing_substitutability_reason');
        }
        $audit = $supplier->getLastDoraAuditDate();
        if ($audit === null) {
            $gap('B_07.01', 'c0070', 'missing_last_audit');
        }
        $reintegration = $this->allowed('B_07.01', 'c0090', (string) $contract->getReintegration());
        if ($reintegration === '') {
            $gap('B_07.01', 'c0090', 'missing_reintegration');
        }
        $impact = '';
        foreach (['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'] as $key => $label) {
            foreach ($functions as $function) {
                if ($function->getDoraDiscontinuationImpact() === $key) {
                    $impact = $this->label('B_07.01', 'c0100', $label);
                    break 2;
                }
            }
        }
        if ($impact === '') {
            $gap('B_07.01', 'c0100', 'missing_supported_function_impact');
        }
        $alternatives = $contract->getAlternativesIdentified();
        if ($alternatives === null) {
            $gap('B_07.01', 'c0110', 'missing_alternatives_assessment');
        }

        return [
            'c0010' => $reference, 'c0020' => $providerCode, 'c0030' => 'eba_qCO:qx2000', 'c0040' => $service,
            'c0050' => $substitutability, 'c0060' => $reason, 'c0070' => $audit?->format('Y-m-d') ?? '',
            'c0080' => $this->label('B_07.01', 'c0080', $supplier->hasExitStrategy() ? 'Yes' : 'No'),
            'c0090' => $reintegration, 'c0100' => $impact,
            'c0110' => $alternatives === null ? '' : $this->label('B_07.01', 'c0110', $alternatives ? 'Yes' : 'No'),
            'c0120' => $alternatives === true ? (string) $contract->getAlternatives() : '',
        ];
    }

    /**
     * A row of B_05.01 for a provider identified by its LEI (legal person); $countryCode is the list code or ''.
     *
     * @return array<string, string>
     */
    public function providerRow(string $lei, string $name, string $countryCode): array
    {
        return [
            'c0010' => $lei, 'c0020' => 'eba_qCO:qx2000', 'c0030' => '', 'c0040' => '',
            'c0050' => $name, 'c0060' => $name, 'c0070' => 'eba_CT:x212', 'c0080' => $countryCode,
            // No group data is captured: the provider is its own ultimate parent (EBA Q&A of 28.03.2025, no. 99).
            'c0090' => '', 'c0100' => '', 'c0110' => $lei, 'c0120' => 'eba_qCO:qx2000',
        ];
    }

    private function allowed(string $table, string $column, string $code): string
    {
        return $code !== '' && $this->codeLists->isAllowed($table, $column, $code) ? $code : '';
    }

    /** The code whose list label is exactly $label; '' when there is none (never a guess by position). */
    private function label(string $table, string $column, string $label): string
    {
        $code = array_search($label, $this->codeLists->allowedValues($table, $column), true);

        return $code === false ? '' : (string) $code;
    }

    private function country(?string $iso): string
    {
        $code = 'eba_GA:' . strtoupper(trim((string) $iso));

        return $this->codeLists->isAllowed('B_02.02', 'c0120', $code) ? $code : '';
    }
}
