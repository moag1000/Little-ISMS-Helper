<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * TISAX assessment objectives (Prüfziele) and the assessment level (AL) each one requires.
 *
 * Source: ENX TISAX Participant Handbook, version 2.8 of 2025-03-13 (read online 2026-12-27): objectives and assessment
 * levels 4.3.3.1 and 4.3.3.5 (table 5), ISA criteria catalogues 5.2.2.1 (table 7), label hierarchy 5.4.14.1. The handbook
 * names "Info high" / "Info very high" only for scopes registered until 31 March 2024; "Confidential" and "Strictly
 * confidential" replace them from 1 April 2024. An objective is what a label states; the label itself carries the
 * objective's name, and a label brings the labels below it in the hierarchy ({@see self::included()}).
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

    /**
     * ISA criteria catalogues the objective is assessed against (handbook table 7).
     *
     * @return list<string> `information_security`, `prototype_protection`, `data_protection`
     */
    public function catalogues(): array
    {
        return match ($this) {
            self::PROTO_PARTS, self::PROTO_VEHICLES, self::TEST_VEHICLES, self::PROTO_EVENTS => ['prototype_protection'],
            self::DATA, self::SPECIAL_DATA => ['information_security', 'data_protection'],
            default => ['information_security'],
        };
    }

    /**
     * Labels that come with this one, all levels below it (handbook 5.4.14.1: "Info high" contains "Confidential" and
     * "High availability"; "Info very high" "Strictly confidential" and "Very high availability"; "Strictly
     * confidential" "Confidential"; "Very high availability" "High availability"; "Special data" "Data").
     *
     * @return list<self>
     */
    public function included(): array
    {
        return match ($this) {
            self::INFO_HIGH => [self::CONFIDENTIAL, self::HIGH_AVAILABILITY],
            self::INFO_VERY_HIGH => [self::STRICTLY_CONFIDENTIAL, self::CONFIDENTIAL, self::VERY_HIGH_AVAILABILITY, self::HIGH_AVAILABILITY],
            self::STRICTLY_CONFIDENTIAL => [self::CONFIDENTIAL],
            self::VERY_HIGH_AVAILABILITY => [self::HIGH_AVAILABILITY],
            self::SPECIAL_DATA => [self::DATA],
            default => [],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $o): string => $o->value, self::cases());
    }
}
