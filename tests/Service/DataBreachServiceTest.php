<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\DataBreach;
use App\Entity\Incident;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Entity\User;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\DataBreachRepository;
use App\Service\AuditLogger;
use App\Service\DataBreachService;
use App\Service\TenantContext;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\LoggerInterface;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Exception\Tenant\TenantOrphanException;
use App\Exception\Workflow\InvalidStatusTransitionException;
use PHPUnit\Framework\Attributes\Test;

#[AllowMockObjectsWithoutExpectations]
class DataBreachServiceTest extends TestCase
{
    private MockObject $entityManager;
    private MockObject $dataBreachRepository;
    private MockObject $tenantContext;
    private MockObject $auditLogger;
    private MockObject $logger;
    private MockObject $lifecycleService;
    private DataBreachService $service;
    private MockObject $tenant;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->dataBreachRepository = $this->createMock(DataBreachRepository::class);
        $this->tenantContext = $this->createMock(TenantContext::class);
        $this->auditLogger = $this->createMock(AuditLogger::class);
        // The single delete runs remove + flush inside the logger's "caller logs the delete" scope.
        $this->auditLogger->method('withDeletesLoggedByCaller')->willReturnCallback(static fn (callable $work): mixed => $work());
        $this->logger = $this->createMock(LoggerInterface::class);
        // X.6: LifecycleService mock — transition() is a no-op in unit tests.
        $this->lifecycleService = $this->createMock(LifecycleTransitionInterface::class);

        $this->tenant = $this->createMock(Tenant::class);
        $this->tenant->method('getId')->willReturn(1);

        $this->service = new DataBreachService(
            $this->entityManager,
            $this->dataBreachRepository,
            $this->tenantContext,
            $this->auditLogger,
            $this->logger,
            $this->lifecycleService,
        );
    }

    #[Test]
    public function testSubmitForAssessmentCallsLifecycleTransitionAssess(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(1);
        $dataBreach->method('getStatus')->willReturn('draft');
        $dataBreach->method('isComplete')->willReturn(true);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2026-001');

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('assessor@example.test');

        $this->entityManager->expects($this->once())->method('flush');

        // X.6: verify LifecycleService::transition() is called with the 'assess' transition.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $dataBreach,
            'data_breach_lifecycle',
            'assess',
            $user,
            $this->stringContains('Art. 33'),
        );

        $result = $this->service->submitForAssessment($dataBreach, $user);

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testPrepareNewBreachThrowsExceptionWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);

        $this->expectException(TenantOrphanException::class);
        $this->expectExceptionMessage('No tenant context available');

        $this->service->prepareNewBreach();
    }

    #[Test]
    public function testPrepareNewBreachCreatesBreachWithDefaults(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);
        $this->dataBreachRepository->method('getNextReferenceNumber')
            ->willReturn('DB-2025-001');

        $dataBreach = $this->service->prepareNewBreach();

        $this->assertInstanceOf(DataBreach::class, $dataBreach);
        $this->assertSame($this->tenant, $dataBreach->getTenant());
        $this->assertSame('DB-2025-001', $dataBreach->getReferenceNumber());
        $this->assertSame('draft', $dataBreach->getStatus());
        $this->assertFalse($dataBreach->getRequiresAuthorityNotification());
        $this->assertFalse($dataBreach->getRequiresSubjectNotification());
    }

    #[Test]
    public function testCreateFromIncidentThrowsExceptionWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);
        $incident = $this->createMock(Incident::class);
        $user = $this->createMock(User::class);

        $this->expectException(TenantOrphanException::class);
        $this->expectExceptionMessage('No tenant context available');

        $this->service->createFromIncident($incident, $user);
    }

    #[Test]
    public function testCreateFromIncidentCreatesBreachWithCorrectData(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);
        $this->dataBreachRepository->method('getNextReferenceNumber')
            ->willReturn('DB-2025-002');

        $incident = $this->createMock(Incident::class);
        $incident->method('getId')->willReturn(42);
        $incident->method('getTitle')->willReturn('Security Incident');
        $incident->method('getSeverity')->willReturn(\App\Enum\IncidentSeverity::High);

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('user@example.com');

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $dataBreach = $this->service->createFromIncident($incident, $user);

        $this->assertSame($this->tenant, $dataBreach->getTenant());
        $this->assertSame('DB-2025-002', $dataBreach->getReferenceNumber());
        $this->assertSame($incident, $dataBreach->getIncident());
        $this->assertSame($user, $dataBreach->getCreatedBy());
        $this->assertStringContainsString('Security Incident', $dataBreach->getTitle());
        $this->assertSame('high', $dataBreach->getSeverity());
        $this->assertTrue($dataBreach->getRequiresAuthorityNotification());
        $this->assertFalse($dataBreach->getRequiresSubjectNotification());
        $this->assertSame('draft', $dataBreach->getStatus());
    }

    #[Test]
    public function testCreateFromIncidentWithProcessingActivity(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);
        $this->dataBreachRepository->method('getNextReferenceNumber')->willReturn('DB-2025-003');

        $incident = $this->createMock(Incident::class);
        $incident->method('getId')->willReturn(1);
        $incident->method('getTitle')->willReturn('Test');
        $incident->method('getSeverity')->willReturn(\App\Enum\IncidentSeverity::Medium);

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('user@example.com');

        $processingActivity = $this->createMock(ProcessingActivity::class);

        $this->entityManager->expects($this->once())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $dataBreach = $this->service->createFromIncident($incident, $user, $processingActivity);

        $this->assertSame($processingActivity, $dataBreach->getProcessingActivity());
    }

    #[Test]
    public function testPrefillFromIncidentTakesOverTheIncidentRecord(): void
    {
        // Regression: the /new prefill asked for DataBreach::setDescription(),
        // which does not exist, so "what happened" was silently dropped.
        $incident = new Incident();
        $incident->setTitle('Phishing');
        $incident->setDescription('Mailbox of the HR lead was accessed.');
        $incident->setDetectedAt(new DateTime('2026-11-05 10:00'));
        $incident->setAffectedUsersCount(40);
        $incident->setRootCause('Reused password.');
        $incident->setContainmentActions('Session revoked.');
        $incident->setCorrectiveActions('MFA enforced.');
        $incident->setLessonsLearned('Phishing drill twice a year.');

        $breach = new DataBreach();
        $breach->setRootCause('Already assessed by the DPO.');
        $this->service->prefillFromIncident($breach, $incident);

        $this->assertSame($incident, $breach->getIncident());
        $this->assertSame('Data Breach: Phishing', $breach->getTitle());
        $this->assertSame('Mailbox of the HR lead was accessed.', $breach->getBreachNature());
        $this->assertSame(40, $breach->getAffectedDataSubjects());
        $this->assertSame("Session revoked.\n\nMFA enforced.", $breach->getMeasuresTaken());
        $this->assertSame('Phishing drill twice a year.', $breach->getLessonsLearned());
        $this->assertSame('Already assessed by the DPO.', $breach->getRootCause(), 'Filled fields are kept.');
        $this->assertEquals(new DateTime('2026-11-05 10:00'), $breach->getDetectedAt(), 'The GDPR clock starts at the incident detection.');
        $this->assertTrue($breach->getRequiresAuthorityNotification());
    }

    #[Test]
    public function testCreateStandaloneThrowsExceptionWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);
        $user = $this->createMock(User::class);

        $this->expectException(TenantOrphanException::class);
        $this->expectExceptionMessage('No tenant context available');

        $this->service->createStandalone($user, new DateTime());
    }

    #[Test]
    public function testCreateStandaloneCreatesBreachWithoutIncident(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);
        $this->dataBreachRepository->method('getNextReferenceNumber')->willReturn('DB-2025-004');

        $user = $this->createMock(User::class);
        $detectedAt = new DateTime();

        $dataBreach = $this->service->createStandalone($user, $detectedAt);

        $this->assertNull($dataBreach->getIncident());
        $this->assertSame($detectedAt, $dataBreach->getDetectedAt());
        $this->assertSame($user, $dataBreach->getCreatedBy());
        $this->assertSame('draft', $dataBreach->getStatus());
    }

    #[Test]
    public function testUpdateExistingBreach(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(1);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2025-001');

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('updater@example.com');

        $dataBreach->expects($this->once())->method('setUpdatedBy')->with($user);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($dataBreach, $user);

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testUpdateNewBreach(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(null); // New entity
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2025-001');

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('creator@example.com');

        $dataBreach->expects($this->once())->method('setUpdatedBy')->with($user);

        $this->entityManager->expects($this->once())->method('persist')->with($dataBreach);
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($dataBreach, $user);

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testDelete(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(1);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2025-001');

        $this->entityManager->expects($this->once())->method('remove')->with($dataBreach);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->delete($dataBreach);
    }

    #[Test]
    public function testSubmitForAssessmentThrowsExceptionForNonDraftStatus(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getStatus')->willReturn('under_assessment');

        $user = $this->createMock(User::class);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Only draft data breaches can be submitted for assessment');

        $this->service->submitForAssessment($dataBreach, $user);
    }

    #[Test]
    public function testSubmitForAssessmentThrowsExceptionForIncompleteData(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getStatus')->willReturn('draft');
        $dataBreach->method('isComplete')->willReturn(false);
        $dataBreach->method('getCompletenessPercentage')->willReturn(50);

        $user = $this->createMock(User::class);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Data breach must be complete before assessment');

        $this->service->submitForAssessment($dataBreach, $user);
    }

    #[Test]
    public function testNotifySupervisoryAuthorityThrowsExceptionWhenNotRequired(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getRequiresAuthorityNotification')->willReturn(false);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('does not require supervisory authority notification');

        $this->service->notifySupervisoryAuthority($dataBreach, 'Authority', 'email');
    }

    #[Test]
    public function testNotifySupervisoryAuthorityThrowsExceptionWhenAlreadyNotified(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getRequiresAuthorityNotification')->willReturn(true);
        $dataBreach->method('getSupervisoryAuthorityNotifiedAt')->willReturn(new DateTime());

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Supervisory authority has already been notified');

        $this->service->notifySupervisoryAuthority($dataBreach, 'Authority', 'email');
    }

    #[Test]
    public function testNotifyDataSubjectsThrowsExceptionWhenNotRequired(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getRequiresSubjectNotification')->willReturn(false);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('does not require data subject notification');

        $this->service->notifyDataSubjects($dataBreach, 'email', 100);
    }

    #[Test]
    public function testNotifyDataSubjectsThrowsExceptionWhenAlreadyNotified(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getRequiresSubjectNotification')->willReturn(true);
        $dataBreach->method('getDataSubjectsNotifiedAt')->willReturn(new DateTime());

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Data subjects have already been notified');

        $this->service->notifyDataSubjects($dataBreach, 'email', 100);
    }

    #[Test]
    public function testCloseThrowsExceptionForInvalidStatus(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getStatus')->willReturn('draft');

        $user = $this->createMock(User::class);

        $this->expectException(InvalidStatusTransitionException::class);
        $this->expectExceptionMessage('must be in authority_notified or subjects_notified status');

        $this->service->close($dataBreach, $user);
    }

    #[Test]
    public function testCloseThrowsExceptionWhenAuthorityNotificationRequired(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getStatus')->willReturn('authority_notified');
        $dataBreach->method('getRequiresAuthorityNotification')->willReturn(true);
        $dataBreach->method('getSupervisoryAuthorityNotifiedAt')->willReturn(null);

        $user = $this->createMock(User::class);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Supervisory authority notification required before closing');

        $this->service->close($dataBreach, $user);
    }

    #[Test]
    public function testReopenThrowsExceptionForNonClosedStatus(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getStatus')->willReturn('draft');

        $user = $this->createMock(User::class);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Only closed data breaches can be reopened');

        $this->service->reopen($dataBreach, $user, 'New information received');
    }

    #[Test]
    public function testRecordNotificationDelayThrowsExceptionWhenNotOverdue(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('isAuthorityNotificationOverdue')->willReturn(false);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Notification is not overdue');

        $this->service->recordNotificationDelay($dataBreach, 'Some reason');
    }

    // -------------------------------------------------------------------------
    // X.6 gap tests: 3 remaining setStatus → LifecycleService migrations
    // -------------------------------------------------------------------------

    #[Test]
    public function testNotifySupervisoryAuthorityCallsLifecycleTransitionNotifyAuthority(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(1);
        $dataBreach->method('getRequiresAuthorityNotification')->willReturn(true);
        $dataBreach->method('getSupervisoryAuthorityNotifiedAt')->willReturn(null);
        $dataBreach->method('isAuthorityNotificationOverdue')->willReturn(false);
        $dataBreach->method('getHoursUntilAuthorityDeadline')->willReturn(24);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2026-002');

        // X.6: verify LifecycleService::transition() is called with the 'notify_authority' transition.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $dataBreach,
            'data_breach_lifecycle',
            'notify_authority',
            null,
            $this->stringContains('Art. 33'),
        );

        $result = $this->service->notifySupervisoryAuthority($dataBreach, 'BfDI', 'email');

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testNotifyDataSubjectsCallsLifecycleTransitionNotifySubjects(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(2);
        $dataBreach->method('getRequiresSubjectNotification')->willReturn(true);
        $dataBreach->method('getDataSubjectsNotifiedAt')->willReturn(null);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2026-003');

        // X.6: verify LifecycleService::transition() is called with the 'notify_subjects' transition.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $dataBreach,
            'data_breach_lifecycle',
            'notify_subjects',
            null,
            $this->stringContains('Art. 34'),
        );

        $result = $this->service->notifyDataSubjects($dataBreach, 'email', 500);

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testCloseCallsLifecycleTransitionClose(): void
    {
        $dataBreach = $this->createMock(DataBreach::class);
        $dataBreach->method('getId')->willReturn(3);
        $dataBreach->method('getStatus')->willReturn('subjects_notified');
        $dataBreach->method('getRequiresAuthorityNotification')->willReturn(false);
        $dataBreach->method('getRequiresSubjectNotification')->willReturn(false);
        $dataBreach->method('getReferenceNumber')->willReturn('DB-2026-004');

        $user = $this->createMock(User::class);
        $user->method('getEmail')->willReturn('dpo@example.test');

        // X.6: verify LifecycleService::transition() is called with the 'close' transition.
        $this->lifecycleService->expects($this->once())->method('transition')->with(
            $dataBreach,
            'data_breach_lifecycle',
            'close',
            $user,
            $this->stringContains('closed'),
        );

        $result = $this->service->close($dataBreach, $user);

        $this->assertSame($dataBreach, $result);
    }

    #[Test]
    public function testFindAllReturnsEmptyArrayWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);

        $result = $this->service->findAll();

        $this->assertSame([], $result);
    }

    #[Test]
    public function testFindAllReturnsTenantBreaches(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);

        $breaches = [
            $this->createMock(DataBreach::class),
            $this->createMock(DataBreach::class),
        ];

        $this->dataBreachRepository->method('findByTenant')
            ->willReturn($breaches);

        $result = $this->service->findAll();

        $this->assertCount(2, $result);
        $this->assertSame($breaches, $result);
    }

    #[Test]
    public function testGetDashboardStatisticsReturnsEmptyWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);

        $result = $this->service->getDashboardStatistics();

        $this->assertSame(0, $result['total']);
        $this->assertSame(0, $result['draft']);
    }

    #[Test]
    public function testCalculateComplianceScoreReturns100ForNoBreaches(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn($this->tenant);

        $this->dataBreachRepository->method('getDashboardStatistics')
            ->willReturn([
                'requires_authority_notification' => 0,
                'authority_notified' => 0,
                'completeness_rate' => 100,
            ]);
        $this->dataBreachRepository->method('findByTenant')
            ->willReturn([]);
        $this->dataBreachRepository->method('findAuthorityNotificationOverdue')
            ->willReturn([]);

        $result = $this->service->calculateComplianceScore();

        $this->assertSame(100, $result['overall_score']);
        $this->assertSame(0, $result['overdue_notifications']);
    }

    #[Test]
    public function testGetActionItemsReturnsEmptyWithoutTenant(): void
    {
        $this->tenantContext->method('getCurrentTenant')->willReturn(null);

        $result = $this->service->getActionItems();

        $this->assertSame([], $result);
    }

    #[Test]
    public function deleteWithoutFlushOnlySchedulesTheRemoval(): void
    {
        // Bulk path: BulkDeleteService owns the single flush and the audit batch.
        $entity = $this->createMock(DataBreach::class);

        $this->entityManager->expects($this->once())->method('remove')->with($entity);
        $this->entityManager->expects($this->never())->method('flush');
        $this->auditLogger->expects($this->never())->method($this->anything());

        $this->service->delete($entity, flush: false);
    }
}
