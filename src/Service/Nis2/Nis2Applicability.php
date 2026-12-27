<?php

declare(strict_types=1);

namespace App\Service\Nis2;

/**
 * Result of {@see Nis2ApplicabilityAssessor}: the proposed category (Tenant::NIS2_* or
 * "undetermined"), the reasons as [translation key, citation] pairs and, when
 * undetermined, which inputs are missing.
 */
final readonly class Nis2Applicability
{
    /**
     * @param list<array{0: string, 1: string}> $reasons
     * @param list<string>                      $missing
     */
    public function __construct(
        public string $category,
        public array $reasons,
        public array $missing,
    ) {
    }

    public function isDetermined(): bool
    {
        return $this->category !== Nis2ApplicabilityAssessor::UNDETERMINED;
    }
}
