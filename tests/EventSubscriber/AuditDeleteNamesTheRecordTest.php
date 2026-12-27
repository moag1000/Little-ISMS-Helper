<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\AuditLog;
use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A deleted record leaves a trail that says WHICH record went: Doctrine sets a generated id to null before the
 * post-remove event, so the entries of all deletes carried no entity id (#1718 follow-up: a deleted mapping could
 * not be traced). Changes of a mapping (manual value, note) are logged with old and new value.
 */
final class AuditDeleteNamesTheRecordTest extends KernelTestCase
{
    #[Test]
    public function aDeletedMappingIsLoggedWithItsIdAndTheChangesBeforeIt(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $fw = (new ComplianceFramework())->setName('AD')->setCode('AD' . bin2hex(random_bytes(3)))->setVersion('1')->setApplicableIndustry('all')
            ->setRegulatoryBody('t')->setActive(true)->setMandatory(false)->setCreatedAt(new \DateTimeImmutable());
        $em->persist($fw);
        $one = (new ComplianceRequirement())->setFramework($fw)->setRequirementId('A1')->setTitle('t')->setDescription('t')->setCategory('t')->setPriority('medium');
        $two = (new ComplianceRequirement())->setFramework($fw)->setRequirementId('A2')->setTitle('t')->setDescription('t')->setCategory('t')->setPriority('medium');
        $em->persist($one);
        $em->persist($two);
        $mapping = (new ComplianceMapping())->setSourceRequirement($one)->setTargetRequirement($two)->setMappingPercentage(100)
            ->setMappingType('full')->setConfidence('high')->setBidirectional(true)->setVerifiedBy('x');
        $em->persist($mapping);
        $em->flush();
        $id = $mapping->getId();
        $mapping->setManualPercentage(40)->setReviewNotes('geprüft');
        $em->flush();

        $em->remove($mapping);
        $em->flush();

        $actions = [];
        foreach ($em->getRepository(AuditLog::class)->findBy(['entityType' => 'ComplianceMapping', 'entityId' => $id]) as $row) {
            $actions[$row->getAction()] = $row;
        }
        foreach ([$one, $two, $fw] as $entity) {
            $em->remove($entity);
        }
        $em->flush();

        self::assertSame(['create', 'update', 'delete'], array_keys($actions), 'create, change and delete are all found by the id of the record');
        self::assertStringContainsString('manualPercentage', (string) $actions['update']->getNewValues());
        foreach ($actions as $action => $row) {
            self::assertStringContainsString($fw->getCode() . ' A1 → ' . $fw->getCode() . ' A2', (string) $row->getDescription(), $action . ' names the pair in words (#1722)');
        }
        $old = $actions['delete']->getOldValues();
        $old = is_string($old) ? json_decode($old, true) : $old;
        self::assertSame($id, $old['id'] ?? null, 'the old values of a delete carry the id too');
    }
}
