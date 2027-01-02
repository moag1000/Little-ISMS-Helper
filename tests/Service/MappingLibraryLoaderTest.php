<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use App\Service\MappingLibraryLoader;
use App\Service\MappingQualityScoreService;
use App\Service\MappingValidatorService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

class MappingLibraryLoaderTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/mapping-loader-test-' . uniqid('', true);
        mkdir($this->tmpDir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tmpDir . '/*.yaml') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->tmpDir);
    }

    private function writeYaml(string $name, string $content): string
    {
        $path = $this->tmpDir . '/' . $name;
        file_put_contents($path, $content);
        return $path;
    }

    private function makeLoader(
        bool $validatorOk = true,
        ?ComplianceFramework $sourceFw = null,
        ?ComplianceFramework $targetFw = null,
        ?ComplianceRequirement $sourceReq = null,
        ?ComplianceRequirement $targetReq = null,
        ?ComplianceMapping $existingMapping = null,
        array $validationOverride = [],
    ): MappingLibraryLoader {
        $em = $this->createStub(EntityManagerInterface::class);
        // persist() + flush() sind void — kein willReturn nötig.

        $validator = $this->createStub(MappingValidatorService::class);
        $validator->method('validate')->willReturn($validationOverride + [
            'errors' => $validatorOk ? [] : ['Schema-Error'],
            'warnings' => [],
        ]);
        $validator->method('resolveFramework')->willReturnCallback(
            static fn (string $code): ?ComplianceFramework => match ($code) {
                'ISO27001' => $sourceFw,
                'NIS2' => $targetFw,
                default => null,
            }
        );
        // The loader resolves pair IDs through the validator so both agree on every pair.
        $validator->method('resolveRequirement')->willReturnCallback(
            fn (ComplianceFramework $fw, string $id): ?ComplianceRequirement => match ($id) {
                'A.5.7' => $sourceReq,
                '21.2.f' => $targetReq,
                default => null,
            }
        );

        $mqs = $this->createStub(MappingQualityScoreService::class);
        $mqs->method('compute')->willReturn(['mqs' => 80, 'breakdown' => []]);

        $fwRepo = $this->createStub(ComplianceFrameworkRepository::class);
        $fwRepo->method('findOneBy')->willReturnCallback(
            function (array $criteria) use ($sourceFw, $targetFw): ?ComplianceFramework {
                $code = $criteria['code'] ?? $criteria['name'] ?? null;
                if ($code === 'ISO27001') {
                    return $sourceFw;
                }
                if ($code === 'NIS2') {
                    return $targetFw;
                }
                return null;
            }
        );


        $mappingRepo = $this->createStub(ComplianceMappingRepository::class);
        $mappingRepo->method('findOneBy')->willReturn($existingMapping);

        return new MappingLibraryLoader(
            $em,
            $validator,
            $mqs,
            $fwRepo,
            $mappingRepo,
            $this->tmpDir,
        );
    }

    private function validYaml(): string
    {
        return <<<YAML
schema_version: '1.1'
library:
  type: mapping
  id: 'test_v1.0'
  source_framework: 'ISO27001'
  target_framework: 'NIS2'
  version: 1
  effective_from: '2024-09-01'
  provenance:
    primary_source: 'Test'
  methodology:
    type: 'text_comparison_with_expert_review'
    description: 'Test methodology'
  lifecycle:
    state: 'published'
mappings:
  - source: 'A.5.7'
    target: '21.2.f'
    relationship: 'equivalent'
    confidence: 'high'
    rationale: 'Test rationale'
YAML;
    }

    #[Test]
    public function testFileNotReadableReturnsError(): void
    {
        $loader = $this->makeLoader();
        $result = $loader->load('/nonexistent/path/file.yaml');

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['errors']);
        $this->assertStringContainsString('not readable', $result['errors'][0]);
    }

    #[Test]
    public function testInvalidYamlReturnsParseError(): void
    {
        $path = $this->writeYaml('broken.yaml', "schema_version: '1.1'\nbroken:\n  - [unclosed");
        $loader = $this->makeLoader();
        $result = $loader->load($path);

        $this->assertFalse($result['success']);
        $this->assertNotEmpty($result['errors']);
    }

    #[Test]
    public function testValidationErrorsBlockImport(): void
    {
        $path = $this->writeYaml('invalid.yaml', $this->validYaml());
        $loader = $this->makeLoader(validatorOk: false);
        $result = $loader->load($path);

        $this->assertFalse($result['success']);
        $this->assertContains('Schema-Error', $result['errors']);
        $this->assertSame(0, $result['imported']);
    }

    #[Test]
    public function testLibraryWithUnloadedFrameworkIsSkippedNotFailed(): void
    {
        $path = $this->writeYaml('unloaded.yaml', $this->validYaml());
        $loader = $this->makeLoader(validationOverride: [
            'errors' => ["Target framework 'NIS2' not found in DB. Load it first."],
            'missing_frameworks' => ['NIS2'],
        ]);
        $result = $loader->load($path);

        $this->assertTrue($result['success']);
        $this->assertSame([], $result['errors']);
        $this->assertSame(0, $result['imported']);
        $this->assertSame(1, $result['skipped']);
        $this->assertStringContainsString('framework not loaded', implode(' ', $result['warnings']));
    }

    #[Test]
    public function testSchemaErrorBesideMissingFrameworkStillFails(): void
    {
        $path = $this->writeYaml('mixed.yaml', $this->validYaml());
        $loader = $this->makeLoader(validationOverride: [
            'errors' => ["Target framework 'NIS2' not found in DB. Load it first.", 'mappings[0] not an array.'],
            'missing_frameworks' => ['NIS2'],
        ]);

        $this->assertFalse($loader->load($path)['success']);
    }

    #[Test]
    public function testNewMappingIsImported(): void
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        $sourceReq = (new ComplianceRequirement())->setRequirementId('A.5.7');
        $targetReq = (new ComplianceRequirement())->setRequirementId('21.2.f');

        $path = $this->writeYaml('valid.yaml', $this->validYaml());
        $loader = $this->makeLoader(
            sourceFw: $sourceFw,
            targetFw: $targetFw,
            sourceReq: $sourceReq,
            targetReq: $targetReq,
        );
        $result = $loader->load($path);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['imported']);
        $this->assertSame(0, $result['updated']);
    }

    #[Test]
    public function testExistingMappingIsUpdated(): void
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        $sourceReq = (new ComplianceRequirement())->setRequirementId('A.5.7');
        $targetReq = (new ComplianceRequirement())->setRequirementId('21.2.f');
        $existingMapping = new ComplianceMapping();
        $existingMapping->setSourceRequirement($sourceReq);
        $existingMapping->setTargetRequirement($targetReq);

        $path = $this->writeYaml('valid.yaml', $this->validYaml());
        $loader = $this->makeLoader(
            sourceFw: $sourceFw,
            targetFw: $targetFw,
            sourceReq: $sourceReq,
            targetReq: $targetReq,
            existingMapping: $existingMapping,
        );
        $result = $loader->load($path);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['imported']);
        $this->assertSame(1, $result['updated']);
        // Lifecycle aus YAML übernommen
        $this->assertSame('published', $existingMapping->getLifecycleState());
        // Provenance aus YAML übernommen
        $this->assertSame('Test', $existingMapping->getProvenanceSource());
    }

    /**
     * @return array{0: ComplianceMapping, 1: MappingLibraryLoader}
     */
    private function loaderWithRowOf(string $relationship, int $percentage, callable $touch): array
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        $sourceReq = (new ComplianceRequirement())->setRequirementId('A.5.7');
        $targetReq = (new ComplianceRequirement())->setRequirementId('21.2.f');
        $row = new ComplianceMapping();
        $row->setSourceRequirement($sourceReq)->setTargetRequirement($targetReq);
        $row->setRelationship($relationship);
        $row->setMappingPercentage($percentage);
        $touch($row);

        return [$row, $this->makeLoader(
            sourceFw: $sourceFw,
            targetFw: $targetFw,
            sourceReq: $sourceReq,
            targetReq: $targetReq,
            existingMapping: $row,
        )];
    }

    #[Test]
    public function correctedRelationshipReachesThePercentageOfAnUntouchedRow(): void
    {
        // Library now says `equivalent`; the row was loaded as `subset` (70 %) before.
        [$row, $loader] = $this->loaderWithRowOf('subset', 70, static fn () => null);
        $yaml = str_replace("relationship: 'equivalent'", "relationship: 'equivalent'", $this->validYaml());
        $this->assertTrue($loader->load($this->writeYaml('a.yaml', $yaml))['success']);
        $this->assertSame('equivalent', $row->getRelationship());
        $this->assertSame(100, $row->getMappingPercentage());

        // And the other way round, the case of the C5:2026 correction: equivalent (100 %) becomes subset (70 %).
        [$row, $loader] = $this->loaderWithRowOf('equivalent', 100, static fn () => null);
        $yaml = str_replace("relationship: 'equivalent'", "relationship: 'subset'", $this->validYaml());
        $this->assertTrue($loader->load($this->writeYaml('b.yaml', $yaml))['success']);
        $this->assertSame('subset', $row->getRelationship());
        $this->assertSame(70, $row->getMappingPercentage());
    }

    #[Test]
    public function correctedRelationshipNeverOverwritesAHandEditedPercentage(): void
    {
        $yaml = str_replace("relationship: 'equivalent'", "relationship: 'subset'", $this->validYaml());
        $touches = [
            'manual percentage' => static fn (ComplianceMapping $m) => $m->setManualPercentage(90)->setMappingPercentage(90),
            'review note' => static fn (ComplianceMapping $m) => $m->setReviewNotes('Vom Auditor bestätigt'),
            'reviewer' => static fn (ComplianceMapping $m) => $m->setReviewedBy('isb@example.test'),
        ];
        foreach ($touches as $label => $touch) {
            [$row, $loader] = $this->loaderWithRowOf('equivalent', 100, $touch);
            $keep = $row->getMappingPercentage();
            $this->assertTrue($loader->load($this->writeYaml(md5($label) . '.yaml', $yaml))['success'], $label);
            $this->assertSame($keep, $row->getMappingPercentage(), $label . ': percentage must survive');
        }
    }

    #[Test]
    public function unchangedRelationshipKeepsThePercentage(): void
    {
        // A percentage set by a panel verdict (not derived from the relationship) stays while the relationship is unchanged.
        [$row, $loader] = $this->loaderWithRowOf('equivalent', 85, static fn () => null);
        $this->assertTrue($loader->load($this->writeYaml('c.yaml', $this->validYaml()))['success']);
        $this->assertSame(85, $row->getMappingPercentage());
    }

    #[Test]
    public function onlyNewLeavesExistingMappingUntouched(): void
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        $sourceReq = (new ComplianceRequirement())->setRequirementId('A.5.7');
        $targetReq = (new ComplianceRequirement())->setRequirementId('21.2.f');
        $existingMapping = new ComplianceMapping();
        $existingMapping->setSourceRequirement($sourceReq);
        $existingMapping->setTargetRequirement($targetReq);
        $existingMapping->setLifecycleState('deprecated');

        $loader = $this->makeLoader(
            sourceFw: $sourceFw,
            targetFw: $targetFw,
            sourceReq: $sourceReq,
            targetReq: $targetReq,
            existingMapping: $existingMapping,
        );
        $result = $loader->load($this->writeYaml('valid.yaml', $this->validYaml()), onlyNew: true);

        $this->assertTrue($result['success']);
        $this->assertSame(0, $result['imported']);
        $this->assertSame(0, $result['updated']);
        // A reviewer's decision on an existing pair survives the update.
        $this->assertSame('deprecated', $existingMapping->getLifecycleState());
    }

    #[Test]
    public function testMissingRequirementsAreSkipped(): void
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        // Keine Requirements bereitgestellt → findOneBy gibt null zurück
        $path = $this->writeYaml('valid.yaml', $this->validYaml());
        $loader = $this->makeLoader(
            sourceFw: $sourceFw,
            targetFw: $targetFw,
            sourceReq: null,
            targetReq: null,
        );
        $result = $loader->load($path);

        $this->assertTrue($result['success']);
        $this->assertSame(1, $result['skipped']);
        $this->assertSame(0, $result['imported']);
    }

    #[Test]
    public function testRelationshipTranslatesToMappingPercentage(): void
    {
        $sourceFw = (new ComplianceFramework())->setCode('ISO27001');
        $targetFw = (new ComplianceFramework())->setCode('NIS2');
        $sourceReq = (new ComplianceRequirement())->setRequirementId('A.5.7');
        $targetReq = (new ComplianceRequirement())->setRequirementId('21.2.f');

        // Equivalent → 100
        $yaml = str_replace("'equivalent'", "'equivalent'", $this->validYaml());
        $path = $this->writeYaml('eq.yaml', $yaml);

        $persisted = [];
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(static function ($e) use (&$persisted): void {
            $persisted[] = $e;
        });
        // flush() ist void — kein willReturn nötig.

        $validator = $this->createStub(MappingValidatorService::class);
        $validator->method('validate')->willReturn(['errors' => [], 'warnings' => []]);
        $validator->method('resolveFramework')->willReturnCallback(
            fn (string $code) => match ($code) {
                'ISO27001' => $sourceFw, 'NIS2' => $targetFw, default => null
            },
        );
        $validator->method('resolveRequirement')->willReturnCallback(
            fn (ComplianceFramework $fw, string $id) => match ($id) {
                'A.5.7' => $sourceReq, '21.2.f' => $targetReq, default => null
            },
        );

        $mqs = $this->createStub(MappingQualityScoreService::class);
        $mqs->method('compute')->willReturn(['mqs' => 80, 'breakdown' => []]);

        $fwRepo = $this->createStub(ComplianceFrameworkRepository::class);
        $fwRepo->method('findOneBy')->willReturnCallback(
            fn (array $c) => match ($c['code'] ?? null) {
                'ISO27001' => $sourceFw, 'NIS2' => $targetFw, default => null
            },
        );


        $mappingRepo = $this->createStub(ComplianceMappingRepository::class);
        $mappingRepo->method('findOneBy')->willReturn(null);

        $loader = new MappingLibraryLoader($em, $validator, $mqs, $fwRepo, $mappingRepo, $this->tmpDir);
        $loader->load($path);

        $mappings = array_filter($persisted, static fn ($e) => $e instanceof ComplianceMapping);
        $this->assertNotEmpty($mappings);
        $first = array_values($mappings)[0];
        $this->assertSame(100, $first->getMappingPercentage(), 'equivalent should translate to 100%');
    }
}
