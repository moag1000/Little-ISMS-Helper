<?php

declare(strict_types=1);

namespace App\Tests\Migrations;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\FulfillmentInheritanceLog;
use App\Entity\Tenant;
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
    public function onlyUntouchedSeededWrongPairsAreDeleted(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        [$d, $e, $a88, $a89, $a63, , $f] = $this->requirements($em);
        $wrong = $this->mapping($em, $d, $a88, 'app:seed-nis2-iso27001-mappings');
        $byHand = $this->mapping($em, $d, $a89, 'maintainer');
        $right = $this->mapping($em, $e, $a88, 'app:seed-nis2-iso27001-mappings');
        // changed through the review page: verified_by stays the seed, only these fields move (#1718)
        $reviewed = $this->mapping($em, $f, $a63, 'app:seed-nis2-iso27001-mappings');
        $reviewed->setManualPercentage(40)->setReviewNotes('geprüft, teilweise');
        $em->flush();
        $ids = [$wrong->getId(), $byHand->getId(), $right->getId(), $reviewed->getId()];

        $this->runMigration($em);

        self::assertNull($em->find(ComplianceMapping::class, $ids[0]), 'untouched wrong seeded pair is deleted');
        self::assertNotNull($em->find(ComplianceMapping::class, $ids[1]));
        self::assertNotNull($em->find(ComplianceMapping::class, $ids[2]));
        $kept = $em->find(ComplianceMapping::class, $ids[3]);
        self::assertNotNull($kept, 'hand work survives');
        self::assertSame('deprecated', $kept->getLifecycleState());
        self::assertSame(40, $kept->getManualPercentage());
        self::assertSame('geprüft, teilweise', $kept->getReviewNotes());
    }

    #[Test]
    public function aPairUsedByADerivationIsDeprecatedAndTheMigrationCanRunTwice(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        [, , , , , $a87, $f] = $this->requirements($em);
        $used = $this->mapping($em, $f, $a87, 'app:seed-nis2-iso27001-mappings');
        $em->flush();

        $tenant = (new Tenant())->setName('Mig ' . uniqid())->setCode('mig_' . bin2hex(random_bytes(4)));
        $em->persist($tenant);
        $this->created[] = $tenant;
        $fulfillment = (new ComplianceRequirementFulfillment())->setTenant($tenant)->setRequirement($f);
        $em->persist($fulfillment);
        $this->created[] = $fulfillment;
        $log = (new FulfillmentInheritanceLog())->setTenant($tenant)->setFulfillment($fulfillment)->setDerivedFromMapping($used);
        $em->persist($log);
        $this->created[] = $log;
        $em->flush();
        $id = $used->getId();

        $this->runMigration($em);
        $this->runMigration($em);

        $still = $em->find(ComplianceMapping::class, $id);
        self::assertNotNull($still, 'the protocol row keeps its mapping');
        self::assertSame('deprecated', $still->getLifecycleState());
    }

    /** @return list<ComplianceRequirement> d, e, A.8.8, A.8.9, A.6.3, A.8.7, f */
    private function requirements(EntityManagerInterface $em): array
    {
        $nis = $this->framework($em, 'NIS2');
        $iso = $this->framework($em, 'ISO27001');

        return [
            $this->requirement($em, $nis, 'NIS2-21.2.d'),
            $this->requirement($em, $nis, 'NIS2-21.2.e'),
            $this->requirement($em, $iso, 'A.8.8'),
            $this->requirement($em, $iso, 'A.8.9'),
            $this->requirement($em, $iso, 'A.6.3'),
            $this->requirement($em, $iso, 'A.8.7'),
            $this->requirement($em, $nis, 'NIS2-21.2.f'),
        ];
    }

    private function runMigration(EntityManagerInterface $em): void
    {
        require_once dirname(__DIR__, 2) . '/migrations/Version20261227050000_NisTwoLettersWrongMappings.php';
        $migration = new Version20261227050000_NisTwoLettersWrongMappings($em->getConnection(), new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $em->getConnection()->executeStatement($query->getStatement(), $query->getParameters());
        }
        $em->clear();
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
