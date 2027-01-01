<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Entity\Asset;
use App\Entity\IsmsRegisterEntry;
use App\Enum\RegisterType;
use Doctrine\ORM\EntityManagerInterface;
use DateTimeImmutable;
use Symfony\Component\Clock\Clock;

/**
 * The one place that answers "by when must this crypto object move to quantum-safe methods?" (BSI as benchmark).
 *
 * Inputs are data the organisation keeps anyway: the method text of the entry, the confidentiality of the linked
 * assets and the entered migration priority. Nothing is asked again.
 *
 * Deadlines (Ausgabestand):
 *  - BSI TR-02102-1 Version 2026-01, 2.1: classical key agreement alone only recommended until end of 2031; very
 *    high protection need until end of 2030. Classical signatures expected recommended until end of 2035 (2.1, 5.3.4).
 *  - BSI/BMI/BMDS guideline "Umstellung auf PQC" of 11.09.2026, section 3: high risk until end of 2030, medium
 *    risk until end of 2035. Section 4.5 names three factors for the level; this tool uses the damage factor
 *    (confidentiality of the assets) and the entered priority, the effort factor stays with the person.
 * These are recommendations and benchmarks, not law; the deadline is the date to plan against.
 */
class CryptoMigrationAssessor
{
    /** Retention of ten years or more counts as long-term confidentiality (own decision, see the register help). */
    public const int LONG_RETENTION_DAYS = 3650;

    public function __construct(
        private readonly CryptoAlgorithmCatalogue $catalogue,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function assess(IsmsRegisterEntry $entry): CryptoAssessment
    {
        // only the crypto inventory is assessed: another register's text says nothing about cryptography
        if ($entry->getType() !== RegisterType::CRYPTO_OBJECT) {
            return new CryptoAssessment(new CryptoClassification(CryptoFamily::Unknown), null, null, true, null);
        }
        $classification = $this->catalogue->classify($entry->getReference());
        if (!$classification->family->needsMigration()) {
            return new CryptoAssessment($classification, null, null, true, null);
        }

        // broken or withdrawn methods do not wait for a quantum deadline: due today, whatever the protection need
        if ($classification->family === CryptoFamily::Obsolete) {
            return new CryptoAssessment($classification, null, Clock::get()->now(), true, null);
        }

        [$level, $basis] = $this->level($entry);

        return new CryptoAssessment($classification, $level, self::deadline($classification->use, $level), $level !== null, $basis);
    }

    /**
     * Pure rule: level and use decide the date. Without a level the latest date of the use applies.
     */
    public static function deadline(CryptoUse $use, ?QuantumLevel $level): DateTimeImmutable
    {
        $year = match ($use) {
            CryptoUse::Signature => $level === QuantumLevel::High ? 2030 : 2035,
            // key agreement (and the unspecific "both"): 2031 at the latest whatever the level
            default => $level === QuantumLevel::High ? 2030 : 2031,
        };

        return new DateTimeImmutable($year . '-12-31');
    }

    /** @param list<Asset> $assets */
    private static function longestRetentionDays(array $assets): int
    {
        $longest = 0;
        foreach ($assets as $asset) {
            foreach ($asset->getProcessingActivities() as $activity) {
                $longest = max($longest, (int) $activity->getRetentionPeriodDays());
            }
        }

        return $longest;
    }

    /** @return array{0: ?QuantumLevel, 1: ?string} */
    private function level(IsmsRegisterEntry $entry): array
    {
        // the entered priority is an explicit decision and wins over what the assets suggest
        $entered = QuantumLevel::fromScale($entry->getRating());
        if ($entered !== null) {
            return [$entered, 'priority'];
        }

        $ids = $entry->linkedIds('asset');
        if ($ids === [] || $entry->getTenant() === null) {
            return [null, null];
        }
        $values = [];
        /** @var list<Asset> $assets */
        $assets = $this->entityManager->getRepository(Asset::class)->findBy(['id' => $ids, 'tenant' => $entry->getTenant()]);
        foreach ($assets as $asset) {
            if ($asset->getConfidentialityValue() !== null) {
                $values[] = $asset->getConfidentialityValue();
            }
        }

        if ($values === []) {
            return [null, null];
        }
        $level = QuantumLevel::fromScale(max($values));
        // "store now, decrypt later": medium protection need plus data kept for ten years or more is high risk,
        // the retention period of the processing activities of the linked assets is data the organisation keeps anyway
        if ($level === QuantumLevel::Medium && self::longestRetentionDays($assets) >= self::LONG_RETENTION_DAYS) {
            return [QuantumLevel::High, 'retention'];
        }

        return [$level, 'asset'];
    }
}
