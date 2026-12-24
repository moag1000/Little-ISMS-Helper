<?php

declare(strict_types=1);

namespace App\Service\Incident;

use App\Entity\Tenant;

/**
 * The organisation's thresholds for the NIS-2 pre-check "significant incident"
 * (NIS-2 Art. 23 (3)), kept in the tenant settings (key "nis2_significance").
 * Defaults are the orientation values of Implementing Regulation (EU)
 * 2024/2690 Art. 3; the organisation adjusts them to its size and sector
 * under Admin > Incident-SLAs. The pre-check only suggests — the organisation
 * decides whether an incident is reportable.
 */
final class Nis2SignificanceCriteria
{
    public const string SETTINGS_KEY = \App\Tenant\TenantSettingKeys::NIS2_SIGNIFICANCE;
    public const int DEFAULT_FINANCIAL_LOSS_EUR = 500000;
    public const int DEFAULT_AFFECTED_PERSONS = 100;
    /** Upper bounds: a threshold beyond them means "no incident is ever significant" and is refused. */
    public const int MAX_FINANCIAL_LOSS_EUR = 100_000_000;
    public const int MAX_AFFECTED_PERSONS = 1_000_000;

    public static function isInRange(int $financialLossEur, int $affectedPersons): bool
    {
        return $financialLossEur >= 1 && $financialLossEur <= self::MAX_FINANCIAL_LOSS_EUR
            && $affectedPersons >= 1 && $affectedPersons <= self::MAX_AFFECTED_PERSONS;
    }

    public static function financialLossEur(?Tenant $tenant): int
    {
        return self::value($tenant, 'financial_loss_eur', self::DEFAULT_FINANCIAL_LOSS_EUR);
    }

    public static function affectedPersons(?Tenant $tenant): int
    {
        return self::value($tenant, 'affected_persons', self::DEFAULT_AFFECTED_PERSONS);
    }

    public static function set(Tenant $tenant, int $financialLossEur, int $affectedPersons): void
    {
        $settings = $tenant->getSettings() ?? [];
        $settings[self::SETTINGS_KEY] = [
            'financial_loss_eur' => min(self::MAX_FINANCIAL_LOSS_EUR, max(1, $financialLossEur)),
            'affected_persons' => min(self::MAX_AFFECTED_PERSONS, max(1, $affectedPersons)),
        ];
        $tenant->setSettings($settings);
    }

    private static function value(?Tenant $tenant, string $key, int $default): int
    {
        $value = (int) (($tenant?->getSettings() ?? [])[self::SETTINGS_KEY][$key] ?? $default);
        // A value from an old backup file or hand-edited JSON beyond the bound counts as the bound.
        $max = $key === 'financial_loss_eur' ? self::MAX_FINANCIAL_LOSS_EUR : self::MAX_AFFECTED_PERSONS;

        return $value > 0 ? min($value, $max) : $default;
    }
}
