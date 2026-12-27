<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\LoadBsiGrundschutzPlusPlusCommand;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The BSI renumbers Grundschutz++ requirements between publications; the alt-identifier UUID stays.
 * Rows loaded under the first numbering (no UUID stamped yet) must follow their requirement, not their
 * old ID: with the chain ASST.2.3.2 → ASST.2.4 → ASST.2.5 the row that held ASST.2.4 must not
 * silently turn into the requirement that now carries that ID, because fulfilments hang on the row.
 */
final class LoadBsiGrundschutzPlusPlusRenumberingTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    #[\Override]
    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->em->beginTransaction();
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->em->rollback();
        parent::tearDown();
    }

    #[Test]
    public function update_keeps_each_row_with_its_requirement_across_a_renumbering(): void
    {
        $framework = $this->em->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'BSI-GSPP'])
            ?? (new ComplianceFramework())->setCode('BSI-GSPP')->setName('x')->setApplicableIndustry('all_sectors')
                ->setRegulatoryBody('BSI')->setMandatory(false)->setActive(true)->setVersion('2026');
        $this->em->persist($framework);
        foreach ($this->em->getRepository(ComplianceRequirement::class)->findBy(['framework' => $framework]) as $row) {
            $this->em->remove($row);
        }
        $this->em->flush();

        // State of a database loaded from the first build: two rows, numbering of the first build, no UUID stamped.
        $rows = [];
        foreach (['ASST.2.3.2', 'ASST.2.4'] as $oldId) {
            $rows[$oldId] = (new ComplianceRequirement())->setFramework($framework)->setRequirementId($oldId)
                ->setTitle('old ' . $oldId)->setDescription('x')->setCategory('ASST')->setPriority('high')
                ->setRequirementType('detailed');
            $this->em->persist($rows[$oldId]);
        }
        $this->em->flush();
        $keptIds = [$rows['ASST.2.3.2']->getId(), $rows['ASST.2.4']->getId()];

        $loader = self::getContainer()->get(LoadBsiGrundschutzPlusPlusCommand::class);
        self::assertInstanceOf(LoadBsiGrundschutzPlusPlusCommand::class, $loader);
        self::assertSame(0, $loader->loadRequirements(true));
        $this->em->clear();

        $repo = $this->em->getRepository(ComplianceRequirement::class);
        $first = $repo->find($keptIds[0]);
        $second = $repo->find($keptIds[1]);
        self::assertInstanceOf(ComplianceRequirement::class, $first);
        self::assertInstanceOf(ComplianceRequirement::class, $second);
        self::assertSame('ASST.2.4', $first->getRequirementId(), 'what was ASST.2.3.2 is ASST.2.4 now');
        self::assertSame('ASST.2.5', $second->getRequirementId(), 'what was ASST.2.4 is ASST.2.5 now');
        $legacy = json_decode((string) file_get_contents(__DIR__ . '/../../fixtures/library/catalogues/bsi-grundschutz-plusplus/ids_2026-10.json'), true, 512, JSON_THROW_ON_ERROR)['ids'];
        self::assertSame($legacy['ASST.2.3.2'], $first->getDataSourceMapping()['gspp']['uuid'] ?? null);
        self::assertSame($legacy['ASST.2.4'], $second->getDataSourceMapping()['gspp']['uuid'] ?? null);
        self::assertSame(1014, count($repo->findBy(['framework' => $framework])), 'no duplicate rows');

        // Second run: the stamped UUIDs carry the identity, nothing moves again.
        self::assertSame(0, $loader->loadRequirements(true));
        $this->em->clear();
        self::assertSame('ASST.2.4', $repo->find($keptIds[0])->getRequirementId());
        self::assertSame(1014, count($repo->findBy(['framework' => $framework])));
    }
}
