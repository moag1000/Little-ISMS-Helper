<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Document;
use App\Entity\DocumentVersion;
use App\Entity\EvidenceReverificationTask;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Evidence\EvidenceCascadeInvalidationService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A new document version reaches the fulfillments that carry the document as
 * direct evidence, across frameworks, and only those of the same tenant.
 */
#[Group('integration')]
class EvidenceCascadeFulfillmentsTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        parent::tearDown();
    }

    #[Test]
    public function newVersionFlagsLinkedFulfillmentsOfAllFrameworksAndLeavesOthersAlone(): void
    {
        $tenant = $this->tenant('A');
        $other = $this->tenant('B');
        $user = $this->user($tenant);
        $doc = $this->document($tenant, $user);
        $otherDoc = $this->document($tenant, $user);

        $linkedA = $this->fulfillment($tenant, $this->requirement('CASC_A'), $doc);
        $linkedB = $this->fulfillment($tenant, $this->requirement('CASC_B'), $doc);
        $unlinked = $this->fulfillment($tenant, $this->requirement('CASC_C'), $otherDoc);
        $foreignTenant = $this->fulfillment($other, $this->requirement('CASC_D'), $doc);

        $version = (new DocumentVersion())
            ->setTenant($tenant)
            ->setDocument($doc)
            ->setVersionNumber(2)
            ->setContentHash(str_repeat('a', 64))
            ->setFileName('v2.pdf')
            ->setFilePath('/tmp/v2.pdf')
            ->setFileSize(10)
            ->setMimeType('application/pdf')
            ->setUploadedBy($user)
            ->setUploadedAt(new DateTimeImmutable());
        $this->em->persist($version);
        $this->em->flush();

        $result = self::getContainer()->get(EvidenceCascadeInvalidationService::class)->invalidate($version, $user);

        self::assertSame(2, $result['fulfillments']);
        self::assertTrue($linkedA->isEvidenceOutdated());
        self::assertTrue($linkedB->isEvidenceOutdated());
        self::assertFalse($unlinked->isEvidenceOutdated());
        self::assertFalse($foreignTenant->isEvidenceOutdated(), 'Another tenant is never touched.');

        $tasks = $this->em->getRepository(EvidenceReverificationTask::class)->findBy(['documentVersion' => $version]);
        self::assertCount(2, $tasks);
    }

    private function tenant(string $n): Tenant
    {
        $t = new Tenant();
        $t->setName('Cascade ' . $n);
        $t->setCode('casc_' . $n . uniqid());
        $this->em->persist($t);

        return $t;
    }

    private function user(Tenant $tenant): User
    {
        $u = new User();
        $u->setEmail('casc_' . uniqid() . '@example.test')->setFirstName('C')->setLastName('C')->setTenant($tenant);
        $this->em->persist($u);

        return $u;
    }

    private function requirement(string $code): ComplianceRequirement
    {
        $fw = new ComplianceFramework();
        $fw->setCode($code . uniqid())->setName($code)->setDescription('t')->setVersion('1')
            ->setApplicableIndustry('all')->setRegulatoryBody('t')->setMandatory(false)->setActive(true);
        $this->em->persist($fw);
        $req = new ComplianceRequirement();
        $req->setFramework($fw)->setRequirementId('R1')->setTitle('R')->setDescription('r')->setPriority('medium');
        $fw->addRequirement($req);
        $this->em->persist($req);

        return $req;
    }

    private function document(Tenant $tenant, User $user): Document
    {
        $d = new Document();
        $d->setFilename('p.pdf')->setOriginalFilename('p.pdf')->setMimeType('application/pdf')->setFileSize(1)
            ->setFilePath('/tmp/p.pdf')->setCategory('policy')->setTenant($tenant)->setUploadedBy($user);
        $this->em->persist($d);

        return $d;
    }

    private function fulfillment(Tenant $tenant, ComplianceRequirement $req, Document $doc): ComplianceRequirementFulfillment
    {
        $f = new ComplianceRequirementFulfillment();
        $f->setTenant($tenant)->setRequirement($req)->addEvidenceDocument($doc);
        $this->em->persist($f);
        $this->em->flush();

        return $f;
    }
}
