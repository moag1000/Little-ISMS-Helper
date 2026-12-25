<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Repository\WizardRunRepository;
use App\Service\PolicyWizard\AnnexAApplicabilityApplierInterface;
use App\Service\PolicyWizard\DocumentGeneratorStub;
use App\Service\PolicyWizard\HierarchyOverrideValidator;
use App\Service\PolicyWizard\Step\LifecycleStep;
use App\Service\PolicyWizard\Step\OperationalBaselinesStep;
use App\Service\PolicyWizard\Step\OrganisationScopeStep;
use App\Service\PolicyWizard\Step\ReviewGenerateStep;
use App\Service\PolicyWizard\Step\RiskClassificationStep;
use App\Service\PolicyWizard\Step\RolesStep;
use App\Service\PolicyWizard\Step\TargetedDiffPreviewStep;
use App\Service\PolicyWizard\Step\TargetedFindingReferenceStep;
use App\Service\PolicyWizard\Step\TargetedGenerateStep;
use App\Service\PolicyWizard\Step\TargetedPickTopicsStep;
use App\Service\PolicyWizard\Step\WelcomeStandardsStep;
use App\Service\PolicyWizard\StepEvaluator;
use App\Service\PolicyWizard\WizardOrchestrator;
use App\Service\PolicyWizard\WizardStepKeys;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The Annex-A applicability map reaches the SoA only when a real run finishes: not when the step is submitted (an
 * abandoned run must not change it) and not for a sandbox run.
 */
#[AllowMockObjectsWithoutExpectations]
final class WizardOrchestratorAnnexAHookTest extends TestCase
{
    private function makeStepEvaluator(): StepEvaluator
    {
        return new StepEvaluator([
            new WelcomeStandardsStep(),
            new OrganisationScopeStep(),
            new RolesStep(),
            new RiskClassificationStep(),
            new OperationalBaselinesStep(),
            new LifecycleStep(),
            new ReviewGenerateStep(),
            new TargetedPickTopicsStep(),
            new TargetedFindingReferenceStep(),
            new TargetedDiffPreviewStep(),
            new TargetedGenerateStep(),
        ]);
    }

    private function makeTenant(int $id = 1): Tenant
    {
        $tenant = $this->createStub(Tenant::class);
        $tenant->method('getId')->willReturn($id);
        $tenant->method('getAllAncestors')->willReturn([]);
        return $tenant;
    }

    private function makeUser(): User
    {
        $u = $this->createStub(User::class);
        $u->method('getId')->willReturn(99);
        return $u;
    }

    /**
     * Build a WizardRun already past the STEP_WELCOME+STEP_ORGANISATION_SCOPE
     * +STEP_ROLES steps so it sits at STEP_RISK_CLASSIFICATION.
     */
    private function makeRunAtRiskClassification(Tenant $tenant): WizardRun
    {
        $run = new WizardRun();
        $run->setTenant($tenant);
        $run->setMode(WizardStepKeys::MODE_FULL);
        $run->setStatus(WizardStepKeys::STATUS_IN_PROGRESS);
        $run->setStep(WizardStepKeys::STEP_RISK_CLASSIFICATION);
        $run->setStandardsAdopted(['iso27001']);
        $run->setInputs([
            WizardStepKeys::STEP_WELCOME => [
                'standards_adopted' => ['iso27001'],
            ],
        ]);
        return $run;
    }

    private function orchestrator(?AnnexAApplicabilityApplierInterface $applier): WizardOrchestrator
    {
        $validator = $this->createStub(HierarchyOverrideValidator::class);
        $validator->method('validate')->willReturn([]);

        return new WizardOrchestrator(
            entityManager: $this->createStub(EntityManagerInterface::class),
            wizardRunRepository: $this->createStub(WizardRunRepository::class),
            stepEvaluator: $this->makeStepEvaluator(),
            documentGenerator: new DocumentGeneratorStub(),
            hierarchyValidator: $validator,
            annexAApplicabilityApplier: $applier,
        );
    }

    private function runWithMap(Tenant $tenant, string $mode, array $map): WizardRun
    {
        $run = $this->makeRunAtRiskClassification($tenant);
        $run->setMode($mode);
        $run->setInputs($run->getInputs() + [WizardStepKeys::STEP_RISK_CLASSIFICATION => ['annex_a_applicability' => $map]]);

        return $run;
    }

    #[Test]
    public function submittingTheStepWritesNothingToTheSoa(): void
    {
        $tenant = $this->makeTenant();
        $applier = $this->createMock(AnnexAApplicabilityApplierInterface::class);
        $applier->expects(self::never())->method('applyToTenant');

        $this->orchestrator($applier)->processStep($this->makeRunAtRiskClassification($tenant), WizardStepKeys::STEP_RISK_CLASSIFICATION, [
            'risk_appetite_tier' => 3,
            'annex_a_applicability' => ['5.1' => true, '5.2' => false],
        ]);
    }

    #[Test]
    public function aFinishedRunAppliesTheMapOnce(): void
    {
        $tenant = $this->makeTenant();
        $applier = $this->createMock(AnnexAApplicabilityApplierInterface::class);
        $applier->expects(self::once())
            ->method('applyToTenant')
            ->with($tenant, ['5.1' => true, '5.2' => false], self::stringContains('#'))
            ->willReturn(['updated' => 1, 'not_found' => 0, 'kept' => 0]);

        $this->orchestrator($applier)->complete($this->runWithMap($tenant, WizardStepKeys::MODE_FULL, ['5.1' => true, '5.2' => false]));
    }

    #[Test]
    public function aSandboxRunAppliesNothing(): void
    {
        $tenant = $this->makeTenant();
        $applier = $this->createMock(AnnexAApplicabilityApplierInterface::class);
        $applier->expects(self::never())->method('applyToTenant');

        $this->orchestrator($applier)->complete($this->runWithMap($tenant, WizardStepKeys::MODE_SANDBOX, ['5.1' => false]));
    }

    #[Test]
    public function anEmptyMapAppliesNothingAndNoApplierWiredIsFine(): void
    {
        $tenant = $this->makeTenant();
        $applier = $this->createMock(AnnexAApplicabilityApplierInterface::class);
        $applier->expects(self::never())->method('applyToTenant');
        $this->orchestrator($applier)->complete($this->runWithMap($tenant, WizardStepKeys::MODE_FULL, []));

        $run = $this->orchestrator(null)->complete($this->runWithMap($tenant, WizardStepKeys::MODE_FULL, ['5.1' => true]))['wizard_run'];
        self::assertSame(WizardStepKeys::STATUS_COMPLETED, $run->getStatus());
    }
}
