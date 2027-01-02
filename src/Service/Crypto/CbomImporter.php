<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RegisterType;
use App\Repository\IsmsRegisterEntryRepository;
use App\Service\Register\RegisterProposalAdopter;

/**
 * Writes the cryptographic assets of a CBOM into the crypto inventory. Reading is {@see CbomReader}, writing is the
 * one proposal write path ({@see RegisterProposalAdopter}, audit-logged per entry); this class only leaves out what the
 * inventory already holds, recognised by the origin of the component, so a file uploaded twice adds nothing.
 */
final class CbomImporter
{
    public function __construct(
        private readonly CbomReader $reader,
        private readonly RegisterProposalAdopter $adopter,
        private readonly IsmsRegisterEntryRepository $entries,
    ) {
    }

    /**
     * @return array{created: int, known: int, skipped: int, merged: int}
     *
     * @throws CbomException
     */
    public function import(Tenant $tenant, ?User $by, string $json, string $fileName = ''): array
    {
        $result = $this->reader->read($json, $fileName);
        // archived entries count as known too: an archived asset was decided on, it does not come back by upload
        $known = array_flip($this->entries->origins($tenant, RegisterType::CRYPTO_OBJECT));
        $new = array_values(array_filter($result->proposals, static fn ($p): bool => !isset($known[$p->origin])));
        $created = $new === [] ? [] : $this->adopter->adopt($tenant, $new, $by);

        return ['created' => count($created), 'known' => count($result->proposals) - count($new), 'skipped' => $result->skipped, 'merged' => $result->merged];
    }
}
