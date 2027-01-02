<?php

declare(strict_types=1);

namespace App\Service\Crypto;

/**
 * @param string|null $nist US benchmark for the method (`immediate`, `small_curve`, `standard`) or null where the
 *                          NIST/US sources read do not name it
 * @param string|null $hint `protocol` when the text names a protocol or certificate but no method
 */
final readonly class CryptoClassification
{
    public function __construct(
        public CryptoFamily $family,
        public CryptoUse $use = CryptoUse::None,
        public ?string $nist = null,
        public ?string $hint = null,
    ) {
    }
}
