<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Service\Compliance\Nis2Iso27001MappingRefresh;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** #1711: the post-update run adds the corrected rows, but only where the mappings were seeded before. */
final class Nis2Iso27001MappingRefreshTest extends KernelTestCase
{
    /** @var list<object> */
    private array $created = [];

    protected function tearDown(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        foreach (array_reverse($this->created) as $entity) {
            $managed = $em->find($entity::class, $entity->getId());
            if ($managed !== null) {
                $em->remove($managed);
                $em->flush();
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function addsMissingRowsOnlyWhereTheMappingsWereSeededBefore(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $refresh = self::getContainer()->get(Nis2Iso27001MappingRefresh::class);
        $rows = \App\Command\SeedNis2Iso27001MappingsCommand::class;
        $first = (new \ReflectionClass($rows))->newInstanceWithoutConstructor()->mappings()[0];
        $second = (new \ReflectionClass($rows))->newInstanceWithoutConstructor()->mappings()[1];

        $nis = $this->framework($em, 'NIS2');
        $iso = $this->framework($em, 'ISO27001');
        $src1 = $this->requirement($em, $nis, $first['source']);
        $tgt1 = $this->requirement($em, $iso, $first['target']);
        $src2 = $this->requirement($em, $nis, $second['source']);
        $tgt2 = $this->requirement($em, $iso, $second['target']);

        self::assertSame(-1, $refresh->refresh(), 'never seeded: nothing is added by itself');
        self::assertNull($em->getRepository(ComplianceMapping::class)->findOneBy(['sourceRequirement' => $src1, 'targetRequirement' => $tgt1]));

        $m = (new ComplianceMapping())->setSourceRequirement($src2)->setTargetRequirement($tgt2)->setMappingPercentage(100)
            ->setMappingType('full')->setConfidence('high')->setBidirectional(true)->setVerifiedBy('app:seed-nis2-iso27001-mappings');
        $em->persist($m);
        $em->flush();
        $this->created[] = $m;

        self::assertGreaterThanOrEqual(1, $refresh->refresh(), 'seeded before: the missing row is added');
        $added = $em->getRepository(ComplianceMapping::class)->findOneBy(['sourceRequirement' => $src1, 'targetRequirement' => $tgt1]);
        self::assertInstanceOf(ComplianceMapping::class, $added);
        $this->created[] = $added;
        foreach ($em->getRepository(ComplianceMapping::class)->findBy(['verifiedBy' => 'app:seed-nis2-iso27001-mappings']) as $row) {
            if (!in_array($row, $this->created, true)) {
                $this->created[] = $row;
            }
        }
        self::assertSame(0, $refresh->refresh(), 'second run: nothing left to add');
    }

    private function framework(EntityManagerInterface $em, string $code): ComplianceFramework
    {
        $found = $em->getRepository(ComplianceFramework::class)->findOneBy(['code' => $code]);
        if ($found instanceof ComplianceFramework) {
            return $found;
        }
        $fw = (new ComplianceFramework())->setName($code)->setCode($code)->setVersion('1')->setApplicableIndustry('all')
            ->setRegulatoryBody('t')->setActive(true)->setMandatory(false)->setCreatedAt(new \DateTimeImmutable());
        $em->persist($fw);
        $em->flush();
        $this->created[] = $fw;

        return $fw;
    }

    private function requirement(EntityManagerInterface $em, ComplianceFramework $fw, string $id): ComplianceRequirement
    {
        $found = $em->getRepository(ComplianceRequirement::class)->findOneBy(['framework' => $fw, 'requirementId' => $id]);
        if ($found instanceof ComplianceRequirement) {
            return $found;
        }
        $r = (new ComplianceRequirement())->setFramework($fw)->setRequirementId($id)->setTitle($id)->setDescription($id)
            ->setCategory('t')->setPriority('medium');
        $em->persist($r);
        $em->flush();
        $this->created[] = $r;

        return $r;
    }
}
