<?php

declare(strict_types=1);

namespace App\Tests\Service\Incident;

use App\Entity\Tenant;
use App\Service\Incident\Nis2SignificanceCriteria;
use App\Tenant\TenantSettingKeys;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** S47 (F-05): a NIS-2 significance threshold nobody can reach switches the pre-check off. */
final class Nis2SignificanceBoundsTest extends TestCase
{
    #[Test]
    public function rangeCheckRefusesZeroAndAbsurdlyHighThresholds(): void
    {
        self::assertTrue(Nis2SignificanceCriteria::isInRange(1, 1));
        self::assertTrue(Nis2SignificanceCriteria::isInRange(Nis2SignificanceCriteria::MAX_FINANCIAL_LOSS_EUR, Nis2SignificanceCriteria::MAX_AFFECTED_PERSONS));
        self::assertFalse(Nis2SignificanceCriteria::isInRange(0, 10));
        self::assertFalse(Nis2SignificanceCriteria::isInRange(10, 0));
        self::assertFalse(Nis2SignificanceCriteria::isInRange(PHP_INT_MAX, 10));
        self::assertFalse(Nis2SignificanceCriteria::isInRange(10, PHP_INT_MAX));
    }

    #[Test]
    public function aValueFromAFileBeyondTheBoundCountsAsTheBound(): void
    {
        $tenant = new Tenant();
        $tenant->setSettings([TenantSettingKeys::NIS2_SIGNIFICANCE => ['financial_loss_eur' => PHP_INT_MAX, 'affected_persons' => PHP_INT_MAX]]);

        self::assertSame(Nis2SignificanceCriteria::MAX_FINANCIAL_LOSS_EUR, Nis2SignificanceCriteria::financialLossEur($tenant));
        self::assertSame(Nis2SignificanceCriteria::MAX_AFFECTED_PERSONS, Nis2SignificanceCriteria::affectedPersons($tenant));
    }

    #[Test]
    public function aRestoreFileNeverSetsTheThresholds(): void
    {
        $live = [TenantSettingKeys::NIS2_SIGNIFICANCE => ['financial_loss_eur' => 100, 'affected_persons' => 5]];
        $file = [TenantSettingKeys::NIS2_SIGNIFICANCE => ['financial_loss_eur' => 99999999, 'affected_persons' => 99999]];

        self::assertSame($live, TenantSettingKeys::forRestore($file, $live));
    }
}
