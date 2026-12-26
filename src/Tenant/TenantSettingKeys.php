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
    public const string ENTRA = 'entra';
    public const string MCP = 'mcp';
    public const string LOCATION_MAP = 'location_map';
    public const string MRIS = 'mris';
    public const string ORGANISATION = 'organisation';
    public const string NIS2_SIGNIFICANCE = 'nis2_significance';

    /** Blocks that carry a switch with effect outside the organisation: never taken from a restore file. */
    public const array SWITCHES = [self::AI, self::ENTRA, self::MCP, self::LOCATION_MAP, self::NIS2_SIGNIFICANCE];

    /** Blocks of plain organisation data: taken from the file. */
    public const array DATA = [self::MRIS, self::ORGANISATION];

    /** Sub-keys of the DATA blocks a restore file may carry (writer: setup, organisation form, MRIS pages). */
    private const array DATA_SUBKEYS = [
        self::ORGANISATION => ['employee_count', 'industries', 'country', 'description', 'selected_modules', 'selected_frameworks', 'setup_completed_at', 'last_modified_at'],
        self::MRIS => ['kpis_enabled', 'manual_kpis'],
    ];

    /**
     * @param array<mixed>  $block
     * @param list<string>  $known
     * @return array<mixed>
     */
    private static function onlyKnown(array $block, array $known): array
    {
        $clean = [];
        foreach ($block as $key => $value) {
            if (!in_array($key, $known, true)) {
                continue;
            }
            if (is_scalar($value) || $value === null
                || (is_array($value) && array_filter($value, static fn ($v): bool => !is_scalar($v) && $v !== null) === [])) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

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
        // A file brings only the sub-keys the code knows, scalars or lists of scalars (no free structure).
        foreach (self::DATA_SUBKEYS as $block => $known) {
            if (isset($result[$block])) {
                $result[$block] = self::onlyKnown((array) $result[$block], $known);
            }
        }
        foreach (self::SWITCHES as $key) {
            if (isset($live[$key])) {
                $result[$key] = $live[$key];
            }
        }

        return $result;
    }
}
