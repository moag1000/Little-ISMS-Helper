<?php

declare(strict_types=1);

namespace App\Service\Kritis;

/**
 * Outcome of the threshold check of one plant category. A proposal for a person to confirm, never a finding.
 */
final readonly class KritisThresholdResult
{
    public const string REACHED = 'reached';
    public const string NOT_REACHED = 'not_reached';
    public const string OPEN = 'open';

    /**
     * @param list<int> $hits    indexes of the criteria whose threshold is reached
     * @param list<int> $missing indexes of the criteria without a value
     */
    public function __construct(
        public string $status,
        public array $hits,
        public array $missing,
        public string $citation,
    ) {
    }
}
