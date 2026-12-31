<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Entity\Tenant;
use App\Enum\RegisterType;
use App\Repository\IsmsRegisterEntryRepository;

/**
 * How far the crypto inventory says anything about the quantum risk: the counts per family and the earliest
 * deadline. An empty inventory, or one where nothing could be sorted, is its own state (`empty`, `unsorted`) and
 * never reads as "nothing to do".
 */
class CryptoInventorySummary
{
    public function __construct(
        private readonly IsmsRegisterEntryRepository $entries,
        private readonly CryptoMigrationAssessor $assessor,
    ) {
    }

    /**
     * @return array{total: int, classical: int, unknown: int, sorted: int, earliestYear: ?int, state: string}
     */
    public function summarize(Tenant $tenant): array
    {
        $total = $classical = $unknown = 0;
        $earliest = null;
        foreach ($this->entries->findByType($tenant, RegisterType::CRYPTO_OBJECT) as $entry) {
            ++$total;
            $assessment = $this->assessor->assess($entry);
            if ($assessment->family() === CryptoFamily::Unknown) {
                ++$unknown;
            }
            if ($assessment->needsMigration()) {
                ++$classical;
                $year = $assessment->deadline !== null ? (int) $assessment->deadline->format('Y') : null;
                if ($year !== null && ($earliest === null || $year < $earliest)) {
                    $earliest = $year;
                }
            }
        }
        $sorted = $total - $unknown;
        $state = match (true) {
            $total === 0 => 'empty',
            $sorted === 0 => 'unsorted',
            $unknown > 0 => 'partial',
            default => 'complete',
        };

        return ['total' => $total, 'classical' => $classical, 'unknown' => $unknown, 'sorted' => $sorted, 'earliestYear' => $earliest, 'state' => $state];
    }
}
