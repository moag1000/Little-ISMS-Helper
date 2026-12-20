<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Entity\User;
use App\Service\Compliance\MappingCoverageMatrix;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/** Coverage is a promise: a mapping nobody released does not count, it is shown as a draft. */
final class MappingCoverageMatrixTest extends KernelTestCase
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
        $this->em->rollback();
        parent::tearDown();
    }

    #[Test]
    public function draftsDoNotCountTowardsCoverage(): void
    {
        $source = $this->framework('COV-SRC');
        $target = $this->framework('COV-DST');
        $goal = $this->requirement($target, 'T1');
        $this->mapping($this->requirement($source, 'S1'), $goal, 'published');
        $this->mapping($this->requirement($source, 'S2'), $goal, 'draft');
        $this->requirement($source, 'S3');
        $this->requirement($source, 'S4');
        $this->em->flush();

        $operator = (new User())->setEmail('cov@example.com')->setRoles(['ROLE_SUPER_ADMIN']);
        self::getContainer()->get('security.token_storage')
            ->setToken(new UsernamePasswordToken($operator, 'main', $operator->getRoles()));
        $matrix = self::getContainer()->get(MappingCoverageMatrix::class);
        $rows = $matrix->rows([$source, $target]);

        self::assertCount(1, $rows);
        self::assertSame(25.0, $rows[0]['coverage_pct']);
        self::assertSame([1, 1, 2], [$rows[0]['covered'], $rows[0]['in_review'], $rows[0]['unmapped']]);
    }

    private function framework(string $code): ComplianceFramework
    {
        $framework = (new ComplianceFramework())->setCode($code)->setName($code)->setDescription($code)
            ->setVersion('1')->setApplicableIndustry('all')->setRegulatoryBody('x')->setActive(true);
        $this->em->persist($framework);

        return $framework;
    }

    private function requirement(ComplianceFramework $framework, string $id): ComplianceRequirement
    {
        $requirement = (new ComplianceRequirement())->setFramework($framework)->setRequirementId($id)
            ->setTitle($id)->setDescription($id)->setCategory('x')->setPriority('medium')->setRequirementType('core');
        $this->em->persist($requirement);

        return $requirement;
    }

    private function mapping(ComplianceRequirement $source, ComplianceRequirement $target, string $state): void
    {
        $mapping = (new ComplianceMapping())->setSourceRequirement($source)->setTargetRequirement($target)
            ->setMappingPercentage(100)->setMappingType('full')->setConfidence('high')->setLifecycleState($state);
        $this->em->persist($mapping);
    }
}
