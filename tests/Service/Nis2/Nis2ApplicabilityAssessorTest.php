<?php

declare(strict_types=1);

namespace App\Tests\Service\Nis2;

use App\Entity\Tenant;
use App\Service\Nis2\Nis2ApplicabilityAssessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Thresholds of BSIG § 28 (1) and (2): both the staff count and the turnover-and-balance-sheet
 * limbs, in both directions, one case per edge.
 */
final class Nis2ApplicabilityAssessorTest extends TestCase
{
    /** @return iterable<string, array{string, ?int, ?float, ?float, string}> */
    public static function sizeCases(): iterable
    {
        $e = Tenant::NIS2_ESSENTIAL;
        $i = Tenant::NIS2_IMPORTANT;
        $n = Tenant::NIS2_NOT_REGULATED;

        // Anlage 1, normal type (cloud provider)
        yield 'a1 250 staff → essential' => ['a1_6_1_4', 250, 1.0, 1.0, $e];
        yield 'a1 249 staff, small money → important' => ['a1_6_1_4', 249, 1.0, 1.0, $i]; // 249 ≥ 50
        yield 'a1 turnover 50 m and balance 43 m → NOT large (strictly above)' => ['a1_6_1_4', 10, 50_000_000.0, 43_000_000.0, $i];
        yield 'a1 turnover above 50 m and balance above 43 m → essential' => ['a1_6_1_4', 10, 50_000_001.0, 43_000_001.0, $e];
        yield 'a1 turnover above 50 m but balance 43 m → important, not essential' => ['a1_6_1_4', 10, 60_000_000.0, 43_000_000.0, $i];
        yield 'a1 50 staff → important' => ['a1_6_1_4', 50, 1.0, 1.0, $i];
        yield 'a1 49 staff, 10 m both → not regulated (strictly above)' => ['a1_6_1_4', 49, 10_000_000.0, 10_000_000.0, $n];
        yield 'a1 49 staff, above 10 m both → important' => ['a1_6_1_4', 49, 10_000_001.0, 10_000_001.0, $i];
        yield 'a1 49 staff, turnover above 10 m but balance 10 m → not regulated' => ['a1_6_1_4', 49, 20_000_000.0, 10_000_000.0, $n];

        // Anlage 2 is never essential
        yield 'a2 900 staff → important' => ['a2_5_4_1', 900, 900_000_000.0, 900_000_000.0, $i];
        yield 'a2 30 staff → not regulated' => ['a2_5_4_1', 30, 5_000_000.0, 5_000_000.0, $n];

        // Telecommunications: medium and up essential (§ 28 (1) 3), small important (§ 28 (2) 2)
        yield 'tk 50 staff → essential' => ['a1_6_1_9', 50, null, null, $e];
        yield 'tk small → important' => ['a1_6_1_9', 10, 1_000_000.0, 1_000_000.0, $i];

        // Qualified trust services, TLD, DNS: essential at any size
        yield 'qualified trust service, 1 person → essential' => ['a1_6_1_7q', 1, 1.0, 1.0, $e];
        yield 'dns, 1 person → essential' => ['a1_6_1_2', 1, 1.0, 1.0, $e];
        yield 'dns without any figures → essential' => ['a1_6_1_2', null, null, null, $e];

        // Other trust service providers: important at any size, essential when large
        yield 'trust service, 1 person → important' => ['a1_6_1_7', 1, 1.0, 1.0, $i];
        yield 'trust service, 300 staff → essential' => ['a1_6_1_7', 300, 1.0, 1.0, $e];
    }

    #[Test]
    #[DataProvider('sizeCases')]
    public function sizeThresholdsFollowBsigSection28(string $type, ?int $staff, ?float $turnover, ?float $balance, string $expected): void
    {
        $result = (new Nis2ApplicabilityAssessor())->assess($type, $staff, $turnover, $balance);

        self::assertSame($expected, $result->category);
        self::assertNotSame([], $result->reasons, 'every determined result carries its reason and citation');
        self::assertStringContainsString('BSIG', $result->reasons[0][1]);
    }

    #[Test]
    public function aCriticalFacilityMakesAnyOrganisationEssential(): void
    {
        $result = (new Nis2ApplicabilityAssessor())->assess('a2_5_4_1', 3, 1.0, 1.0, criticalFacility: true);

        self::assertSame(Tenant::NIS2_ESSENTIAL, $result->category);
    }

    #[Test]
    public function missingInputsAreUndeterminedNotUnregulated(): void
    {
        $assessor = new Nis2ApplicabilityAssessor();

        $noType = $assessor->assess(null, 300, 1.0, 1.0);
        self::assertSame(Nis2ApplicabilityAssessor::UNDETERMINED, $noType->category);
        self::assertSame(['entity_type'], $noType->missing);

        // 30 staff known, money unknown: could be important (above 10 m) or not regulated.
        $noMoney = $assessor->assess('a1_6_1_4', 30, null, null);
        self::assertSame(Nis2ApplicabilityAssessor::UNDETERMINED, $noMoney->category);
        self::assertSame(['turnover', 'balance_sheet'], $noMoney->missing);

        // 300 staff decides alone: large, essential, nothing else needed.
        self::assertSame(Tenant::NIS2_ESSENTIAL, $assessor->assess('a1_6_1_4', 300, null, null)->category);
        // 60 staff in Anlage 2: important whatever the money is.
        self::assertSame(Tenant::NIS2_IMPORTANT, $assessor->assess('a2_5_4_1', 60, null, null)->category);
    }

    #[Test]
    public function noEntityTypeMeansNotRegulated(): void
    {
        $result = (new Nis2ApplicabilityAssessor())->assess(Nis2ApplicabilityAssessor::TYPE_NONE, 5000, 1e9, 1e9);

        self::assertSame(Tenant::NIS2_NOT_REGULATED, $result->category);
    }

    #[Test]
    public function everyTypeHasASectorOfTheRegistrationProfile(): void
    {
        foreach (Nis2ApplicabilityAssessor::TYPES as $code => $entry) {
            self::assertContains(
                $entry['sector'],
                \App\Entity\Authority\Nis2RegistrationProfile::VALID_SECTORS,
                $code,
            );
        }
    }
}
