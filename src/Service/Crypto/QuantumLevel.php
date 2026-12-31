<?php

declare(strict_types=1);

namespace App\Service\Crypto;

/** Quantum risk level of a use case: "hoch", "mittel", "niedrig" (BSI guideline on the PQC migration, 11.09.2026, section 3 and 4.5). */
enum QuantumLevel: string
{
    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    /** 1–5 scale of an asset's confidentiality value or of the migration priority, 5 = highest. */
    public static function fromScale(?int $value): ?self
    {
        return match (true) {
            $value === null => null,
            $value >= 4 => self::High,
            $value === 3 => self::Medium,
            default => self::Low,
        };
    }
}
