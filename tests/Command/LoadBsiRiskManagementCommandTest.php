<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Command\LoadBsiRiskManagementCommand;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * BSI-RRM: 41 requirements, rows follow the BSI's alt-identifier UUID, so a renumbering on --update
 * keeps the row (and the fulfilment that hangs on it) with its requirement.
 */
final class LoadBsiRiskManagementCommandTest extends KernelTestCase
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
    public function loads_the_catalogue_and_follows_a_renumbering_by_uuid(): void
    {
        $loader = self::getContainer()->get(LoadBsiRiskManagementCommand::class);
        self::assertInstanceOf(LoadBsiRiskManagementCommand::class, $loader);
        $repo = $this->em->getRepository(ComplianceRequirement::class);

        self::assertSame(0, $loader->loadRequirements());
        $framework = $this->em->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'BSI-RRM']);
        self::assertInstanceOf(ComplianceFramework::class, $framework);
        self::assertCount(41, $repo->findBy(['framework' => $framework]));

        // Simulate a renumbering: RBU.4 now sits under another ID, RBU.5 holds the old number of RBU.4.
        $rbu4 = $repo->findOneBy(['framework' => $framework, 'requirementId' => 'RBU.4']);
        self::assertInstanceOf(ComplianceRequirement::class, $rbu4);
        $rbu4Db = $rbu4->getId();
        $rbu4->setRequirementId('RBU.99');
        $this->em->flush();

        self::assertSame(0, $loader->loadRequirements(true));
        $this->em->clear();

        $back = $repo->findOneBy(['framework' => $framework, 'requirementId' => 'RBU.4']);
        self::assertInstanceOf(ComplianceRequirement::class, $back);
        self::assertSame($rbu4Db, $back->getId(), 'the row keeps its database id, the fulfilment hangs on it');
        self::assertNull($repo->findOneBy(['framework' => $framework, 'requirementId' => 'RBU.99']));
        self::assertCount(41, $repo->findBy(['framework' => $framework]));
        self::assertSame('Risikoanalyse', $back->getTitle());
    }
}
