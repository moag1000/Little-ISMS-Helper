<?php

declare(strict_types=1);

namespace App\Tests\Service\Export;

use App\Entity\Control;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Repository\AssetRepository;
use App\Repository\AuditFindingRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\ControlRepository;
use App\Repository\DocumentRepository;
use App\Repository\IncidentRepository;
use App\Repository\RiskRepository;
use App\Repository\SupplierRepository;
use App\Service\AuditLogger;
use App\Service\Export\EntityListExporter;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Rows of the filtered export must be built from methods the entities really have
 * (an export of a non-empty risk or control list used to call missing methods).
 */
final class EntityListExporterRowsTest extends TestCase
{
    private function exporter(RiskRepository $risks, ControlRepository $controls): EntityListExporter
    {
        return new EntityListExporter(
            $this->createMock(AssetRepository::class),
            $risks,
            $this->createMock(SupplierRepository::class),
            $controls,
            $this->createMock(BusinessProcessRepository::class),
            $this->createMock(DocumentRepository::class),
            $this->createMock(IncidentRepository::class),
            $this->createMock(AuditFindingRepository::class),
            $this->createMock(AuditLogger::class),
            $this->createMock(TranslatorInterface::class),
        );
    }

    public function testRiskRowsAreBuilt(): void
    {
        $risk = (new Risk())->setTitle('R1')->setProbability(3)->setImpact(4);
        $risks = $this->createMock(RiskRepository::class);
        $risks->method('findByTenant')->willReturn([$risk]);

        $rows = $this->exporter($risks, $this->createMock(ControlRepository::class))
            ->exportFiltered('risk', [], new Tenant(), 'json');

        self::assertIsArray($rows);
        self::assertSame(3, $rows[0]['likelihood']);
        self::assertSame($risk->getInherentRiskLevel(), $rows[0]['inherentScore']);
    }

    public function testControlRowsAreBuilt(): void
    {
        $control = (new Control())->setName('C1');
        $controls = $this->createMock(ControlRepository::class);
        $controls->method('findByTenant')->willReturn([$control]);

        $rows = $this->exporter($this->createMock(RiskRepository::class), $controls)
            ->exportFiltered('control', [], new Tenant(), 'json');

        self::assertIsArray($rows);
        self::assertSame('C1', $rows[0]['name']);
    }
}
