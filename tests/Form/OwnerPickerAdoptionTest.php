<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Asset;
use App\Entity\AuditFinding;
use App\Entity\BusinessProcess;
use App\Entity\Incident;
use App\Entity\Risk;
use App\Form\AssetType;
use App\Form\AuditFindingType;
use App\Form\BusinessProcessType;
use App\Form\IncidentType;
use App\Form\RiskType;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * audit-s4 P-1 OwnerPicker — anti-regression test.
 *
 * Verifies that after collapsing the hand-rolled owner-cluster into the
 * shared OwnerPickerFormTrait, the resulting forms still expose every
 * child the entity validator and audit-log code paths rely on.
 *
 * If a future cleanup pass drops one of these children without a
 * migration plan, every downstream OwnerResolver / effective<Field>
 * accessor in the entities silently regresses — this test catches it.
 */
final class OwnerPickerAdoptionTest extends KernelTestCase
{
    private FormFactoryInterface $formFactory;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->formFactory = static::getContainer()->get(FormFactoryInterface::class);
    }

    #[Test]
    public function assetFormExposesOwnerCluster(): void
    {
        $form = $this->formFactory->create(AssetType::class, (new Asset()), [
            'csrf_protection' => false,
        ]);

        self::assertTrue($form->has('ownerUser'));
        self::assertTrue($form->has('ownerPerson'));
        self::assertTrue($form->has('ownerDeputyPersons'));
        self::assertFalse($form->has('owner'), 'no free-text owner field');
    }

    #[Test]
    public function businessProcessFormExposesProcessOwnerCluster(): void
    {
        $form = $this->formFactory->create(BusinessProcessType::class, (new BusinessProcess()), [
            'csrf_protection' => false,
        ]);

        self::assertTrue($form->has('processOwnerUser'));
        self::assertTrue($form->has('processOwnerPerson'));
        self::assertTrue($form->has('processOwnerDeputyPersons'));
        self::assertFalse($form->has('processOwner'), 'no free-text processOwner field');
    }

    #[Test]
    public function businessProcessFormShowsDoraFunctionFieldsOnlyToDoraOrganisations(): void
    {
        $context = static::getContainer()->get(\App\Service\TenantContext::class);
        $tenant = new \App\Entity\Tenant();
        $context->setCurrentTenant($tenant);
        $plain = $this->formFactory->create(BusinessProcessType::class, new BusinessProcess(), ['csrf_protection' => false]);
        self::assertFalse($plain->has('doraFunction'));

        $tenant->setDoraEntityCategory(\App\Entity\Tenant::DORA_FINANCIAL_ENTITY);
        $dora = $this->formFactory->create(BusinessProcessType::class, new BusinessProcess(), ['csrf_protection' => false]);
        self::assertTrue($dora->has('doraFunction'));
        self::assertTrue($dora->has('doraLicensedActivity'));
        self::assertTrue($dora->has('doraDiscontinuationImpact'));
    }

    #[Test]
    public function supplierFormShowsDoraContractFieldsOnlyToDoraOrganisations(): void
    {
        $context = static::getContainer()->get(\App\Service\TenantContext::class);
        if (!static::getContainer()->get(\App\Service\ModuleConfigurationService::class)->isModuleActive('nis2_dora')) {
            self::markTestSkipped('nis2_dora is not active in this setup (config/active_modules.yaml).');
        }
        $tenant = new \App\Entity\Tenant();
        (new \ReflectionProperty(\App\Entity\Tenant::class, 'id'))->setValue($tenant, 999001);
        $context->setCurrentTenant($tenant);
        self::assertFalse($this->formFactory->create(\App\Form\SupplierType::class, new \App\Entity\Supplier(), ['csrf_protection' => false])->has('doraContracts'));

        $tenant->setDoraEntityCategory(\App\Entity\Tenant::DORA_FINANCIAL_ENTITY);
        $form = $this->formFactory->create(\App\Form\SupplierType::class, new \App\Entity\Supplier(), ['csrf_protection' => false]);
        self::assertTrue($form->has('doraContracts'));
        self::assertFalse($form->get('doraContracts')->getConfig()->getOption('by_reference'), 'rows are added through addDoraContract(), which sets the supplier');
    }

    #[Test]
    public function riskFormExposesRiskOwnerClusterWithoutLegacy(): void
    {
        // #1600: the owner cluster is shown to who may see the owner (manager scope).
        $manager = (new \App\Entity\User())->setRoles(['ROLE_MANAGER']);
        static::getContainer()->get('security.token_storage')->setToken(
            new \Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken($manager, 'main', $manager->getRoles()),
        );
        // An existing record: the owner is not prefilled with the (unsaved) test user.
        $risk = new Risk();
        (new \ReflectionProperty(Risk::class, 'id'))->setValue($risk, 1);
        $form = $this->formFactory->create(RiskType::class, $risk, [
            'csrf_protection' => false,
        ]);

        self::assertTrue($form->has('riskOwner'));
        self::assertTrue($form->has('riskOwnerPerson'));
        self::assertTrue($form->has('riskOwnerDeputyPersons'));
    }

    #[Test]
    public function auditFindingFormExposesAssignedCluster(): void
    {
        $form = $this->formFactory->create(AuditFindingType::class, new AuditFinding(), [
            'csrf_protection' => false,
        ]);

        // Owner cluster (assigned-to)
        self::assertTrue($form->has('assignedTo'));
        self::assertTrue($form->has('assignedPerson'));
        self::assertTrue($form->has('assignedDeputyPersons'));

        // Separate Reporter slot must remain untouched (governance role).
        self::assertTrue($form->has('reportedByPerson'));
        self::assertTrue($form->has('reportedByDeputyPersons'));
    }

    #[Test]
    public function incidentFormExposesReportedByClusterPlusResponsiblePerson(): void
    {
        $form = $this->formFactory->create(IncidentType::class, (new Incident()), [
            'csrf_protection' => false,
        ]);

        // ReportedBy cluster (the Reporter)
        self::assertTrue($form->has('reportedByUser'));
        self::assertTrue($form->has('reportedByPerson'));
        self::assertTrue($form->has('reportedByDeputyPersons'));
        self::assertFalse($form->has('reportedBy'), 'no free-text reportedBy field');

        // ResponsiblePerson stays separate (Governance, different role).
        self::assertTrue($form->has('responsiblePerson'));
    }
}
