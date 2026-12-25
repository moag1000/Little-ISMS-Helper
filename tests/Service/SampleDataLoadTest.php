<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\DataProtectionImpactAssessment;
use App\Entity\Tenant;
use App\Service\DataImportService;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Loading the sample data of the privacy area (#1444): the DSFA rows fill in the drafts that the
 * processing-activity import already created instead of failing on "one DPIA per activity".
 */
final class SampleDataLoadTest extends KernelTestCase
{
    #[Test]
    public function dpiaSamplesFillTheSkeletonsOfTheActivityImportWithoutErrors(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $service = self::getContainer()->get(DataImportService::class);
        $keys = [];
        foreach (self::getContainer()->get(ModuleConfigurationService::class)->getSampleData() as $key => $sample) {
            if (in_array($sample['file'] ?? null, ['fixtures/sample_processing_activities.yaml', 'fixtures/sample_dpias.yaml'], true)) {
                $keys[$sample['file']] = $key;
            }
        }
        self::assertCount(2, $keys);

        $tenant = (new Tenant())->setName('Sample load')->setCode('sample_load_' . uniqid());
        $em->persist($tenant);
        $em->flush();

        try {
            $result = $service->importSampleData(
                [$keys['fixtures/sample_processing_activities.yaml'] => true, $keys['fixtures/sample_dpias.yaml'] => true],
                ['privacy'],
                $tenant,
            );

            $failed = array_filter($result['results'], static fn (array $r): bool => $r['status'] !== 'success');
            self::assertSame([], array_values($failed), 'every sample file loads without errors');
            $dpias = $em->getRepository(DataProtectionImpactAssessment::class)->findBy(['tenant' => $tenant]);
            self::assertNotEmpty($dpias);
            $activities = array_map(static fn (DataProtectionImpactAssessment $d): ?int => $d->getProcessingActivity()?->getId(), $dpias);
            self::assertSame($activities, array_values(array_unique($activities)), 'one DPIA per processing activity');
        } finally {
            foreach ($keys as $key) {
                $service->removeSampleData((string) $key, $tenant);
            }
            $em->getConnection()->executeStatement('DELETE FROM data_protection_impact_assessment WHERE tenant_id = ?', [$tenant->getId()]);
            $em->getConnection()->executeStatement('DELETE FROM processing_activity WHERE tenant_id = ?', [$tenant->getId()]);
            $em->getConnection()->executeStatement('DELETE FROM sample_data_import WHERE tenant_id = ?', [$tenant->getId()]);
            $em->getConnection()->executeStatement('DELETE FROM tenant WHERE id = ?', [$tenant->getId()]);
        }
    }
}
