<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\IsmsRegisterEntry;
use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoFamily;
use App\Service\Crypto\CryptoMigrationAssessor;
use App\Service\Crypto\CryptoUse;
use Twig\Attribute\AsTwigFunction;

/**
 * The post-quantum view of a crypto inventory entry for the register pages: `crypto_assessment(entry)` and the
 * examples for the help text. Reads {@see CryptoMigrationAssessor}; nothing here decides anything itself.
 */
final class CryptoAssessmentExtension
{
    /** @var array<int, array{family: string, level: ?string, year: ?int, levelKnown: bool, basis: ?string, nist: ?string, useBoth: bool, migrate: bool, tone: string, hint: ?string}> */
    private array $memo = [];

    public function __construct(
        private readonly CryptoMigrationAssessor $assessor,
        private readonly CryptoAlgorithmCatalogue $catalogue,
    ) {
    }

    /**
     * @return array{family: string, level: ?string, year: ?int, levelKnown: bool, basis: ?string, nist: ?string, useBoth: bool, migrate: bool, tone: string, hint: ?string}
     */
    #[AsTwigFunction('crypto_assessment')]
    public function assessment(IsmsRegisterEntry $entry): array
    {
        $key = (int) $entry->getId();
        if ($key !== 0 && isset($this->memo[$key])) {
            return $this->memo[$key];
        }
        $assessment = $this->assessor->assess($entry);
        $result = [
            'family' => $assessment->family()->value,
            'level' => $assessment->level?->value,
            'year' => $assessment->deadline !== null ? (int) $assessment->deadline->format('Y') : null,
            'levelKnown' => $assessment->levelKnown,
            'basis' => $assessment->basis,
            'nist' => $assessment->classification->nist,
            'useBoth' => $assessment->classification->use === CryptoUse::Both,
            'migrate' => $assessment->needsMigration(),
            'hint' => $assessment->classification->hint,
            'tone' => match ($assessment->family()) {
                CryptoFamily::Obsolete => 'danger',
                CryptoFamily::Classical => 'warning',
                CryptoFamily::Unknown => 'neutral',
                default => 'success',
            },
        ];

        return $key !== 0 ? $this->memo[$key] = $result : $result;
    }

    /** The family of a method name as the inventory reads it (`classical`, `hybrid`, …), for pages that list methods. */
    #[AsTwigFunction('crypto_family_of')]
    public function familyOf(string $name): string
    {
        return $this->catalogue->classify($name)->family->value;
    }

    /** @return array<string, list<string>> */
    #[AsTwigFunction('crypto_examples')]
    public function examples(): array
    {
        return CryptoAlgorithmCatalogue::examples();
    }
}
