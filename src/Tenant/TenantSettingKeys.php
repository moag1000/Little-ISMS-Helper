<?php

declare(strict_types=1);

namespace App\Tenant;

/**
 * The one list of top-level keys in Tenant.settings, and who decides each of them (S42, N10-03).
 *
 * A key is either a SWITCH (where personal data goes, who may write, which online service is
 * called, from which threshold an incident counts as significant (S47) — a decision of the organisation's admin/DPO with an audit trail) or DATA (values the
 * organisation keeps). An organisation restore takes DATA from the file and keeps the live
 * SWITCH blocks; a key in neither list is dropped (allowlist, not denylist).
 * `TenantSettingKeysContractTest` finds every key the code reads or writes and fails on one
 * that is not classified here.
 */
final class TenantSettingKeys
{
    public const string AI = 'ai';
    public const string MCP = 'mcp';
    public const string LOCATION_MAP = 'location_map';
    public const string MRIS = 'mris';
    public const string ORGANISATION = 'organisation';
    public const string NIS2_SIGNIFICANCE = 'nis2_significance';

    /** Blocks that carry a switch with effect outside the organisation: never taken from a restore file. */
    public const array SWITCHES = [self::AI, self::MCP, self::LOCATION_MAP, self::NIS2_SIGNIFICANCE];

    /** Blocks of plain organisation data: taken from the file. */
    public const array DATA = [self::MRIS, self::ORGANISATION];

    /** @return list<string> */
    public static function all(): array
    {
        return [...self::SWITCHES, ...self::DATA];
    }

    /**
     * Tenant.settings of an organisation restore: DATA from the file, SWITCHES from the live
     * record (a new organisation gets none, i.e. everything off), any other key dropped.
     *
     * @param array<string, mixed>      $fromFile
     * @param array<string, mixed>|null $live
     * @return array<string, mixed>
     */
    public static function forRestore(array $fromFile, ?array $live): array
    {
        $result = array_intersect_key($fromFile, array_flip(self::DATA));
        foreach (self::SWITCHES as $key) {
            if (isset($live[$key])) {
                $result[$key] = $live[$key];
            }
        }

        return $result;
    }
}
