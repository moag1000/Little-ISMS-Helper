<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use App\Service\Compliance\DerivedMappingLibraryRefresh;
use App\Service\MappingLibraryLoader;
use App\Service\MappingQualityScoreService;
use App\Service\MappingValidatorService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DerivedMappingLibraryRefreshTest extends TestCase
{
    private const ROOT = __DIR__ . '/../../..';

    /** @return list<string> ids of the libraries the refresh handed to the loader */
    private function refreshWith(int $rowsPerLibrary): array
    {
        $read = [];
        // The loader is final: a real one whose validator records each library and stops the import.
        $validator = $this->createStub(MappingValidatorService::class);
        $validator->method('validate')->willReturnCallback(static function (array $payload) use (&$read): array {
            $read[] = (string) ($payload['library']['id'] ?? '');

            return ['errors' => ['stop'], 'warnings' => []];
        });
        $loader = new MappingLibraryLoader(
            $this->createStub(EntityManagerInterface::class),
            $validator,
            $this->createStub(MappingQualityScoreService::class),
            $this->createStub(ComplianceFrameworkRepository::class),
            $this->createStub(ComplianceMappingRepository::class),
            self::ROOT,
        );
        $repo = $this->createStub(ComplianceMappingRepository::class);
        $repo->method('count')->willReturn($rowsPerLibrary);
        (new DerivedMappingLibraryRefresh($loader, $repo, self::ROOT))->refresh();

        return $read;
    }

    #[Test]
    public function correctedLibrariesAreReadWhereTheInstanceHoldsTheirRows(): void
    {
        $read = $this->refreshWith(5);
        foreach (['bsi-c5-2026_to_nis2-art21_v1.0', 'nis2-art21_to_bsi-c5-2026_v1.0', 'nis2-art21_to_bsi-it-grundschutz_v1.0', 'bsi-it-grundschutz_to_nis2-art21_v1.0'] as $id) {
            self::assertContains($id, $read);
        }
    }

    #[Test]
    public function correctedLibrariesAreNotImportedWhereTheInstanceNeverLoadedThem(): void
    {
        $read = $this->refreshWith(0);
        self::assertNotContains('bsi-c5-2026_to_nis2-art21_v1.0', $read);
        self::assertNotContains('bsi-it-grundschutz_to_nis2-art21_v1.0', $read);
    }
}
