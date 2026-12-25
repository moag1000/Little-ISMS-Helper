<?php

declare(strict_types=1);

namespace App\Tests\Service\Report;

use App\Repository\ControlRepository;
use App\Service\ComplianceWizardService;
use App\Service\Kpi\KpiCatalog;
use App\Service\Report\CertificationReadinessReport;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;

final class CertificationReadinessReportTest extends TestCase
{
    public function testWithoutWizardOrTenantTheReportIsNotReadyNotSilentlyGreen(): void
    {
        $wizard = $this->createStub(ComplianceWizardService::class);
        $wizard->method('isWizardAvailable')->willReturn(false);
        $kpis = $this->createStub(KpiCatalog::class);
        $kpis->method('managementKpis')->willReturn([]);

        $data = (new CertificationReadinessReport(
            $this->createStub(Security::class),
            $wizard,
            $this->createStub(ControlRepository::class),
            $kpis,
        ))->build();

        self::assertSame('NOT_READY', $data['recommendation']);
        self::assertSame(0.0, (float) $data['overall_score']);
        self::assertSame([], $data['clause_compliance']);
    }
}
