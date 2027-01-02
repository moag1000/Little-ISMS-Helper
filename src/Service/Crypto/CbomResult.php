<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Service\Register\RegisterProposal;

/** What a CBOM contained for the crypto inventory: the proposals how many components were not cryptographic assets, and how many methods were written into the certificate, key or protocol that names them. */
final readonly class CbomResult
{
    /** @param list<RegisterProposal> $proposals */
    public function __construct(
        public array $proposals,
        public int $skipped,
        public int $merged = 0,
    ) {
    }
}
