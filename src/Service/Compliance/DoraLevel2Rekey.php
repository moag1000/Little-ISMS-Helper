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

    public static function legacyId(string $oldId): string
    {
        return self::LEGACY_PREFIX . $oldId;
    }
}
