<?php

declare(strict_types=1);

namespace App\Service\Authority;

use DateTimeImmutable;

/**
 * Reference date of the DORA register of information.
 *
 * The register is submitted once a year (BaFin names the submission window,
 * 9 to 30 March in 2026) and shows the state as of 31 December of the year
 * before. 31 December is the stand of the register, not the submission date,
 * so an export made in 2026 carries 2025-12-31. Source: sample report packages
 * of the EBA ("…_DORA_2024-12-31_…" for the first round) and the supervisors'
 * 2026 notices ("The reference date is 31 December 2025").
 */
final class DoraRoiReferenceDate
{
    public static function forExportDay(DateTimeImmutable $today): DateTimeImmutable
    {
        return $today->setDate((int) $today->format('Y') - 1, 12, 31)->setTime(0, 0);
    }
}
