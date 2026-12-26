<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ManagementDecision;
use App\Entity\Risk;
use App\Entity\RiskAppetite;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Enum\RiskStatus;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\EmailNotificationService;
use App\Service\ManagementDecision\ManagementDecisionService;
use App\Service\RiskAcceptanceWorkflowService;
use App\Service\ModuleConfigurationService;
use App\Service\RiskAppetitePrioritizationService;
use App\Service\WorkflowService;
use App\Tests\Stub\PersonaResolverFactory;
use Doctrine\ORM\EntityManagerInterface;
use App\Exception\BusinessRule\BusinessRuleException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\Test;

#[AllowMockObjectsWithoutExpectations]
class RiskAcceptanceWorkflowServiceTest extends TestCase
{
    private MockObject $entityManager;
    private MockObject $riskAppetiteService;
    private MockObject $moduleConfiguration;
    private MockObject $workflowService;
    private MockObject $emailNotificationService;
    private MockObject $userRepository;
    private MockObject $auditLogger;
    private MockObject $logger;
    private MockObject $lifecycleService;
    private MockObject $managementDecisions;
    private RiskAcceptanceWorkflowService $service;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->riskAppetiteService = $this->createMock(RiskAppetitePrioritizationService::class);
        $this->workflowService = $this->createMock(WorkflowService::class);
        $this->emailNotificationService = $this->createMock(EmailNotificationService::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->auditLogger = $this->createMock(AuditLogger::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        // X.6: LifecycleService mock — transition() is a no-op in unit tests.
        $this->lifecycleService = $this->createMock(LifecycleTransitionInterface::class);

        // Phase 8L.F1: neuer Resolver-Dependency. Default-View (3/7/25)
        // reicht für Tests — Verhalten identisch zu den alten Const-Werten.
        $approvalResolver = $this->createMock(\App\Service\RiskApprovalConfigResolver::class);
        $approvalResolver->method('resolveFor')
            ->willReturn(\App\Service\RiskApprovalConfigView::defaults());

        $this->service = new RiskAcceptanceWorkflowService(
            $this->entityManager,
            $this->riskAppetiteService,
            $this->workflowService,
            $this->emailNotificationService,
            $this->userRepository,
            $this->auditLogger,
            $this->logger,
            $approvalResolver,
            $this->lifecycleService,
            $this->managementDecisions = $this->createMock(ManagementDecisionService::class),
            PersonaResolverFactory::create(),
            $this->moduleConfiguration = $this->createMock(ModuleConfigurationService::class),
        );
    }

    private function approveCriteria(): void
    {
        $this->managementDecisions->method('criteriaApproval')->willReturn(new ManagementDecision());
    }

    #[Test]
    public function testDetermineApprovalLevelAutomaticForLowScore(): void
    {
        $this->approveCriteria();
        $risk = $this->createRiskWithResidualLevel(3);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('automatic', $result);
    }

    #[Test]
    public function testDetermineApprovalLevelAutomaticForMinimumScore(): void
    {
        $this->approveCriteria();
        $risk = $this->createRiskWithResidualLevel(1);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('automatic', $result);
    }

    #[Test]
    public function testLowScoreNeedsManagerWithoutApprovedCriteria(): void
    {
        // ISO 27001 6.1.2 a: without top management approving the acceptance
        // criteria, nothing is accepted automatically.
        $this->managementDecisions->method('criteriaApproval')->willReturn(null);
        $risk = $this->createRiskWithResidualLevel(2);

        $this->assertSame('manager', $this->service->determineApprovalLevel($risk));
    }

    #[Test]
    public function testDetermineApprovalLevelManagerForMediumScore(): void
    {
        $risk = $this->createRiskWithResidualLevel(4);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('manager', $result);
    }

    #[Test]
    public function testDetermineApprovalLevelManagerForScore7(): void
    {
        $risk = $this->createRiskWithResidualLevel(7);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('manager', $result);
    }

    #[Test]
    public function testDetermineApprovalLevelExecutiveForHighScore(): void
    {
        $risk = $this->createRiskWithResidualLevel(8);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('executive', $result);
    }

    #[Test]
    public function testDetermineApprovalLevelExecutiveForMaxScore(): void
    {
        $risk = $this->createRiskWithResidualLevel(25);

        $result = $this->service->determineApprovalLevel($risk);

        $this->assertSame('executive', $result);
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionForNonAcceptStrategy(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Mitigate);

        $user = $this->createUser();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Risk must have "accept" treatment strategy');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionWithoutProbability(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(null);
        $risk->method('getImpact')->willReturn(3);

        $user = $this->createUser();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Risk assessment must be completed before acceptance');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionWithoutImpact(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(3);
        $risk->method('getImpact')->willReturn(null);

        $user = $this->createUser();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Risk assessment must be completed before acceptance');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionWithoutResidualProbability(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(3);
        $risk->method('getImpact')->willReturn(3);
        $risk->method('getResidualProbability')->willReturn(null);
        $risk->method('getResidualImpact')->willReturn(2);

        $user = $this->createUser();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Residual risk must be assessed before acceptance');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionIfAlreadyAccepted(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(3);
        $risk->method('getImpact')->willReturn(3);
        $risk->method('getResidualProbability')->willReturn(2);
        $risk->method('getResidualImpact')->willReturn(2);
        $risk->method('isFormallyAccepted')->willReturn(true);

        $user = $this->createUser();

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Risk is already formally accepted');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceRefusedWithoutAppetiteWhenModuleActive(): void
    {
        $risk = $this->createValidRiskForAcceptance();
        $this->riskAppetiteService->method('getApplicableAppetite')->willReturn(null);
        $this->moduleConfiguration->method('isModuleActive')->with('risk_appetite')->willReturn(true);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('No risk appetite defined');
        $this->service->requestAcceptance($risk, $this->createUser(), 'Justified');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionWhenAppetiteNotApproved(): void
    {
        $risk = $this->createValidRiskForAcceptance();
        $user = $this->createUser();

        $appetite = $this->createMock(RiskAppetite::class);
        $appetite->method('isApproved')->willReturn(false);

        $this->riskAppetiteService->method('getApplicableAppetite')
            ->willReturn($appetite);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Risk appetite must be approved before use');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testRequestAcceptanceThrowsExceptionWhenExceedsAppetite(): void
    {
        $risk = $this->createValidRiskForAcceptance();
        $risk->method('getResidualRiskLevel')->willReturn(10);
        $user = $this->createUser();

        $appetite = $this->createMock(RiskAppetite::class);
        $appetite->method('isApproved')->willReturn(true);
        $appetite->method('getMaxAcceptableRisk')->willReturn(5);

        $this->riskAppetiteService->method('getApplicableAppetite')
            ->willReturn($appetite);
        $this->riskAppetiteService->method('exceedsAppetite')
            ->willReturn(true);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('exceeds organizational risk appetite');

        $this->service->requestAcceptance($risk, $user, 'Test justification');
    }

    #[Test]
    public function testApproveAcceptanceSetsRiskAsAccepted(): void
    {
        $risk = $this->createMock(Risk::class);
        $risk->method('getId')->willReturn(1);
        $risk->method('getRiskOwner')->willReturn(null);

        $user = $this->createMock(User::class);
        $user->method('getFullName')->willReturn('John Doe');
        $user->method('getEmail')->willReturn('john@example.com');

        $risk->expects($this->once())->method('setFormallyAccepted')->with(true);
        $risk->expects($this->once())->method('setAcceptanceApprovedByUser')->with($user);
        $risk->expects($this->never())->method('setAcceptanceApprovedBy');
        $risk->expects($this->once())->method('setAcceptanceApprovedAt');
        // X.6: setStatus() is now called via LifecycleService::transition('accept') instead
        // of directly. The mock transition() is a no-op; verify the surrounding logic is correct.

        $this->entityManager->expects($this->once())->method('persist')->with($risk);
        // Approval fields and new status are stored by the one flush inside the transition, never separately
        // (a flush here first left "approved" on a risk that stayed "assessed" when the transition failed).
        $this->entityManager->expects($this->never())->method('flush');
        // Verify LifecycleService::transition() is called with the 'accept' transition name.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $risk,
            'risk_lifecycle',
            'accept',
            $user,
            $this->stringContains('approved'),
        );

        $result = $this->service->approveAcceptance($risk, $user, 'Approved');

        $this->assertSame('accepted', $result['status']);
        $this->assertSame('John Doe', $result['approved_by']);
        $this->assertArrayHasKey('approved_at', $result);
    }

    #[Test]
    public function testRejectAcceptanceResetsRiskStatus(): void
    {
        $risk = $this->createMock(Risk::class);
        $risk->method('getId')->willReturn(1);
        $risk->method('getRiskOwner')->willReturn(null);
        $risk->method('getStatus')->willReturn(RiskStatus::Accepted); // a granted acceptance is withdrawn

        $user = $this->createMock(User::class);
        $user->method('getFullName')->willReturn('Jane Doe');
        $user->method('getEmail')->willReturn('jane@example.com');

        $risk->expects($this->once())->method('setFormallyAccepted')->with(false);
        $risk->expects($this->once())->method('setAcceptanceJustification')->with(null);
        // X.6: setStatus(Assessed) is now called via LifecycleService::transition('revert_to_assessed')
        // instead of directly. Verify transition is invoked with the correct transition name.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $risk,
            'risk_lifecycle',
            'revert_to_assessed',
            $user,
            $this->stringContains('Needs more mitigation'),
        );

        $this->entityManager->expects($this->once())->method('persist')->with($risk);
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->rejectAcceptance($risk, $user, 'Needs more mitigation');

        $this->assertSame('rejected', $result['status']);
        $this->assertSame('Jane Doe', $result['rejected_by']);
        $this->assertSame('Needs more mitigation', $result['reason']);
    }

    #[Test]
    public function testRejectingAPendingRequestClearsItWithoutLifecycleTransition(): void
    {
        // Regression: a pending request never left "assessed"; revert_to_assessed
        // (accepted → assessed) threw, so rejecting from My Day or the risk page
        // always failed and the request stayed in the approver's queue.
        $risk = $this->createMock(Risk::class);
        $risk->method('getId')->willReturn(1);
        $risk->method('getRiskOwner')->willReturn(null);
        $risk->method('getStatus')->willReturn(RiskStatus::Assessed);

        $user = $this->createMock(User::class);
        $user->method('getFullName')->willReturn('Jane Doe');
        $user->method('getEmail')->willReturn('jane@example.com');

        $risk->expects($this->once())->method('setAcceptanceJustification')->with(null);
        $this->lifecycleService->expects($this->never())->method('transition');

        $result = $this->service->rejectAcceptance($risk, $user, 'Schaden zu hoch für Akzeptanz.');

        $this->assertSame('rejected', $result['status']);
    }

    #[Test]
    public function testGetApprovalThresholdsReturnsCorrectConfiguration(): void
    {
        $thresholds = $this->service->getApprovalThresholds();

        $this->assertArrayHasKey('automatic', $thresholds);
        $this->assertArrayHasKey('manager', $thresholds);
        $this->assertArrayHasKey('executive', $thresholds);

        $this->assertSame(3, $thresholds['automatic']['max_score']);
        $this->assertSame(4, $thresholds['manager']['min_score']);
        $this->assertSame(7, $thresholds['manager']['max_score']);
        $this->assertSame(8, $thresholds['executive']['min_score']);
        $this->assertSame(25, $thresholds['executive']['max_score']);
    }

    #[Test]
    public function testRequestAcceptanceNotifiesApproverWithCorrectArguments(): void
    {
        // Regression: sendApprovalNotification() passed a named argument
        // `approver:` that EmailNotificationService::sendRiskAcceptanceRequest()
        // does not have — PHP threw \Error ("Unknown named parameter"), which
        // the old catch(\Exception) did not catch, so every manager/executive
        // acceptance request crashed.
        $risk = $this->createValidRiskForAcceptance();
        $risk->method('getResidualRiskLevel')->willReturn(5); // manager level
        $requester = $this->createUser();

        $approver = $this->createMock(User::class);
        $approver->method('getRoles')->willReturn(['ROLE_MANAGER']);
        $approver->method('getFullName')->willReturn('Mia Manager');
        $approver->method('getEmail')->willReturn('mia@example.com');
        $this->userRepository->method('findBy')->willReturn([$approver]);
        $this->riskAppetiteService->method('getApplicableAppetite')->willReturn(null);
        $this->workflowService->method('startWorkflow')->willReturn(null);

        $this->emailNotificationService->expects($this->once())
            ->method('sendRiskAcceptanceRequest')
            ->with($risk, $approver, 'manager');
        $this->logger->expects($this->never())->method('error');

        $result = $this->service->requestAcceptance($risk, $requester, 'Justified');

        $this->assertSame('pending_approval', $result['status']);
        $this->assertSame('manager', $result['approval_level']);
        $this->assertSame('Mia Manager', $result['approver']);
    }

    #[Test]
    public function testRequestAcceptanceSurvivesNotificationError(): void
    {
        $risk = $this->createValidRiskForAcceptance();
        $risk->method('getResidualRiskLevel')->willReturn(5);
        $approver = $this->createMock(User::class);
        $approver->method('getRoles')->willReturn(['ROLE_MANAGER']);
        $this->userRepository->method('findBy')->willReturn([$approver]);
        $this->riskAppetiteService->method('getApplicableAppetite')->willReturn(null);
        $this->workflowService->method('startWorkflow')->willReturn(null);
        $this->emailNotificationService->method('sendRiskAcceptanceRequest')
            ->willThrowException(new \TypeError('template broke'));
        $this->logger->expects($this->once())->method('error');

        $result = $this->service->requestAcceptance($risk, $this->createUser(), 'Justified');

        $this->assertSame('pending_approval', $result['status']);
    }

    /** S12 / ISO 27001 8.3: an acceptance is never extended without a new approval. */
    #[Test]
    public function reevaluationEndsTheStandingAcceptanceBeforeTheNewRequest(): void
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(3);
        $risk->method('getImpact')->willReturn(3);
        $risk->method('getResidualProbability')->willReturn(2);
        $risk->method('getResidualImpact')->willReturn(3);
        $risk->method('getResidualRiskLevel')->willReturn(6);
        $risk->method('getStatus')->willReturn(\App\Enum\RiskStatus::Accepted);
        $risk->method('isFormallyAccepted')->willReturnOnConsecutiveCalls(true, false);
        $risk->expects($this->once())->method('setFormallyAccepted')->with(false);
        $risk->expects($this->once())->method('setAcceptanceApprovedByUser')->with(null);
        $risk->expects($this->once())->method('setAcceptanceExpiryDate')
            ->with($this->callback(static fn (\DateTimeInterface $d): bool => $d->format('Y-m-d') === '2027-06-30'));
        $this->lifecycleService->expects($this->once())->method('transition')
            ->with($risk, 'risk_lifecycle', 'revert_to_assessed');
        $this->auditLogger->expects($this->once())->method('logCustom')
            ->with('risk_acceptance_ended');
        $approver = $this->createMock(User::class);
        $approver->method('getRoles')->willReturn(['ROLE_MANAGER']);
        $this->userRepository->method('findBy')->willReturn([$approver]);
        $this->riskAppetiteService->method('getApplicableAppetite')->willReturn(null);

        $result = $this->service->requestReevaluation($risk, $this->createUser(), 'Neue Lage', new \DateTimeImmutable('2027-06-30'));

        $this->assertSame('pending_approval', $result['status']);
    }

    private function createRisk(): MockObject
    {
        $risk = $this->createMock(Risk::class);
        $tenant = $this->createMock(Tenant::class);
        $tenant->method('getId')->willReturn(1);
        $risk->method('getTenant')->willReturn($tenant);
        $risk->method('getId')->willReturn(1);

        return $risk;
    }

    private function createRiskWithResidualLevel(int $level): MockObject
    {
        $risk = $this->createMock(Risk::class);
        $risk->method('getResidualRiskLevel')->willReturn($level);
        $risk->method('getTenant')->willReturn($this->createMock(Tenant::class));

        return $risk;
    }

    private function createValidRiskForAcceptance(): MockObject
    {
        $risk = $this->createRisk();
        $risk->method('getTreatmentStrategy')->willReturn(\App\Enum\TreatmentStrategy::Accept);
        $risk->method('getProbability')->willReturn(3);
        $risk->method('getImpact')->willReturn(3);
        $risk->method('getResidualProbability')->willReturn(2);
        $risk->method('getResidualImpact')->willReturn(2);
        $risk->method('isFormallyAccepted')->willReturn(false);

        return $risk;
    }

    private function createUser(): MockObject
    {
        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('test@example.com');
        $user->method('getFullName')->willReturn('Test User');

        return $user;
    }
}
