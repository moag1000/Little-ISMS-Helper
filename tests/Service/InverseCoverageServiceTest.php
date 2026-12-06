<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Asset;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\Control;
use App\Service\InverseCoverageService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The asset page asked every requirement for its controls one by one (2,300 requirements = 2,596 statements,
 * budget 250). forAsset() now finds the requirements behind asset-management controls in one query; the hits
 * stay what controlTouchesAsset() used to decide: control id of the list or "asset" in the category.
 */
final class InverseCoverageServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private int $frameworkId;
    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $uid = strtoupper(substr(uniqid('', true), -8));
        $framework = (new ComplianceFramework())->setCode('ICT' . $uid)->setName('Inverse ' . $uid)->setVersion('1.0')->setApplicableIndustry('all_industries')->setRegulatoryBody('Test');
        $this->em->persist($framework);

        $byId = (new Control())->setControlId('A.5.9')->setName('Inventar ' . $uid)->setCategory('Organizational')->setDescription('d')->setApplicable(true)->setImplementationStatus('implemented');
        $byCategory = (new Control())->setControlId('X.' . $uid)->setName('Kategorie ' . $uid)->setCategory('Asset Management')->setDescription('d')->setApplicable(true)->setImplementationStatus('implemented');
        $other = (new Control())->setControlId('A.8.2')->setName('Rechte ' . $uid)->setCategory('Access')->setDescription('d')->setApplicable(true)->setImplementationStatus('implemented');
        foreach ([$byId, $byCategory, $other] as $control) {
            $this->em->persist($control);
        }

        $this->ids = [];
        $requirements = [
            'viaId' => [$byId, null],
            'viaCategory' => [$byCategory, null],
            'viaMapping' => [$other, ['entity' => 'Asset']],
            'none' => [$other, null],
        ];
        foreach ($requirements as $key => [$control, $mapping]) {
            $requirement = (new ComplianceRequirement())->setFramework($framework)->setRequirementId($key . '-' . $uid)->setTitle($key)->setDescription($key)->setPriority('medium')->setCategory('Test')->setDataSourceMapping($mapping);
            $requirement->addMappedControl($control);
            $this->em->persist($requirement);
            $this->ids[$key] = $requirement;
        }
        $this->em->flush();
        $this->frameworkId = (int) $framework->getId();
        $this->ids = array_map(static fn (ComplianceRequirement $r): int => (int) $r->getId(), $this->ids);
        $this->em->clear();
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        foreach ($this->ids as $id) {
            try {
                $conn->executeStatement('DELETE FROM compliance_requirement_control WHERE compliance_requirement_id = ?', [$id]);
            } catch (\Throwable) {
            }
        }
        foreach ([
            'DELETE FROM compliance_requirement WHERE framework_id = ?',
            'DELETE FROM compliance_framework WHERE id = ?',
        ] as $sql) {
            try {
                $conn->executeStatement($sql, [$this->frameworkId]);
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function hitsAreTheAssetControlsAndTheAssetMappingAndCostOneControlQueryNotOnePerRequirement(): void
    {
        $service = self::getContainer()->get(InverseCoverageService::class);
        $debug = self::getContainer()->get('doctrine.debug_data_holder');
        $count = static fn (): int => array_sum(array_map('count', $debug->getData()));

        $before = $count();
        $result = $service->forAsset(new Asset());
        $statements = $count() - $before;

        $hit = [];
        foreach ($result['frameworks'] as $group) {
            if ($group['framework']->getId() === $this->frameworkId) {
                foreach ($group['requirements'] as $requirement) {
                    $hit[] = $requirement->getId();
                }
            }
        }
        sort($hit);
        $expected = [$this->ids['viaId'], $this->ids['viaCategory'], $this->ids['viaMapping']];
        sort($expected);
        self::assertSame($expected, $hit);
        self::assertLessThan(10, $statements, 'statements per requirement are back');
    }
}
