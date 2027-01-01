<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * PolicyAcknowledgement lifecycle states.
 *
 * Backed by the existing VARCHAR(16) `policy_acknowledgements.status` column —
 * values are unchanged from the pre-enum string literals so no data
 * migration is needed.
 *
 * callers still pass and receive strings via
 * `setStatus()` / `getStatus()`. This enum provides a typed surface via
 * `getStatusEnum()` and is the migration target for typed status handling.
 */
enum PolicyAcknowledgementStatus: string
{
    use HasValues;

    case Pending = 'pending';
    case Acknowledged = 'acknowledged';

    /**
     * Translation-key for the human-readable status label.
     */
    public function label(): string
    {
        return 'policy_acknowledgement.status.' . $this->value;
    }

    /**
     * Aurora status-pill variant (success/info/warning/danger/neutral).
     */
    public function pillVariant(): string
    {
        return match ($this) {
            self::Pending      => 'warning',
            self::Acknowledged => 'success',
        };
    }
}
