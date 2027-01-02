<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Service\Register\RegisterProposal;

/** What a CBOM contained for the crypto inventory: the proposals and how many components were not cryptographic assets. */
final readonly class CbomResult
{
    /** @param list<RegisterProposal> $proposals */
    public function __construct(
        public array $proposals,
        public int $skipped,
    ) {
    }
}
