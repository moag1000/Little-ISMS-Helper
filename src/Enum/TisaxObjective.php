<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * TISAX assessment objectives (Prüfziele) and the assessment level (AL) each one requires.
 *
 * Source: ENX TISAX Participant Handbook, version 2.8 of 2025-03-13, section 4.3.3.1. The handbook names the objectives
 * "Info high" / "Info very high" only for scopes registered until 31 March 2024; "Confidential" and "Strictly
 * confidential" replace them from 1 April 2024. An objective is what a label states; the label itself carries
 * the objective's name. The assignment of objectives to the three ISA catalogues is not repeated here.
 */
enum TisaxObjective: string
{
    case INFO_HIGH = 'info_high';
    case INFO_VERY_HIGH = 'info_very_high';
    case CONFIDENTIAL = 'confidential';
    case STRICTLY_CONFIDENTIAL = 'strictly_confidential';
    case HIGH_AVAILABILITY = 'high_availability';
    case VERY_HIGH_AVAILABILITY = 'very_high_availability';
    case PROTO_PARTS = 'proto_parts';
    case PROTO_VEHICLES = 'proto_vehicles';
    case TEST_VEHICLES = 'test_vehicles';
    case PROTO_EVENTS = 'proto_events';
    case DATA = 'data';
    case SPECIAL_DATA = 'special_data';

    /** Assessment level (2 = plausibility check, 3 = on-site or remote audit) the objective requires. */
    public function assessmentLevel(): int
    {
        return match ($this) {
            self::INFO_VERY_HIGH, self::STRICTLY_CONFIDENTIAL, self::VERY_HIGH_AVAILABILITY,
            self::PROTO_PARTS, self::PROTO_VEHICLES, self::SPECIAL_DATA => 3,
            default => 2,
        };
    }

    /** Names kept for labels issued under the old naming; new scopes choose the successor. */
    public function isRetired(): bool
    {
        return $this === self::INFO_HIGH || $this === self::INFO_VERY_HIGH;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $o): string => $o->value, self::cases());
    }
}
