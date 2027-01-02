<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Yaml\Yaml;

/**
 * Lädt YAML-Library-Files aus fixtures/library/mappings/*.yaml in die DB.
 * Validiert vor Import via MappingValidatorService und berechnet MQS-Score
 * nach erfolgreicher Persistierung.
 */
final class MappingLibraryLoader
{
    private const CENTRAL_REVIEW = 'Zentrale Prüfung (Bibliothek)';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MappingValidatorService $validator,
        private readonly MappingQualityScoreService $mqsService,
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly ComplianceMappingRepository $mappingRepository,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Lädt eine YAML-Datei und persistiert die Mappings.
     *
     * @return array{success: bool, errors: list<string>, warnings: list<string>, imported: int, updated: int, skipped: int}
     */
    /**
     * List YAML library files (under fixtures/library/mappings/) whose
     * `library.target_framework` matches the given target code. Returns
     * absolute paths sorted alphabetically.
     *
     * @return list<array{path: string, source_framework: string, source_framework_name: string|null, mapping_count: int}>
     */
    public function discoverFixturesForTarget(string $targetFrameworkCode): array
    {
        $dir = $this->projectDir . '/fixtures/library/mappings';
        if (!is_dir($dir)) {
            return [];
        }

        $matches = [];
        foreach (glob($dir . '/*.yaml') ?: [] as $absPath) {
            try {
                $payload = Yaml::parseFile($absPath);
            } catch (\Symfony\Component\Yaml\Exception\ParseException) {
                continue;
            }
            $library = $payload['library'] ?? null;
            if (!is_array($library)) {
                continue;
            }
            if (($library['target_framework'] ?? null) !== $targetFrameworkCode) {
                continue;
            }
            // Skip deprecated mappings — they are provenance-only and must not
            // appear in the UI's "import from library" list.
            if (($library['lifecycle']['state'] ?? null) === 'deprecated') {
                continue;
            }

            $sourceCode = (string) ($library['source_framework'] ?? '');
            if ($sourceCode === '') {
                continue;
            }

            $sourceFw = $this->frameworkRepository->findOneBy(['code' => $sourceCode]);
            $matches[] = [
                'path' => $absPath,
                'source_framework' => $sourceCode,
                'source_framework_name' => $sourceFw?->getName(),
                'mapping_count' => is_array($payload['mappings'] ?? null) ? count($payload['mappings']) : 0,
            ];
        }

        usort($matches, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

        return $matches;
    }

    /** A row counts as worked on by hand: manual percentage, review note, or a reviewer other than the central review. */
    private function isHandEdited(ComplianceMapping $mapping): bool
    {
        return $mapping->getManualPercentage() !== null
            || trim((string) $mapping->getReviewNotes()) !== ''
            || ($mapping->getReviewedBy() !== null && $mapping->getReviewedBy() !== self::CENTRAL_REVIEW);
    }

    /**
     * @param bool $onlyNew add pairs the database does not hold yet and leave
     *                      existing ones untouched (their review state stays)
     *
     * @return array{success: bool, errors: list<string>, warnings: list<string>, imported: int, updated: int, skipped: int}
     */
    public function load(string $yamlPath, bool $onlyNew = false): array
    {
        $absPath = str_starts_with($yamlPath, '/') ? $yamlPath : $this->projectDir . '/' . $yamlPath;
        if (!is_readable($absPath)) {
            return $this->result(false, ["File not readable: {$absPath}"]);
        }

        try {
            $payload = Yaml::parseFile($absPath);
        } catch (\Throwable $e) {
            return $this->result(false, ["YAML parse error: " . $e->getMessage()]);
        }

        $validation = $this->validator->validate($payload);
        // A library whose framework simply is not loaded has nothing to fix in the
        // file: skip it with a warning instead of failing the whole library import.
        $missing = $validation['missing_frameworks'] ?? [];
        if ($missing !== [] && count($validation['errors']) === count($missing)) {
            $entryCount = is_array($payload['mappings'] ?? null) ? count($payload['mappings']) : 0;

            return [
                'success' => true,
                'errors' => [],
                'warnings' => array_merge($validation['warnings'], [
                    sprintf('Skipped: framework not loaded (%s).', implode(', ', $missing)),
                ]),
                'imported' => 0, 'updated' => 0, 'skipped' => $entryCount,
            ];
        }
        if (!empty($validation['errors'])) {
            return [
                'success' => false,
                'errors' => $validation['errors'],
                'warnings' => $validation['warnings'],
                'imported' => 0, 'updated' => 0, 'skipped' => 0,
            ];
        }

        $library = $payload['library'];
        // Fixtures may write a plural `targets: [...]` list instead of a single
        // `target:` — expand those to one entry per pair before importing.
        $entries = MappingValidatorService::expandEntries($payload['mappings'] ?? []);

        $sourceFw = $this->validator->resolveFramework((string) $library['source_framework']);
        $targetFw = $this->validator->resolveFramework((string) $library['target_framework']);

        // Prefer explicit provenanceSource sentinel (e.g. 'official_bsi_c5_iso_crosswalk',
        // 'official_iso27701_gdpr_annex', 'lex_specialis_candidate') over the human-readable
        // primary_source string, so trustOf() tier-resolution works correctly.
        $libraryProvenanceSource = $library['provenance']['provenanceSource']
            ?? $library['provenance']['primary_source']
            ?? null;
        $libraryProvenanceUrl = $library['provenance']['primary_source_url'] ?? null;
        $libraryMethodologyType = $library['methodology']['type'] ?? null;
        $libraryMethodologyDesc = $library['methodology']['description'] ?? null;
        $libraryLifecycle = $library['lifecycle']['state'] ?? 'draft';
        $libraryVersion = (int) ($library['version'] ?? 1);
        $libraryEffectiveFrom = !empty($library['effective_from'])
            ? new \DateTimeImmutable($library['effective_from'])
            : new \DateTimeImmutable();
        $libraryEffectiveUntil = !empty($library['effective_until'])
            ? new \DateTimeImmutable($library['effective_until'])
            : null;
        $sourceTag = $library['id'] ?? sprintf('%s_to_%s_v%s', $library['source_framework'], $library['target_framework'], $library['version']);

        $imported = 0;
        $updated = 0;
        $keptPairs = [];
        $totalEntries = count($entries);

        // Entries the validator flagged as unusable are skipped, never fatal for the file.
        $entries = array_values(array_filter(
            $entries,
            static fn (mixed $entry): bool => MappingValidatorService::entryProblem($entry) === null,
        ));
        $skipped = $totalEntries - count($entries);

        foreach ($entries as $entry) {
            $sourceReq = $this->findRequirement($sourceFw, (string) $entry['source']);
            $targetReq = $this->findRequirement($targetFw, (string) ($entry['target'] ?? ''));
            if ($sourceReq === null || $targetReq === null) {
                $skipped++;
                continue;
            }

            // Existierendes Mapping mit gleichem source/target/source-tag finden
            $existing = $this->mappingRepository->findOneBy([
                'sourceRequirement' => $sourceReq,
                'targetRequirement' => $targetReq,
                'source' => $sourceTag,
            ]);
            if ($existing !== null && $onlyNew) {
                continue;
            }
            $mapping = $existing ?? new ComplianceMapping();
            // A corrected relationship in the library must reach the percentage too (the percentage is only
            // derived while it is 0), but never overwrite a value somebody worked on by hand.
            $recomputePercentage = $existing !== null
                && isset($entry['relationship'])
                && $existing->getRelationship() !== null
                && $existing->getRelationship() !== $entry['relationship']
                && !$this->isHandEdited($existing);
            $mapping->setSourceRequirement($sourceReq);
            $mapping->setTargetRequirement($targetReq);
            $mapping->setSource($sourceTag);
            $mapping->setVersion($libraryVersion);
            $mapping->setValidFrom($libraryEffectiveFrom);
            $mapping->setValidUntil($libraryEffectiveUntil);
            $mapping->setLifecycleState($libraryLifecycle);
            $mapping->setProvenanceSource($libraryProvenanceSource);
            $mapping->setProvenanceUrl($libraryProvenanceUrl);
            $mapping->setMethodologyType($libraryMethodologyType);
            $mapping->setMethodologyDescription($libraryMethodologyDesc);

            if (isset($entry['relationship'])) {
                $mapping->setRelationship($entry['relationship']);
            }
            if (isset($entry['confidence'])) {
                $mapping->setConfidence($entry['confidence']);
            }
            if (isset($entry['rationale'])) {
                $mapping->setMappingRationale($entry['rationale']);
            }
            // Central content review (derived pivot pairs): only an explicit entry marker makes a
            // pair count; a marker that disappeared from the library takes it back.
            if (($entry['review_status'] ?? null) === 'approved') {
                if ($mapping->getReviewStatus() !== 'approved') {
                    $mapping->setReviewStatus('approved');
                    $mapping->setReviewedBy(self::CENTRAL_REVIEW);
                    $mapping->setReviewedAt(new \DateTimeImmutable());
                }
            } elseif ($existing !== null && $existing->getReviewedBy() === self::CENTRAL_REVIEW) {
                $mapping->setReviewStatus('unreviewed');
                $mapping->setReviewedBy(null);
                $mapping->setReviewedAt(null);
            }
            if (isset($entry['gap_warning'])) {
                $mapping->setGapWarning($entry['gap_warning']);
            }
            if (isset($entry['audit_evidence_hint'])) {
                $mapping->setAuditEvidenceHint($entry['audit_evidence_hint']);
            }
            // Übersetze relationship → mappingPercentage (für Legacy-Code).
            //
            // Der Aufruf MUSS auch ohne `relationship` erfolgen: setMappingPercentage()
            // leitet den NOT-NULL-Spaltenwert mapping_type ab. Ohne ihn schlägt der
            // gesamte Import einer Library mit "Column 'mapping_type' cannot be null"
            // fehl — das traf jede Fixture, die nur source/target ohne relationship
            // führt (z. B. tisax_to_iso27001-2022, tisax_to_nis2).
            if ($recomputePercentage || $mapping->getMappingPercentage() === 0) {
                $mapping->setMappingPercentage(match ($entry['relationship'] ?? null) {
                    'equivalent' => 100,
                    'subset' => 70,         // source ist Teil von target → bei subset abgedeckt teilweise
                    'superset' => 120,
                    'partial_overlap' => 50,
                    'related' => 30,
                    default => 0,           // unbekannt/fehlend → 0 % ⇒ mapping_type 'weak'
                });
            }

            $mapping->setUpdatedAt(new \DateTimeImmutable());
            $this->entityManager->persist($mapping);

            $keptPairs[] = $sourceReq->getId() . '>' . $targetReq->getId();
            if ($existing) {
                $updated++;
            } else {
                $imported++;
            }
        }

        $this->retireDroppedDerivedPairs(
            $sourceTag,
            $libraryProvenanceSource,
            $keptPairs,
            ($library['provenance']['retire_dropped_pairs'] ?? false) === true,
        );
        $this->entityManager->flush();

        // MQS-Score für jedes geladene Mapping berechnen
        foreach ($entries as $entry) {
            $sourceReq = $this->findRequirement($sourceFw, (string) $entry['source']);
            $targetReq = $this->findRequirement($targetFw, (string) ($entry['target'] ?? ''));
            if ($sourceReq === null || $targetReq === null) {
                continue;
            }
            $mapping = $this->mappingRepository->findOneBy([
                'sourceRequirement' => $sourceReq,
                'targetRequirement' => $targetReq,
                'source' => $sourceTag,
            ]);
            if ($mapping !== null) {
                $this->mqsService->compute($mapping);
            }
        }
        $this->entityManager->flush();

        return [
            'success' => true,
            'errors' => [],
            'warnings' => $validation['warnings'],
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
        ];
    }

    /**
     * A derived pair the review dropped (different topics) leaves the library file; its row
     * from an earlier import must not linger as a hint, so it is retired. Only the derived
     * pivot libraries are pruned, curated libraries keep rows they no longer list, unless the library says
     * `provenance.retire_dropped_pairs: true` (generated from an official source that moves its targets).
     *
     * @param list<string> $keptPairs "sourceId>targetId" of every pair the file still lists
     */
    private function retireDroppedDerivedPairs(string $sourceTag, ?string $provenanceSource, array $keptPairs, bool $retireDropped = false): void
    {
        if ($provenanceSource !== ComplianceMapping::PROVENANCE_DERIVED_PIVOT && !$retireDropped) {
            return;
        }
        $kept = array_flip($keptPairs);
        foreach ($this->mappingRepository->findBy(['source' => $sourceTag], null, 5000) as $row) {
            $key = $row->getSourceRequirement()?->getId() . '>' . $row->getTargetRequirement()?->getId();
            if (!isset($kept[$key]) && $row->getLifecycleState() !== 'deprecated') {
                $row->setLifecycleState('deprecated');
            }
        }
    }

    /**
     * Same ID resolution as the validator ({@see MappingValidatorService::resolveRequirement()}).
     */
    private function findRequirement(?ComplianceFramework $framework, string $identifier): ?ComplianceRequirement
    {
        return $framework === null ? null : $this->validator->resolveRequirement($framework, $identifier);
    }

    /**
     * @param list<string> $errors
     */
    /**
     * @param list<string> $errors
     * @return array{success: bool, errors: list<string>, warnings: list<string>, imported: int, updated: int, skipped: int}
     */
    private function result(bool $success, array $errors): array
    {
        return ['success' => $success, 'errors' => $errors, 'warnings' => [], 'imported' => 0, 'updated' => 0, 'skipped' => 0];
    }
}
