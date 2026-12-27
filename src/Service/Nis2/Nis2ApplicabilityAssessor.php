<?php

declare(strict_types=1);

namespace App\Service\Nis2;

use App\Entity\Tenant;

/**
 * NIS-2 applicability check (Betroffenheitsprüfung): is the organisation a
 * "besonders wichtige" or a "wichtige Einrichtung", or not regulated?
 *
 * Source text: BSIG (BGBl. 2025 I Nr. 301), § 28 (1) to (4) and Anlagen 1 and 2,
 * gesetze-im-internet.de/bsig_2025, retrieved 2026-12-27. Size classes follow
 * Commission Recommendation 2003/361/EC (§ 28 (4) BSIG).
 *
 * The result is a reasoned PROPOSAL. The classification with legal effect is
 * confirmed by a person (the registration profile form); a missing input is its
 * own state ("undetermined"), never "not regulated".
 */
final class Nis2ApplicabilityAssessor
{
    /** One of the codes below, or none of the entity types of Anlage 1 and 2. */
    public const string TYPE_NONE = 'none';

    public const string UNDETERMINED = 'undetermined';

    /**
     * Entity types of BSIG Anlage 1 (annex 1) and Anlage 2 (annex 2), keyed
     * a<annex>_<number with underscores>. `sector` is the sector key of the
     * registration profile. `rule`: size = size classes of § 28 (1) 4 / (2) 3;
     * tk = telecommunications (§ 28 (1) 3, (2) 2); dns = qualified trust
     * service providers, TLD registries, DNS providers (§ 28 (1) 2); tsp =
     * other trust service providers (§ 28 (2) 1: important at any size, but
     * essential when large under § 28 (1) 4).
     */
    /** @var array<string, array{annex: int, sector: string, rule: string}> */
    public const array TYPES = [
        'a1_1_1_1' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_2' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_3' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_4' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_5' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_6' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_7' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_8' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_1_9' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_2_1' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_3_1' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_3_2' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_3_3' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_1' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_2' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_3' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_4' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_5' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_6' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_7' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_1_4_8' => ['annex' => 1, 'sector' => 'energy', 'rule' => 'size'],
        'a1_2_1_1' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_1_2' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_1_3' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_2_1' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_2_2' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_3_1' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_3_2' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_3_3' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_4_1' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_2_4_2' => ['annex' => 1, 'sector' => 'transport', 'rule' => 'size'],
        'a1_3_1_1' => ['annex' => 1, 'sector' => 'banking', 'rule' => 'size'],
        'a1_3_2_1' => ['annex' => 1, 'sector' => 'financial_market', 'rule' => 'size'],
        'a1_3_2_2' => ['annex' => 1, 'sector' => 'financial_market', 'rule' => 'size'],
        'a1_4_1_1' => ['annex' => 1, 'sector' => 'health', 'rule' => 'size'],
        'a1_4_1_2' => ['annex' => 1, 'sector' => 'health', 'rule' => 'size'],
        'a1_4_1_3' => ['annex' => 1, 'sector' => 'health', 'rule' => 'size'],
        'a1_4_1_4' => ['annex' => 1, 'sector' => 'health', 'rule' => 'size'],
        'a1_4_1_5' => ['annex' => 1, 'sector' => 'health', 'rule' => 'size'],
        'a1_5_1_1' => ['annex' => 1, 'sector' => 'drinking_water', 'rule' => 'size'],
        'a1_5_2_1' => ['annex' => 1, 'sector' => 'waste_water', 'rule' => 'size'],
        'a1_6_1_1' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'size'],
        'a1_6_1_2' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'dns'],
        'a1_6_1_3' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'dns'],
        'a1_6_1_4' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'size'],
        'a1_6_1_5' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'size'],
        'a1_6_1_6' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'size'],
        'a1_6_1_7q' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'dns'],
        'a1_6_1_7' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'tsp'],
        'a1_6_1_8' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'tk'],
        'a1_6_1_9' => ['annex' => 1, 'sector' => 'digital_infrastructure', 'rule' => 'tk'],
        'a1_6_1_10' => ['annex' => 1, 'sector' => 'ict_service_management', 'rule' => 'size'],
        'a1_6_1_11' => ['annex' => 1, 'sector' => 'ict_service_management', 'rule' => 'size'],
        'a1_7_1_1' => ['annex' => 1, 'sector' => 'space', 'rule' => 'size'],
        'a2_1_1_1' => ['annex' => 2, 'sector' => 'postal_courier', 'rule' => 'size'],
        'a2_2_1_1' => ['annex' => 2, 'sector' => 'waste_management', 'rule' => 'size'],
        'a2_3_1_1' => ['annex' => 2, 'sector' => 'chemicals', 'rule' => 'size'],
        'a2_4_1_1' => ['annex' => 2, 'sector' => 'food', 'rule' => 'size'],
        'a2_5_1_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_5_2_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_5_3_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_5_4_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_5_5_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_5_6_1' => ['annex' => 2, 'sector' => 'manufacturing', 'rule' => 'size'],
        'a2_6_1_1' => ['annex' => 2, 'sector' => 'digital_providers', 'rule' => 'size'],
        'a2_6_1_2' => ['annex' => 2, 'sector' => 'digital_providers', 'rule' => 'size'],
        'a2_6_1_3' => ['annex' => 2, 'sector' => 'digital_providers', 'rule' => 'size'],
        'a2_7_1_1' => ['annex' => 2, 'sector' => 'research', 'rule' => 'size'],
    ];

    /** @return list<string> */
    public static function typeCodes(): array
    {
        return [...array_keys(self::TYPES), self::TYPE_NONE];
    }

    /** Sector of the registration profile that goes with the entity type; "other" for none. */
    public static function sectorOf(?string $type): ?string
    {
        if ($type === self::TYPE_NONE) {
            return 'other';
        }

        return self::TYPES[$type ?? '']['sector'] ?? null;
    }

    /**
     * @param ?int    $headcount      employees (full-time equivalents, Recommendation 2003/361/EC)
     * @param ?float  $turnoverEur    annual turnover in EUR
     * @param ?float  $balanceEur     annual balance sheet total in EUR
     * @param bool    $criticalFacility operates a "kritische Anlage" (§ 28 (1) 1; decided by the KRITIS thresholds)
     */
    public function assess(
        ?string $type,
        ?int $headcount,
        ?float $turnoverEur,
        ?float $balanceEur,
        bool $criticalFacility = false,
    ): Nis2Applicability {
        if ($criticalFacility) {
            // § 28 (1) 1: an operator of a critical facility is essential, whatever its size.
            return new Nis2Applicability(Tenant::NIS2_ESSENTIAL, [['critical_facility', '§ 28 (1) Nr. 1 BSIG']], []);
        }

        if ($type === null || $type === '') {
            return new Nis2Applicability(self::UNDETERMINED, [], ['entity_type']);
        }
        if ($type === self::TYPE_NONE) {
            return new Nis2Applicability(Tenant::NIS2_NOT_REGULATED, [['no_entity_type', '§ 28 (1), (2), Anlagen 1 und 2 BSIG']], []);
        }
        $entry = self::TYPES[$type] ?? null;
        if ($entry === null) {
            return new Nis2Applicability(self::UNDETERMINED, [], ['entity_type']);
        }

        if ($entry['rule'] === 'dns') {
            return new Nis2Applicability(Tenant::NIS2_ESSENTIAL, [['any_size_essential', '§ 28 (1) Nr. 2 BSIG']], []);
        }
        if ($entry['rule'] === 'tsp') {
            // Large: essential (§ 28 (1) 4); otherwise important at any size (§ 28 (2) 1).
            return $this->bySize($entry, $headcount, $turnoverEur, $balanceEur, tspFloor: true);
        }

        return $this->bySize($entry, $headcount, $turnoverEur, $balanceEur, tspFloor: false);
    }

    /**
     * Sizes are monotone: more staff or more turnover never lowers the class. So the best
     * and the worst case over the unknown inputs bound the result; when they differ the
     * result is undetermined and the unknown inputs are named.
     *
     * @param array{annex: int, sector: string, rule: string} $entry
     */
    private function bySize(array $entry, ?int $headcount, ?float $turnover, ?float $balance, bool $tspFloor): Nis2Applicability
    {
        $low = $this->classify($entry, $headcount ?? 0, $turnover ?? 0.0, $balance ?? 0.0, $tspFloor);
        $high = $this->classify($entry, $headcount ?? PHP_INT_MAX, $turnover ?? INF, $balance ?? INF, $tspFloor);

        $missing = [];
        if ($low !== $high) {
            $missing = array_keys(array_filter(
                ['headcount' => $headcount, 'turnover' => $turnover, 'balance_sheet' => $balance],
                static fn ($v): bool => $v === null,
            ));

            return new Nis2Applicability(self::UNDETERMINED, [], $missing);
        }

        $reasons = [[$this->reasonKey($entry, $low, $tspFloor), $this->citation($entry, $low)]];

        return new Nis2Applicability($low, $reasons, []);
    }

    /** @param array{annex: int, sector: string, rule: string} $entry */
    private function classify(array $entry, int|float $headcount, float $turnover, float $balance, bool $tspFloor): string
    {
        $annex1 = $entry['annex'] === 1;
        $telecom = $entry['rule'] === 'tk';

        $large = $headcount >= 250 || ($turnover > 50_000_000 && $balance > 43_000_000);
        $medium = $headcount >= 50 || ($turnover > 10_000_000 && $balance > 10_000_000);

        if ($telecom && $medium) {
            return Tenant::NIS2_ESSENTIAL; // § 28 (1) 3
        }
        if ($annex1 && $large) {
            return Tenant::NIS2_ESSENTIAL; // § 28 (1) 4
        }
        if ($telecom || $tspFloor) {
            return Tenant::NIS2_IMPORTANT; // § 28 (2) 1 and 2, any size
        }

        return $medium ? Tenant::NIS2_IMPORTANT : Tenant::NIS2_NOT_REGULATED; // § 28 (2) 3
    }

    /** @param array{annex: int, sector: string, rule: string} $entry */
    private function reasonKey(array $entry, string $class, bool $tspFloor): string
    {
        if ($class === Tenant::NIS2_NOT_REGULATED) {
            return 'below_size';
        }
        if ($entry['rule'] === 'tk') {
            return $class === Tenant::NIS2_ESSENTIAL ? 'telecom_medium' : 'telecom_small';
        }
        if ($tspFloor && $class === Tenant::NIS2_IMPORTANT) {
            return 'trust_service_any_size';
        }

        return $class === Tenant::NIS2_ESSENTIAL ? 'annex1_large' : 'medium_' . ($entry['annex'] === 1 ? 'annex1' : 'annex2');
    }

    /** @param array{annex: int, sector: string, rule: string} $entry */
    private function citation(array $entry, string $class): string
    {
        if ($class === Tenant::NIS2_NOT_REGULATED) {
            return '§ 28 (1), (2) BSIG';
        }
        if ($entry['rule'] === 'tk') {
            return $class === Tenant::NIS2_ESSENTIAL ? '§ 28 (1) Nr. 3 BSIG' : '§ 28 (2) Nr. 2 BSIG';
        }
        if ($class === Tenant::NIS2_ESSENTIAL) {
            return '§ 28 (1) Nr. 4 BSIG';
        }

        return $entry['rule'] === 'tsp' ? '§ 28 (2) Nr. 1 BSIG' : '§ 28 (2) Nr. 3 BSIG';
    }
}
