<?php

declare(strict_types=1);

namespace App\Tests\Service\Library;

use App\Entity\ComplianceFramework;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Service\Library\VdaIsaImporter;
use App\Service\Tisax\TisaxCatalogueProvider;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Unit tests for VdaIsaImporter.
 *
 * Since the consolidation, the canonical TISAX catalogue is owned by
 * TisaxCatalogueProvider (single importer). For a TISAX YAML, VdaIsaImporter
 * delegates to that provider; for any other library YAML it keeps the generic
 * kontrollen seeding path. isSkeletonOnly() still advertises that ENX-licensed
 * full text must come via BYO upload (requiresUpload=true).
 */
final class VdaIsaSkeletonImportTest extends TestCase
{
    private EntityManagerInterface&Stub $entityManager;
    private ComplianceFrameworkRepository&Stub $frameworkRepository;
    private ComplianceRequirementRepository&Stub $requirementRepository;
    private TisaxCatalogueProvider&Stub $catalogueProvider;

    protected function setUp(): void
    {
        $this->entityManager = $this->createStub(EntityManagerInterface::class);
        $this->frameworkRepository = $this->createStub(ComplianceFrameworkRepository::class);
        $this->requirementRepository = $this->createStub(ComplianceRequirementRepository::class);
        $this->catalogueProvider = $this->createStub(TisaxCatalogueProvider::class);
    }

    private function makeImporter(string $dir): VdaIsaImporter
    {
        // The provider owns catalogue fixture paths (it serves both the ISA 6
        // and the ISA 2027 catalogue), so the temp fixture is announced through
        // it rather than through a project dir on the importer.
        $this->catalogueProvider->method('fixturePath')
            ->willReturn($dir . '/fixtures/library/frameworks/vda-isa-tisax-v6.yaml');

        return new VdaIsaImporter(
            $this->entityManager,
            $this->frameworkRepository,
            $this->requirementRepository,
            $this->catalogueProvider,
        );
    }

    private function writeFixture(string $dir, string $yaml): void
    {
        $target = $dir . '/fixtures/library/frameworks';
        mkdir($target, 0777, true);
        file_put_contents($target . '/vda-isa-tisax-v6.yaml', $yaml);
    }

    private static function tisaxYaml(): string
    {
        // Uses canonical code 'TISAX' (§4.1 consolidation, 2026-06-01).
        return <<<YAML
metadata:
  code: TISAX
  name: TISAX (VDA-ISA 6.0)
  version: "6.0"
  body: VDA / ENX Association
  requiresUpload: true
  legalNote: ENX-licensed full text not redistributed.
requirements:
  - controlId: '1.1.1'
    title: 'VDA-ISA 1.1.1'
    category: 'information_security'
    section: '1.1'
YAML;
    }

    private static function fullYaml(): string
    {
        return <<<YAML
metadata:
  code: TISAX-TEST
  name: TISAX Test
  version: "1.0"
  body: Test Body
kontrollen:
  - id: ISA-1.1.1
    title: Test Control
    description: Test description
    kapitel: '1'
    minReifegradFuerBasis: 3
YAML;
    }

    #[Test]
    public function tisaxYamlDelegatesToCatalogueProviderAndSeedsNumbers(): void
    {
        $tmpDir = sys_get_temp_dir() . '/tisax_skel_' . uniqid();
        $this->writeFixture($tmpDir, self::tisaxYaml());

        // Framework not yet present → frameworks_created path.
        $frameworkRepository = $this->createMock(ComplianceFrameworkRepository::class);
        $frameworkRepository->expects($this->once())->method('findOneBy')->willReturn(null);
        $this->frameworkRepository = $frameworkRepository;
        // The single importer is the provider; VdaIsaImporter must delegate to it.
        $catalogueProvider = $this->createMock(TisaxCatalogueProvider::class);
        $this->catalogueProvider = $catalogueProvider;
        $catalogueProvider->expects($this->once())
            ->method('loadCatalogue')
            ->with(true)
            ->willReturn([
                'framework' => $this->createStub(ComplianceFramework::class),
                'created' => 80,
                'updated' => 0,
                'skipped' => 0,
                'total' => 80,
            ]);

        $stats = $this->makeImporter($tmpDir)->importDefault();

        $this->assertSame(80, $stats['requirements_created']);
        $this->assertSame(1, $stats['frameworks_created']);
        $this->assertEmpty($stats['errors']);
    }

    #[Test]
    public function isSkeletonOnlyReturnsTrueForTisaxFixture(): void
    {
        // requiresUpload=true → BYO upload still required for ENX full text.
        $tmpDir = sys_get_temp_dir() . '/tisax_skel_' . uniqid();
        $this->writeFixture($tmpDir, self::tisaxYaml());
        $this->assertTrue($this->makeImporter($tmpDir)->isSkeletonOnly());
    }

    #[Test]
    public function isSkeletonOnlyReturnsFalseForFullFixture(): void
    {
        $tmpDir = sys_get_temp_dir() . '/tisax_full_' . uniqid();
        $this->writeFixture($tmpDir, self::fullYaml());
        $this->assertFalse($this->makeImporter($tmpDir)->isSkeletonOnly());
    }

    #[Test]
    public function nonTisaxYamlStillSeedsViaGenericPath(): void
    {
        // code TISAX-TEST (not the canonical TISAX) → generic kontrollen path,
        // provider is NOT consulted.
        $tmpDir = sys_get_temp_dir() . '/tisax_full_' . uniqid();
        $this->writeFixture($tmpDir, self::fullYaml());

        $this->frameworkRepository->method('findOneBy')->willReturn(null);
        $this->requirementRepository->method('findOneBy')->willReturn(null);
        $catalogueProvider = $this->createMock(TisaxCatalogueProvider::class);
        $this->catalogueProvider = $catalogueProvider;
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $this->entityManager = $entityManager;
        $catalogueProvider->expects($this->never())->method('loadCatalogue');
        $entityManager->expects($this->atLeastOnce())->method('persist');
        $entityManager->expects($this->once())->method('flush');

        $stats = $this->makeImporter($tmpDir)->importDefault();

        $this->assertFalse($stats['skeleton_only']);
        $this->assertGreaterThan(0, $stats['requirements_created']);
    }
}
