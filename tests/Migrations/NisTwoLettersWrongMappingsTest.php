<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261227050000_NisTwoLettersWrongMappings;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** #1711: the wrong seeded pairs go, a hand-changed pair and a pair of the right letter stay. */
final class NisTwoLettersWrongMappingsTest extends KernelTestCase
{
    /** @var list<object> everything this test created, removed again: a left-over framework with requirements changes what other tests see (the route sweep got an audit checklist) */
    private array $created = [];

    protected function tearDown(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        foreach (array_reverse($this->created) as $entity) {
            $managed = $em->contains($entity) ? $entity : $em->find($entity::class, $entity->getId());
            if ($managed !== null) {
                $em->remove($managed);
                $em->flush();
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function onlyTheSeededWrongPairsAreRemoved(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $nis = $this->framework($em, 'NIS2');
        $iso = $this->framework($em, 'ISO27001');
        $d = $this->requirement($em, $nis, 'NIS2-21.2.d');
        $e = $this->requirement($em, $nis, 'NIS2-21.2.e');
        $a88 = $this->requirement($em, $iso, 'A.8.8');
        $a89 = $this->requirement($em, $iso, 'A.8.9');
        $wrong = $this->mapping($em, $d, $a88, 'app:seed-nis2-iso27001-mappings');
        $byHand = $this->mapping($em, $d, $a89, 'maintainer');
        $right = $this->mapping($em, $e, $a88, 'app:seed-nis2-iso27001-mappings');
        $em->flush();
        $ids = [$wrong->getId(), $byHand->getId(), $right->getId()];

        require_once dirname(__DIR__, 2) . '/migrations/Version20261227050000_NisTwoLettersWrongMappings.php';
        $migration = new Version20261227050000_NisTwoLettersWrongMappings($em->getConnection(), new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $em->getConnection()->executeStatement($query->getStatement(), $query->getParameters());
        }
        $em->clear();

        self::assertNull($em->find(ComplianceMapping::class, $ids[0]));
        self::assertNotNull($em->find(ComplianceMapping::class, $ids[1]));
        self::assertNotNull($em->find(ComplianceMapping::class, $ids[2]));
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

    private function mapping(EntityManagerInterface $em, ComplianceRequirement $s, ComplianceRequirement $t, string $by): ComplianceMapping
    {
        $existing = $em->getRepository(ComplianceMapping::class)->findOneBy(['sourceRequirement' => $s, 'targetRequirement' => $t]);
        if ($existing instanceof ComplianceMapping) {
            $em->remove($existing);
            $em->flush();
        }
        $m = (new ComplianceMapping())->setSourceRequirement($s)->setTargetRequirement($t)->setMappingPercentage(100)
            ->setMappingType('full')->setConfidence('high')->setBidirectional(true)->setVerifiedBy($by);
        $em->persist($m);
        $this->created[] = $m;

        return $m;
    }
}
