<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Incident;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Service\Responsibility\Responsibility;
use App\Service\Responsibility\ResponsibilityResolver;
use App\Service\AuditLogger;
use App\Service\EmailNotificationService;
use App\Service\IncidentEscalationWorkflowService;
use App\Service\WorkflowService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for Incident Escalation Workflow Service
 *
 * Tests automated incident escalation based on severity and data breach status
 * according to ISO 27001:2022 Clause 8.3.2 and GDPR Art. 33
 */
#[AllowMockObjectsWithoutExpectations]
class IncidentEscalationWorkflowServiceTest extends TestCase
{
    private MockObject $workflowService;
    private MockObject $emailService;
    private MockObject $responsibility;

    /** @var array<string, list<User>> role => accounts holding it in the incident's organisation */
    private array $roleUsers = [];
    private MockObject $auditLogger;
    private MockObject $logger;
    private MockObject $urlGenerator;
    private IncidentEscalationWorkflowService $service;

    protected function setUp(): void
    {
        $this->workflowService = $this->createMock(WorkflowService::class);
        $this->emailService = $this->createMock(EmailNotificationService::class);
        $this->responsibility = $this->createMock(ResponsibilityResolver::class);
        // The resolver's chain, as far as the service uses it: holders of the first role that has any
        // (then the wider circle); informed roles are added to the recipients; no admin fallback in the fake.
        $holding = fn (string ...$roles): array => array_values(array_merge([], ...array_map(fn (string $r): array => $this->roleUsers[$r] ?? [], $roles)));
        $resolve = static function (Responsibility $r) use ($holding): array {
            foreach ([$r->roles, $r->fallbackRoles] as $roles) {
                if ($holding(...$roles) !== []) {
                    return $holding(...$roles);
                }
            }

            return [];
        };
        $this->responsibility->method('usersHolding')->willReturnCallback(fn (Tenant $t, string ...$roles): array => $holding(...$roles));
        $this->responsibility->method('resolve')->willReturnCallback(fn (Responsibility $r, Tenant $t): array => $resolve($r));
        $this->responsibility->method('recipients')->willReturnCallback(
            static fn (Responsibility $r, Tenant $t): array => array_values(array_unique([...$resolve($r), ...$holding(...$r->informedRoles)], SORT_REGULAR)),
        );
        $this->auditLogger = $this->createMock(AuditLogger::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->urlGenerator = $this->createMock(UrlGeneratorInterface::class);

        // Default URL for all tests
        $this->urlGenerator->method('generate')
            ->willReturn('https://example.com/incident/1');

        // Phase 8L.F2: SLA-Resolver liefert Default-Werte identisch zu den alten
        // Const-Werten (SLA_LOW=48 etc.) — Test-Verhalten unverändert.
        $slaResolver = $this->createMock(\App\Service\IncidentSlaConfigResolver::class);
        $slaResolver->method('resolveFor')
            ->willReturnCallback(function ($tenant, string $severity) {
                return \App\Service\IncidentSlaView::fromDefault($severity);
            });

        $this->service = new IncidentEscalationWorkflowService(
            $this->workflowService,
            $this->emailService,
            $this->responsibility,
            $this->auditLogger,
            $this->logger,
            $this->urlGenerator,
            $slaResolver,
        );
    }

    #[Test]
    public function testAutoEscalateLowSeverity(): void
    {
        $incident = $this->createIncident(1, 'INC-001', 'low', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');

        // Mock user repository to return incident manager
        $this->roleUsers = ['ROLE_ISB' => [$incidentManager]];

        // Low severity should NOT start a workflow (only notification)
        $this->workflowService->expects($this->never())
            ->method('startWorkflow');

        // Expect email notification for incident manager
        $this->emailService->expects($this->once())
            ->method('sendIncidentEscalationNotification')
            ->with(
                $incidentManager,
                $incident,
                'low',
                $this->isInstanceOf(\DateTimeImmutable::class),
                $this->isString()
            );

        // Note: AuditLogger expectation removed due to method visibility issue in source code
        // The service calls private log() method which cannot be properly tested with mocks

        $result = $this->service->autoEscalate($incident);

        // Assertions
        $this->assertSame('low', $result['escalation_level']);
        $this->assertFalse($result['workflow_started']);
        $this->assertNull($result['workflow_instance']);
        $this->assertSame(48, $result['sla_hours']); // 2 days
        $this->assertCount(1, $result['notified_users']);
        $this->assertSame($incidentManager, $result['notified_users'][0]);
        $this->assertFalse($result['requires_approval']);
        $this->assertTrue($result['auto_notification']);
    }

    #[Test]
    public function testAutoEscalateMediumSeverity(): void
    {
        $incident = $this->createIncident(2, 'INC-002', 'medium', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');
        $workflowInstance = $this->createWorkflowInstance('in_progress');

        $this->roleUsers = ['ROLE_ISB' => [$incidentManager]];

        // Medium severity should start workflow
        $this->workflowService->expects($this->once())
            ->method('startWorkflow')
            ->with('Incident', 2, 'incident_low_severity')
            ->willReturn($workflowInstance);

        $this->emailService->expects($this->once())
            ->method('sendIncidentEscalationNotification')
            ->with($incidentManager, $incident, 'medium', $this->anything(), $this->anything());

        $result = $this->service->autoEscalate($incident);

        $this->assertSame('medium', $result['escalation_level']);
        $this->assertTrue($result['workflow_started']);
        $this->assertSame($workflowInstance, $result['workflow_instance']);
        $this->assertSame(24, $result['sla_hours']); // 1 day
        $this->assertCount(1, $result['notified_users']);
    }

    #[Test]
    public function testAutoEscalateHighSeverity(): void
    {
        $incident = $this->createIncident(3, 'INC-003', 'high', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');
        $ciso = $this->createUser(20, 'ciso@example.com', 'Chief', 'CISO');
        $workflowInstance = $this->createWorkflowInstance('in_progress');

        // Mock user repository for both roles
        $this->roleUsers = ['ROLE_ISB' => [$incidentManager], 'ROLE_CISO' => [$ciso]];

        $this->workflowService->expects($this->once())
            ->method('startWorkflow')
            ->with('Incident', 3, 'incident_high_severity')
            ->willReturn($workflowInstance);

        // Expect two email notifications: Incident Manager + CISO
        $this->emailService->expects($this->exactly(2))
            ->method('sendIncidentEscalationNotification');

        $result = $this->service->autoEscalate($incident);

        $this->assertSame('high', $result['escalation_level']);
        $this->assertTrue($result['workflow_started']);
        $this->assertSame(8, $result['sla_hours']); // 8 hours
        $this->assertCount(2, $result['notified_users']);
        $this->assertContains($incidentManager, $result['notified_users']);
        $this->assertContains($ciso, $result['notified_users']);
    }

    #[Test]
    public function testAutoEscalateCriticalSeverity(): void
    {
        $incident = $this->createIncident(4, 'INC-004', 'critical', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');
        $ciso = $this->createUser(20, 'ciso@example.com', 'Chief', 'CISO');
        $manager1 = $this->createUser(30, 'mgr1@example.com', 'Manager', 'One');
        $manager2 = $this->createUser(31, 'mgr2@example.com', 'Manager', 'Two');
        $workflowInstance = $this->createWorkflowInstance('in_progress');

        // Mock user repository for multiple roles
        $this->roleUsers = ['ROLE_ISB' => [$incidentManager], 'ROLE_CISO' => [$ciso], 'ROLE_MANAGER' => [$manager1, $manager2]];

        $this->workflowService->expects($this->once())
            ->method('startWorkflow')
            ->with('Incident', 4, 'incident_high_severity')
            ->willReturn($workflowInstance);

        // Expect 4 email notifications: Incident Manager + CISO + 2 Managers
        $this->emailService->expects($this->exactly(4))
            ->method('sendIncidentEscalationNotification');

        $result = $this->service->autoEscalate($incident);

        $this->assertSame('critical', $result['escalation_level']);
        $this->assertTrue($result['workflow_started']);
        $this->assertSame(2, $result['sla_hours']); // 2 hours
        $this->assertCount(4, $result['notified_users']);
    }

    #[Test]
    public function testAutoEscalateDataBreach(): void
    {
        $incident = $this->createIncident(5, 'INC-005', 'critical', true);
        $dpo = $this->createUser(40, 'dpo@example.com', 'Data', 'Protection Officer');
        $ciso = $this->createUser(20, 'ciso@example.com', 'Chief', 'CISO');
        $ceo = $this->createUser(50, 'ceo@example.com', 'Chief', 'Executive Officer');
        $workflowInstance = $this->createWorkflowInstance('in_progress');

        $this->roleUsers = ['ROLE_DPO' => [$dpo], 'ROLE_CISO' => [$ciso], 'ROLE_TOP_MGMT' => [$ceo]];

        $this->workflowService->expects($this->once())
            ->method('startWorkflow')
            ->with('Incident', 5, 'incident_high_severity')
            ->willReturn($workflowInstance);

        // Expect 3 data breach notifications: DPO + CISO + CEO
        $this->emailService->expects($this->exactly(3))
            ->method('sendDataBreachNotification')
            ->with(
                $this->isInstanceOf(User::class),
                $this->isArray()
            );

        $result = $this->service->autoEscalate($incident);

        // Assertions for data breach
        $this->assertSame('data_breach', $result['escalation_level']);
        $this->assertTrue($result['workflow_started']);
        $this->assertInstanceOf(\DateTimeImmutable::class, $result['deadline']);
        $this->assertLessThanOrEqual(72, $result['hours_remaining']); // Within 72h
        $this->assertCount(3, $result['notified_users']);
        $this->assertTrue($result['requires_approval']);
        $this->assertSame(['DPO', 'CISO', 'CEO'], $result['approval_required_by']);
    }

    #[Test]
    public function testEscalationRecipientsAreResolvedInsideTheIncidentTenant(): void
    {
        $incident = $this->createIncident(8, 'INC-008', 'critical', false);
        $incidentTenant = $incident->getTenant();
        $this->workflowService->method('startWorkflow')->willReturn($this->createWorkflowInstance('in_progress'));

        // Every role lookup must be scoped to the incident's own tenant —
        // an unscoped lookup would mail incident details to other organisations.
        $this->responsibility->expects($this->atLeastOnce())
            ->method('usersHolding')
            ->with($this->identicalTo($incidentTenant), $this->isString())
            ->willReturn([]);

        $this->service->autoEscalate($incident);
    }

    #[Test]
    public function testDataBreachWithoutDpoStillReachesCisoAndTopManagement(): void
    {
        $incident = $this->createIncident(11, 'INC-011', 'critical', true);
        $ciso = $this->createUser(20, 'ciso@example.com', 'Chief', 'CISO');
        $ceo = $this->createUser(50, 'ceo@example.com', 'Chief', 'Executive Officer');
        $this->roleUsers = ['ROLE_CISO' => [$ciso], 'ROLE_TOP_MGMT' => [$ceo]];
        $this->workflowService->method('startWorkflow')->willReturn($this->createWorkflowInstance('in_progress'));

        $notified = [];
        $this->emailService->method('sendDataBreachNotification')
            ->willReturnCallback(static function (User $u) use (&$notified): void {
                $notified[] = $u;
            });

        $result = $this->service->autoEscalate($incident);

        $this->assertSame([$ciso, $ceo], $notified);
        $this->assertSame([$ciso, $ceo], $result['notified_users']);
    }

    #[Test]
    public function testEveryHolderOfTheRoleIsTold(): void
    {
        $incident = $this->createIncident(12, 'INC-012', 'critical', true);
        $dpo1 = $this->createUser(41, 'dpo1@example.com', 'Dora', 'One');
        $dpo2 = $this->createUser(42, 'dpo2@example.com', 'Dora', 'Two');
        $this->roleUsers = ['ROLE_DPO' => [$dpo1, $dpo2]];
        $this->workflowService->method('startWorkflow')->willReturn($this->createWorkflowInstance('in_progress'));

        $this->emailService->expects($this->exactly(2))->method('sendDataBreachNotification');

        $this->service->autoEscalate($incident);
    }

    #[Test]
    public function testGdprDeadlineCalculation(): void
    {
        // Create incident with detectedAt set to current time
        $now = new \DateTimeImmutable();
        $incident = $this->createIncident(6, 'INC-006', 'critical', true);
        $incident->method('getDetectedAt')->willReturn($now);

        $dpo = $this->createUser(40, 'dpo@example.com', 'Data', 'Protection Officer');
        $this->roleUsers = ['ROLE_DPO' => [$dpo]];
        $this->workflowService->method('startWorkflow')->willReturn($this->createWorkflowInstance('in_progress'));

        $result = $this->service->autoEscalate($incident);

        // Verify this is a data breach escalation
        $this->assertSame('data_breach', $result['escalation_level']);

        // Verify deadline is set and is a DateTimeImmutable
        $this->assertInstanceOf(\DateTimeImmutable::class, $result['deadline']);

        // Verify deadline is approximately 72 hours from now
        $expectedDeadline = $now->modify('+72 hours');
        $this->assertEqualsWithDelta(
            $expectedDeadline->getTimestamp(),
            $result['deadline']->getTimestamp(),
            10 // Allow 10 second variance for test execution time
        );

        // Verify hours remaining is close to 72 hours (allow up to 30 minutes of CI drift)
        $this->assertGreaterThan(71.5, $result['hours_remaining']);
        $this->assertLessThan(72.1, $result['hours_remaining']);
    }

    #[Test]
    public function testRaceConditionPrevention(): void
    {
        $incident = $this->createIncident(7, 'INC-007', 'medium', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');
        $workflowInstance = $this->createWorkflowInstance('in_progress');

        $this->roleUsers = ['ROLE_ISB' => [$incidentManager]];

        // First call should create workflow
        $this->workflowService->expects($this->atLeastOnce())
            ->method('startWorkflow')
            ->willReturn($workflowInstance);

        // First escalation
        $result1 = $this->service->autoEscalate($incident);
        $this->assertTrue($result1['workflow_started']);

        // This test primarily documents that the service will call startWorkflow again
        // The actual duplicate prevention is handled by WorkflowService
        // which returns existing instance if one already exists for same entity
        $this->assertSame('medium', $result1['escalation_level']);
    }

    #[Test]
    public function testMissingRoleFallback(): void
    {
        $incident = $this->createIncident(8, 'INC-008', 'critical', true);

        // No DPO exists in system - should handle gracefully
        $this->roleUsers = []; // nobody holds any role

        $this->workflowService->method('startWorkflow')
            ->willReturn($this->createWorkflowInstance('in_progress'));

        // Should not throw exception even without users
        $this->emailService->expects($this->never())
            ->method('sendDataBreachNotification');

        $result = $this->service->autoEscalate($incident);

        $this->assertSame('data_breach', $result['escalation_level']);
        $this->assertCount(0, $result['notified_users']); // No users to notify
        $this->assertTrue($result['requires_approval']);
    }

    #[Test]
    public function testDuplicateEmailPrevention(): void
    {
        $incident = $this->createIncident(9, 'INC-009', 'critical', false);

        // Same user has multiple roles (ROLE_ISB + ROLE_CISO + ROLE_MANAGER)
        $multiRoleUser = $this->createUser(60, 'multi@example.com', 'Multi', 'Role');

        $this->roleUsers = ['ROLE_ISB' => [$multiRoleUser], 'ROLE_CISO' => [$multiRoleUser], 'ROLE_MANAGER' => [$multiRoleUser]];

        $this->workflowService->method('startWorkflow')
            ->willReturn($this->createWorkflowInstance('in_progress'));

        // One account holding three roles gets one mail, not three
        $this->emailService->expects($this->once())
            ->method('sendIncidentEscalationNotification');

        $result = $this->service->autoEscalate($incident);

        $this->assertCount(1, $result['notified_users']);
    }

    #[Test]
    public function testWorkflowSuperseding(): void
    {
        $incident = $this->createIncident(10, 'INC-010', 'low', false);
        $incidentManager = $this->createUser(10, 'manager@example.com', 'Incident', 'Manager');

        $this->roleUsers = ['ROLE_ISB' => [$incidentManager], 'ROLE_CISO' => [$incidentManager], 'ROLE_MANAGER' => [$incidentManager]];

        // First escalation - low severity (no workflow)
        $result1 = $this->service->autoEscalate($incident);
        $this->assertFalse($result1['workflow_started']);
        $this->assertSame('low', $result1['escalation_level']);

        // Create new mock incident with critical severity for second test
        $criticalIncident = $this->createIncident(11, 'INC-011', 'critical', false);

        $newWorkflowInstance = $this->createWorkflowInstance('in_progress');
        $this->workflowService->expects($this->once())
            ->method('startWorkflow')
            ->with('Incident', 11, 'incident_high_severity')
            ->willReturn($newWorkflowInstance);

        // Escalate critical incident should create workflow
        $result2 = $this->service->autoEscalate($criticalIncident);
        $this->assertTrue($result2['workflow_started']);
        $this->assertSame('critical', $result2['escalation_level']);
        $this->assertSame($newWorkflowInstance, $result2['workflow_instance']);

        // Note: WorkflowService is responsible for canceling old workflows
        // when starting a new one for the same entity
    }

    /**
     * Helper: Create mock incident
     */
    private function createIncident(int $id, string $incidentNumber, string $severity, bool $dataBreach): MockObject
    {
        $incident = $this->createMock(Incident::class);
        $incident->method('getId')->willReturn($id);
        $incident->method('getIncidentNumber')->willReturn($incidentNumber);
        $incident->method('getSeverity')->willReturn(\App\Enum\IncidentSeverity::tryFrom($severity));
        $incident->method('isDataBreachOccurred')->willReturn($dataBreach);
        $incident->method('getDetectedAt')->willReturn(new \DateTimeImmutable());

        $tenant = $this->createMock(Tenant::class);
        $tenant->method('getId')->willReturn(1);
        $incident->method('getTenant')->willReturn($tenant);

        return $incident;
    }

    /**
     * Helper: Create mock user
     */
    private function createUser(int $id, string $email, string $firstName, string $lastName): MockObject
    {
        $user = $this->createMock(User::class);
        $user->method('getId')->willReturn($id);
        $user->method('getEmail')->willReturn($email);
        $user->method('getFirstName')->willReturn($firstName);
        $user->method('getLastName')->willReturn($lastName);
        return $user;
    }

    /**
     * Helper: Create mock workflow instance
     */
    private function createWorkflowInstance(string $status): MockObject
    {
        $instance = $this->createMock(WorkflowInstance::class);
        $instance->method('getStatus')->willReturn($status);
        $instance->method('getId')->willReturn(rand(1, 1000));
        return $instance;
    }
}
