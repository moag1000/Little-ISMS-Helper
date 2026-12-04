<?php

declare(strict_types=1);

namespace App\Service\Compliance;

/**
 * Old → real article ids of the DORA Level-2 catalogue (catalogue correction 2026-12).
 *
 * Earlier releases keyed six acts by articles taken from drafts (and invented some). A key
 * with a target is moved IN PLACE by the migration (same row, so fulfilments, evidence,
 * controls and mappings stay attached); a key with `null` names no article of the act —
 * the row is kept as {@see self::LEGACY_PREFIX} + old id when anything points at it, else removed.
 * The ids are the checked EUR-Lex article numbers (CDR 2024/1772, 2025/301, CIR 2025/302,
 * CDR 2025/532, 2025/295, 2024/1773, 2024/1505); the test DoraLevel2CatalogueConsistencyTest
 * keeps this table, the loader and the mapping files together.
 */
final class DoraLevel2Rekey
{
    public const LEGACY_PREFIX = 'LEGACY-';

    public const LEGACY_CATEGORY = 'Entfallen (Katalogkorrektur 2026-12)';

    /** @var array<string, string|null> */
    public const MAP = [
        // CDR 2024/1772
        'RTS-INC-CLASS-Art.1' => null,
        'RTS-INC-CLASS-Art.2' => 'RTS-INC-CLASS-Art.1',
        'RTS-INC-CLASS-Art.3' => 'RTS-INC-CLASS-Art.2',
        'RTS-INC-CLASS-Art.4' => 'RTS-INC-CLASS-Art.3',
        'RTS-INC-CLASS-Art.5' => 'RTS-INC-CLASS-Art.4',
        'RTS-INC-CLASS-Art.6' => 'RTS-INC-CLASS-Art.5',
        'RTS-INC-CLASS-Art.7' => 'RTS-INC-CLASS-Art.6',
        'RTS-INC-CLASS-Art.8' => 'RTS-INC-CLASS-Art.7',
        'RTS-INC-CLASS-Art.9' => 'RTS-INC-CLASS-Art.8',
        'RTS-INC-CLASS-Art.10' => null,
        'RTS-INC-CLASS-Art.11' => 'RTS-INC-CLASS-Art.10',
        'RTS-INC-CLASS-Art.12' => 'RTS-INC-CLASS-Art.13',
        // CDR 2025/301 (+ CIR 2025/302 for the outsourcing row)
        'RTS-INC-REPORT-Art.1' => 'RTS-INC-REPORT-Art.2',
        'RTS-INC-REPORT-Art.2' => 'RTS-INC-REPORT-Art.3',
        'RTS-INC-REPORT-Art.3' => 'RTS-INC-REPORT-Art.4',
        'RTS-INC-REPORT-Art.4' => 'RTS-INC-REPORT-Art.6',
        'RTS-INC-REPORT-Art.5' => null,
        'RTS-INC-REPORT-Art.6' => null,
        'RTS-INC-REPORT-Art.7' => 'ITS-INC-REPORT-Art.6',
        'RTS-INC-REPORT-Art.8' => null,
        'RTS-INC-REPORT-Art.9' => null,
        'RTS-INC-REPORT-Art.10' => 'RTS-INC-REPORT-Art.7',
        // CIR 2025/302 (there was no such act under "2024/2955")
        'ITS-INC-REPORT-Art.1' => null,
        'ITS-INC-REPORT-Art.2' => 'ITS-INC-REPORT-Art.1',
        'ITS-INC-REPORT-Art.3' => 'ITS-INC-REPORT-Art.4',
        'ITS-INC-REPORT-Art.4' => null,
        'ITS-INC-REPORT-Art.5' => null,
        // CDR 2025/532
        'RTS-Subcontracting-Art.1' => null,
        'RTS-Subcontracting-Art.2' => 'RTS-Subcontracting-Art.4',
        'RTS-Subcontracting-Art.3' => 'RTS-Subcontracting-Art.3',
        'RTS-Subcontracting-Art.4' => 'RTS-Subcontracting-Art.5',
        'RTS-Subcontracting-Art.5' => null,
        'RTS-Subcontracting-Art.6' => null,
        'RTS-Subcontracting-Art.7' => 'RTS-Subcontracting-Art.6',
        'RTS-Subcontracting-Art.8' => null,
        'RTS-Subcontracting-Art.9' => 'RTS-Subcontracting-Art.7',
        // CDR 2025/295 (criteria, fees and JET composition are other acts)
        'RTS-Oversight-Art.1' => null,
        'RTS-Oversight-Art.2' => 'RTS-Oversight-Art.2',
        'RTS-Oversight-Art.3' => null,
        'RTS-Oversight-Art.4' => null,
        'RTS-Oversight-Art.5' => null,
        'RTS-Oversight-Art.6' => null,
        'RTS-Oversight-Art.7' => null,
        'RTS-Oversight-Art.8' => 'RTS-Oversight-Art.6',
        'RTS-Oversight-Art.9' => 'RTS-Oversight-Art.7',
        // CDR 2024/1773
        'RTS-TPP-Policy-Art.1' => null,
        'RTS-TPP-Policy-Art.2' => 'RTS-TPP-Policy-Art.3',
        'RTS-TPP-Policy-Art.3' => 'RTS-TPP-Policy-Art.5',
        'RTS-TPP-Policy-Art.4' => 'RTS-TPP-Policy-Art.8',
        'RTS-TPP-Policy-Art.5' => 'RTS-TPP-Policy-Art.9',
        'RTS-TPP-Policy-Art.6' => null,
        'RTS-TPP-Policy-Art.7' => 'RTS-TPP-Policy-Art.10',
        'RTS-TPP-Policy-Art.8' => null,
        'RTS-TPP-Policy-Art.9' => 'RTS-TPP-Policy-Art.11',
        // CDR 2024/1505
        'CDR-Oversight-Fees-Art.1' => null,
        'CDR-Oversight-Fees-Art.2' => 'CDR-Oversight-Fees-Art.1',
        'CDR-Oversight-Fees-Art.3' => 'CDR-Oversight-Fees-Art.3',
        'CDR-Oversight-Fees-Art.4' => 'CDR-Oversight-Fees-Art.5',
        'CDR-Oversight-Fees-Art.5' => 'CDR-Oversight-Fees-Art.7',
    ];

    /**
     * Second wave (2024/1774, 2025/1190, 2024/1502, 2024/2956), read at the Publications Office
     * (Cellar) 2026-12. Same rules as {@see self::MAP}; kept apart because migration
     * Version20261204020000 applies exactly this table, the earlier migration only MAP.
     * A target already held by a row that does not move away is treated as `null` (the old row
     * is retained as LEGACY instead of colliding).
     *
     * @var array<string, string|null>
     */
    public const MAP_WAVE2 = [
        // CDR 2024/1774 — ICT risk management framework (draft numbering → real articles 1–27)
        'RTS-ICT-RMF-Art.1' => null,
        'RTS-ICT-RMF-Art.2' => 'RTS-ICT-RMF-Art.1',
        'RTS-ICT-RMF-Art.3' => 'RTS-ICT-RMF-Art.2',
        'RTS-ICT-RMF-Art.4' => null,
        'RTS-ICT-RMF-Art.5' => 'RTS-ICT-RMF-Art.4',
        'RTS-ICT-RMF-Art.6' => 'RTS-ICT-RMF-Art.6',
        'RTS-ICT-RMF-Art.7' => 'RTS-ICT-RMF-Art.7',
        'RTS-ICT-RMF-Art.8' => 'RTS-ICT-RMF-Art.8',
        'RTS-ICT-RMF-Art.9' => 'RTS-ICT-RMF-Art.9',
        'RTS-ICT-RMF-Art.10' => 'RTS-ICT-RMF-Art.10',
        'RTS-ICT-RMF-Art.11' => 'RTS-ICT-RMF-Art.11',
        'RTS-ICT-RMF-Art.12' => 'RTS-ICT-RMF-Art.12',
        'RTS-ICT-RMF-Art.13' => 'RTS-ICT-RMF-Art.13',
        'RTS-ICT-RMF-Art.14' => 'RTS-ICT-RMF-Art.14',
        'RTS-ICT-RMF-Art.15' => 'RTS-ICT-RMF-Art.15',
        'RTS-ICT-RMF-Art.16' => 'RTS-ICT-RMF-Art.16',
        'RTS-ICT-RMF-Art.17' => 'RTS-ICT-RMF-Art.18',
        'RTS-ICT-RMF-Art.18' => 'RTS-ICT-RMF-Art.19',
        'RTS-ICT-RMF-Art.19' => 'RTS-ICT-RMF-Art.20',
        'RTS-ICT-RMF-Art.20' => 'RTS-ICT-RMF-Art.21',
        'RTS-ICT-RMF-Art.21' => 'RTS-ICT-RMF-Art.22',
        'RTS-ICT-RMF-Art.22' => 'RTS-ICT-RMF-Art.23',
        'RTS-ICT-RMF-Art.23' => 'RTS-ICT-RMF-Art.24',
        'RTS-ICT-RMF-Art.24' => null,
        'RTS-ICT-RMF-Art.25' => 'RTS-ICT-RMF-Art.25',
        'RTS-ICT-RMF-Art.26' => 'RTS-ICT-RMF-Art.26',
        'RTS-ICT-RMF-Art.27' => null,
        'RTS-ICT-RMF-Art.28' => null,
        'RTS-ICT-RMF-Art.29' => 'RTS-ICT-RMF-Art.27',
        'RTS-ICT-RMF-Art.30' => null,
        // CDR 2024/1774 — Title III simplified framework (real articles 28–41)
        'RTS-ICT-RMF-SIMPL-Art.1' => null,
        'RTS-ICT-RMF-SIMPL-Art.2' => 'RTS-ICT-RMF-SIMPL-Art.28',
        'RTS-ICT-RMF-SIMPL-Art.3' => null,
        'RTS-ICT-RMF-SIMPL-Art.4' => null,
        'RTS-ICT-RMF-SIMPL-Art.5' => 'RTS-ICT-RMF-SIMPL-Art.30',
        'RTS-ICT-RMF-SIMPL-Art.6' => null,
        'RTS-ICT-RMF-SIMPL-Art.7' => 'RTS-ICT-RMF-SIMPL-Art.31',
        'RTS-ICT-RMF-SIMPL-Art.8' => 'RTS-ICT-RMF-SIMPL-Art.32',
        'RTS-ICT-RMF-SIMPL-Art.9' => 'RTS-ICT-RMF-SIMPL-Art.33',
        'RTS-ICT-RMF-SIMPL-Art.10' => 'RTS-ICT-RMF-SIMPL-Art.34',
        'RTS-ICT-RMF-SIMPL-Art.11' => 'RTS-ICT-RMF-SIMPL-Art.35',
        'RTS-ICT-RMF-SIMPL-Art.12' => null,
        'RTS-ICT-RMF-SIMPL-Art.13' => 'RTS-ICT-RMF-SIMPL-Art.39',
        'RTS-ICT-RMF-SIMPL-Art.14' => 'RTS-ICT-RMF-SIMPL-Art.41',
        // CDR 2025/1190 — TLPT
        'RTS-TLPT-Art.1' => 'RTS-TLPT-Art.1',
        'RTS-TLPT-Art.2' => 'RTS-TLPT-Art.2',
        'RTS-TLPT-Art.3' => null,
        'RTS-TLPT-Art.4' => null,
        'RTS-TLPT-Art.5' => 'RTS-TLPT-Art.9',
        'RTS-TLPT-Art.6' => 'RTS-TLPT-Art.10',
        'RTS-TLPT-Art.7' => 'RTS-TLPT-Art.11',
        'RTS-TLPT-Art.8' => null,
        'RTS-TLPT-Art.9' => 'RTS-TLPT-Art.12',
        'RTS-TLPT-Art.10' => 'RTS-TLPT-Art.8',
        'RTS-TLPT-Art.11' => 'RTS-TLPT-Art.7',
        'RTS-TLPT-Art.12' => 'RTS-TLPT-Art.16',
        'RTS-TLPT-Art.13' => 'RTS-TLPT-Art.17',
        // CDR 2024/1502 — CTPP criteria
        'RTS-CTPP-Crit-Art.1' => null,
        'RTS-CTPP-Crit-Art.2' => 'RTS-CTPP-Crit-Art.2',
        'RTS-CTPP-Crit-Art.3' => 'RTS-CTPP-Crit-Art.3',
        'RTS-CTPP-Crit-Art.4' => 'RTS-CTPP-Crit-Art.4',
        'RTS-CTPP-Crit-Art.5' => 'RTS-CTPP-Crit-Art.5',
        'RTS-CTPP-Crit-Art.6' => null,
        'RTS-CTPP-Crit-Art.7' => 'RTS-CTPP-Crit-Art.7',
        // CIR 2024/2956 — register templates (the act names them B_XX.YY)
        'ITS-Register-RT.01.01' => 'ITS-Register-B_01.01',
        'ITS-Register-RT.01.02' => 'ITS-Register-B_01.02',
        'ITS-Register-RT.01.03' => null,
        'ITS-Register-RT.02.01' => 'ITS-Register-B_02.01',
        'ITS-Register-RT.02.02' => 'ITS-Register-B_02.02',
        'ITS-Register-RT.02.03' => 'ITS-Register-B_02.03',
        'ITS-Register-RT.03.01' => 'ITS-Register-B_05.01',
        'ITS-Register-RT.03.02' => 'ITS-Register-B_03.02',
        'ITS-Register-RT.03.03' => null,
        'ITS-Register-RT.04.01' => null,
        'ITS-Register-RT.04.02' => null,
        'ITS-Register-RT.05.01' => null,
        'ITS-Register-RT.05.02' => 'ITS-Register-B_06.01',
        'ITS-Register-RT.05.03' => 'ITS-Register-B_07.01',
        'ITS-Register-RT.06.01' => 'ITS-Register-B_05.02',
        'ITS-Register-RT.06.02' => 'ITS-Register-Art.2',
        'ITS-Register-RT.07.01' => null,
        'ITS-Register-Frequency' => null,
    ];

    public static function legacyId(string $oldId): string
    {
        return self::LEGACY_PREFIX . $oldId;
    }
}
