<?php

declare(strict_types=1);

namespace App\Service\Compliance;

/**
 * Old → ISO 22301:2019 clause ids of the ISO-22301 catalogue (catalogue correction 2026-12).
 *
 * Releases up to 5.1 numbered 8.2.x / 8.3.x differently from the 2019 edition (clause outline read in the
 * publisher's preview, Edition 2, 2019-10: 8.2.2 Business impact analysis, 8.2.3 Risk assessment,
 * 8.3.2 Identification, 8.3.3 Selection, 8.3.4 Resource requirements, 8.3.5 Implementation of solutions).
 * A key with a target is moved IN PLACE by the migration (same row, so fulfilments, evidence and mappings
 * move with the substance); a key with `null` names no clause of the edition — the row is kept as
 * {@see self::LEGACY_PREFIX} + old id when anything points at it, else removed. Titles and texts of the
 * rows come from LoadIso22301RequirementsCommand (post-update step iso22301_catalogue).
 */
final class Iso22301Rekey
{
    public const LEGACY_PREFIX = 'LEGACY-';

    public const LEGACY_CATEGORY = 'Entfallen (Katalogkorrektur 2026-12)';

    /** @var array<string, string|null> */
    public const MAP = [
        // old 8.2.3 "Time Frames for Recovery": not a clause of 2019 (time frames are part of 8.2.2)
        'ISO22301-8.2.3' => null,
        // old 8.2.4 "Risk Assessment (BIA Context)" = 8.2.3 Risk assessment
        'ISO22301-8.2.4' => 'ISO22301-8.2.3',
        // old 8.3.2 "Selection of Strategy" = 8.3.3 Selection of strategies and solutions
        'ISO22301-8.3.2' => 'ISO22301-8.3.3',
        // old 8.3.3 "Resource Requirements" = 8.3.4
        'ISO22301-8.3.3' => 'ISO22301-8.3.4',
        // old 8.3.4 "Protection and Mitigation" = 8.3.5 Implementation of solutions
        'ISO22301-8.3.4' => 'ISO22301-8.3.5',
    ];

    public static function legacyId(string $old): string
    {
        return self::LEGACY_PREFIX . $old;
    }
}
