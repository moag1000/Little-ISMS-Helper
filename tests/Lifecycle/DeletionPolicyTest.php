<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use App\Entity\Asset;
use App\Entity\DataBreach;
use App\Entity\Risk;
use App\Lifecycle\DeletionPolicy;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * W3 + S29: an asset leaves the inventory only through retire → dispose (four
 * eyes) and then stays as disposal evidence; evidence in an end state is never
 * deleted. The full discovery over every lifecycle is
 * {@see EndStateDeletionContractTest} (Gate 100).
 */
final class DeletionPolicyTest extends KernelTestCase
{
    private DeletionPolicy $policy;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->policy = self::getContainer()->get(DeletionPolicy::class);
    }

    #[Test]
    public function anAssetInUseIsNotDeletable(): void
    {
        $asset = (new Asset())->setStatus('active')->setCreatedAt(new \DateTimeImmutable('-2 years'));

        self::assertNotNull($this->policy->refusal($asset));
        self::assertNotNull($this->policy->refusal($asset->setStatus('retired')), 'retired still needs the four-eyes dispose step');
    }

    #[Test]
    public function aDisposedAssetIsKeptAsEvidenceAndAFreshTypoIsDeletable(): void
    {
        $disposed = (new Asset())->setStatus('disposed')->setCreatedAt(new \DateTimeImmutable('-2 years'));

        self::assertSame('lifecycle.errors.delete_end_state', $this->policy->refusal($disposed)?->translationKey);
        self::assertNull($this->policy->refusal((new Asset())->setStatus('active')));
    }

    #[Test]
    public function aNotifiedBreachIsKept(): void
    {
        $breach = new DataBreach();
        $breach->setStatus('authority_notified');

        self::assertNotNull($this->policy->refusal($breach));
    }

    #[Test]
    public function anUnsavedRiskBeforeAnyDecisionIsDeletable(): void
    {
        self::assertNull($this->policy->refusal(new Risk()));
    }

    #[Test]
    public function evidenceClassesListOnlyRealEntitiesWithAnEndState(): void
    {
        $classes = $this->policy->evidenceClasses();

        self::assertContains(Asset::class, $classes);
        self::assertContains(DataBreach::class, $classes);
        self::assertNotContains(\App\Entity\Tag::class, $classes, 'a record without end state is never evidence by lifecycle');
        foreach ($classes as $class) {
            self::assertFalse((new \ReflectionClass($class))->isAbstract(), $class . ' is abstract');
        }
    }

    #[Test]
    public function aClassIsTenantOwnedOnlyWithAnAssociationToTenant(): void
    {
        $owned = $this->createStub(\Doctrine\ORM\Mapping\ClassMetadata::class);
        $owned->method('hasAssociation')->willReturn(true);
        $owned->method('getAssociationTargetClass')->willReturn(\App\Entity\Tenant::class);
        $other = $this->createStub(\Doctrine\ORM\Mapping\ClassMetadata::class);
        $other->method('hasAssociation')->willReturn(true);
        $other->method('getAssociationTargetClass')->willReturn(\App\Entity\User::class);
        $none = $this->createStub(\Doctrine\ORM\Mapping\ClassMetadata::class);
        $none->method('hasAssociation')->willReturn(false);
        $none->method('getAssociationTargetClass')->willReturn(\App\Entity\Tenant::class);

        self::assertTrue(DeletionPolicy::isTenantOwned($owned));
        self::assertFalse(DeletionPolicy::isTenantOwned($other));
        self::assertFalse(DeletionPolicy::isTenantOwned($none));
    }

    #[Test]
    public function aRecordEvidencePointsAtHasThatEvidenceAsChild(): void
    {
        $children = $this->policy->evidenceChildrenOf(Risk::class);

        self::assertContains(['class' => \App\Entity\RiskIncidentLink::class, 'field' => 'risk'], $children);
        foreach ($children as $child) {
            self::assertContains($child['class'], $this->policy->evidenceClasses());
        }
        self::assertSame([], $this->policy->evidenceChildrenOf(\App\Entity\Tenant::class), 'offboarding an organisation is not a record delete');
    }
}
