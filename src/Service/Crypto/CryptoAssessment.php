<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use DateTimeImmutable;

/**
 * Result for one crypto inventory entry.
 *
 * @param DateTimeImmutable|null $deadline  latest end of the BSI-recommended use as the only method; null when no migration is owed
 * @param bool                   $levelKnown false: no linked asset and no migration priority, the deadline is the latest one and an earlier one (2030) may apply
 * @param string|null            $basis     where the level came from: `priority` (entered), `asset` (confidentiality of linked assets) or null
 */
final readonly class CryptoAssessment
{
    public function __construct(
        public CryptoClassification $classification,
        public ?QuantumLevel $level,
        public ?DateTimeImmutable $deadline,
        public bool $levelKnown,
        public ?string $basis,
    ) {
    }

    public function family(): CryptoFamily
    {
        return $this->classification->family;
    }

    public function needsMigration(): bool
    {
        return $this->classification->family->needsMigration();
    }
}
