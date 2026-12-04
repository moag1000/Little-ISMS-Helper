<?php

declare(strict_types=1);

namespace App\Service;

use App\Http\PublicUrlGenerator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use App\Enum\IncidentSeverity;
use App\Enum\SlaDeadlineType;
use DateMalformedStringException;
use DateTimeImmutable;
use App\Entity\WorkflowInstance;
use App\Entity\Incident;
use App\Entity\User;
use App\Entity\Tenant;
use App\Service\Responsibility\Responsibility;
use App\Service\Responsibility\ResponsibilityResolver;
use App\Workflow\Loader\RegulatoryWorkflowLoader;
use Psr\Log\LoggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Incident Escalation Workflow Service
 *
 * ISO 27001:2022 Clause 8.3.2 (Incident response) compliant
 * GDPR/DSGVO Art. 33 + BDSG § 42 (72h breach notification) compliant
 *
 * Implements automatic incident escalation based on severity:
 * - Low/Medium: Incident Manager notification (automatic)
 * - High: Incident Manager + CISO notification (automatic)
 * - Critical: Full escalation → Incident Manager + CISO + Management (automatic)
 * - Data Breach: Automatic GDPR 72h workflow with DPO + CISO + CEO approval required
 *
 * Features:
 * - Automatic escalation based on incident severity
 * - GDPR 72h breach notification workflow
 * - Role-based notification to appropriate stakeholders
 * - SLA tracking for incident response times
 * - Audit trail for compliance
 *
 * Escalation Levels:
 * - Level 1 (Low/Medium): Incident Manager handles
 * - Level 2 (High): CISO involved for oversight
 * - Level 3 (Critical): Management notification required
 * - Level 4 (Data Breach): DPO + Regulatory compliance workflow
 */
class IncidentEscalationWorkflowService
{
    // Escalation thresholds based on ISO 27035-2:2016
    private const IncidentSeverity SEVERITY_LOW = IncidentSeverity::Low;
    private const IncidentSeverity SEVERITY_MEDIUM = IncidentSeverity::Medium;
    private const IncidentSeverity SEVERITY_HIGH = IncidentSeverity::High;
    private const IncidentSeverity SEVERITY_CRITICAL = IncidentSeverity::Critical;


    /**
     * Regulatory approval chain per escalation level (config/workflows/regulatory). Until S15 the
     * service started chains by legacy names ('Critical Incident Response', …) that only the CLI
     * seeder `app:seed-incident-workflows` ever wrote: on an instance without that seed no response
     * approval started. The data breach itself (GDPR Art. 33) runs its own chain on the DataBreach
     * record; the incident's response follows the high/critical chain.
     */
    private const array ESCALATION_WORKFLOWS = [
        'data_breach' => 'incident_high_severity',
        'critical' => 'incident_high_severity',
        'high' => 'incident_high_severity',
        'medium' => 'incident_low_severity',
    ];

    public function __construct(
        private readonly WorkflowService $workflowService,
        private readonly EmailNotificationService $emailNotificationService,
        private readonly ResponsibilityResolver $responsibility,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        // Public address (DEFAULT_URI), never the request's Host header — App\Http\PublicUrlGenerator.
        #[Autowire(service: PublicUrlGenerator::class)]
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly IncidentSlaConfigResolver $slaResolver,
        private readonly ?RegulatoryWorkflowLoader $workflowLoader = null,
    ) {
    }

    /**
     * SLA aus Tenant-Config für gegebene Severity. Fällt auf
     * hardcoded Default zurück wenn Tenant oder Config fehlt.
     */
    private function getSlaHours(Incident $incident, string $severity): int
    {
        $tenant = $incident->getTenant();
        if (!$tenant instanceof \App\Entity\Tenant) {
            return \App\Entity\IncidentSlaConfig::DEFAULTS[$severity] ?? 24;
        }
        return $this->slaResolver->resolveFor($tenant, $severity)->responseHours;
    }

    /**
     * Automatically escalate incident based on severity and breach status
     *
     * Called when new incident is created or severity changes
     *
     * @param Incident $incident The incident to escalate
     * @return array Escalation status and workflow information
     */
    public function autoEscalate(Incident $incident): array
    {
        $this->logger->info('Auto-escalating incident', [
            'incident_id' => $incident->getId(),
            'incident_number' => $incident->getIncidentNumber(),
            'severity' => $incident->getSeverity()?->value,
            'data_breach' => $incident->isDataBreachOccurred(),
        ]);

        // Check if data breach - highest priority
        if ($incident->isDataBreachOccurred()) {
            return $this->escalateDataBreach($incident);
        }

        // Escalate based on severity
        return match ($incident->getSeverity()) {
            self::SEVERITY_CRITICAL => $this->escalateCritical($incident),
            self::SEVERITY_HIGH => $this->escalateHigh($incident),
            self::SEVERITY_MEDIUM => $this->escalateMedium($incident),
            self::SEVERITY_LOW => $this->escalateLow($incident),
            default => $this->escalateLow($incident),
        };
    }

    /**
     * Escalate data breach incident - GDPR 72h compliance
     *
     * ISO 27001:2022 Clause 8.3.2 + GDPR Art. 33 + BDSG § 42
     */
    private function escalateDataBreach(Incident $incident): array
    {
        $this->logger->critical('Data breach detected - initiating GDPR 72h workflow', [
            'incident_id' => $incident->getId(),
            'detected_at' => $incident->getDetectedAt()?->format('Y-m-d H:i:s'),
        ]);

        // Calculate 72h deadline
        $detectedAt = $incident->getDetectedAt() ?? new DateTimeImmutable();
        $deadline = DateTimeImmutable::createFromInterface($detectedAt)->modify('+' . SlaDeadlineType::GdprNotification72h->durationHours() . ' hours');

        // Calculate time remaining
        $now = new DateTimeImmutable();
        $hoursRemaining = ($deadline->getTimestamp() - $now->getTimestamp()) / 3600;

        // DPO, then CISO and top management; the latter two also when nobody is DPO
        $recipients = $this->breachRecipients($incident);

        // Create workflow instance for breach notification approval
        $workflowInstance = $this->workflowService->startWorkflow(
            'Incident',
            $incident->getId(),
            self::ESCALATION_WORKFLOWS['data_breach']
        );

        if (!$workflowInstance instanceof WorkflowInstance) {
            $this->logger->warning('No workflow found for Data Breach Notification', [
                'incident_id' => $incident->getId(),
            ]);
        }

        // Send immediate notifications
        $this->notifyDataBreach($incident, $recipients, $deadline);

        // Audit log
        $this->auditLogger->logCustom(
            'incident_escalation',
            'data_breach_workflow_started',
            $incident->getId(),
            null,
            [
                'incident_number' => $incident->getIncidentNumber(),
                'deadline' => $deadline->format('Y-m-d H:i:s'),
                'hours_remaining' => round($hoursRemaining, 1),
                'notified' => array_map(static fn (User $u): ?string => $u->getEmail(), $recipients),
                'dpo_assigned' => $this->holding($incident, 'ROLE_DPO') !== [],
            ]
        );

        return [
            'escalation_level' => 'data_breach',
            'workflow_started' => $workflowInstance instanceof WorkflowInstance,
            'workflow_instance' => $workflowInstance,
            'deadline' => $deadline,
            'hours_remaining' => round($hoursRemaining, 1),
            'notified_users' => $recipients,
            'requires_approval' => true,
            'approval_required_by' => ['DPO', 'CISO', 'CEO'],
        ];
    }

    /**
     * Escalate critical severity incident
     *
     * Notifies: Incident Manager + CISO + Management
     */
    private function escalateCritical(Incident $incident): array
    {
        $this->logger->error('Critical incident escalation', [
            'incident_id' => $incident->getId(),
            'incident_number' => $incident->getIncidentNumber(),
        ]);

        // Find responsible roles
        $recipients = self::distinct(
            $this->incidentManagers($incident),
            $this->cisos($incident),
            $this->managers($incident),
        );

        // Calculate SLA deadline
        $slaDeadline = new DateTimeImmutable()->modify('+' . $this->getSlaHours($incident, 'critical') . ' hours');

        // Create workflow for critical incident response
        $workflowInstance = $this->workflowService->startWorkflow(
            'Incident',
            $incident->getId(),
            self::ESCALATION_WORKFLOWS['critical']
        );

        if (!$workflowInstance instanceof WorkflowInstance) {
            $this->logger->warning('No workflow found for Critical Incident Response', [
                'incident_id' => $incident->getId(),
            ]);
        }

        // Generate incident URL for email
        $incidentUrl = $this->urlGenerator->generate(
            'app_incident_show',
            ['id' => $incident->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // Send notifications
        $notifiedUsers = [];
        foreach ($recipients as $recipient) {
            $this->emailNotificationService->sendIncidentEscalationNotification($recipient, $incident, 'critical', $slaDeadline, $incidentUrl);
            $notifiedUsers[] = $recipient;
        }

        // Audit log
        $this->auditLogger->logCustom(
            'incident_escalation',
            'critical_incident_escalated',
            $incident->getId(),
            null,
            [
                'incident_number' => $incident->getIncidentNumber(),
                'sla_deadline' => $slaDeadline->format('Y-m-d H:i:s'),
                'notified_count' => count($notifiedUsers),
            ]
        );

        return [
            'escalation_level' => 'critical',
            'workflow_started' => $workflowInstance instanceof WorkflowInstance,
            'workflow_instance' => $workflowInstance,
            'sla_deadline' => $slaDeadline,
            'sla_hours' => $this->getSlaHours($incident, 'critical'),
            'notified_users' => $notifiedUsers,
            'requires_approval' => false,
            'auto_notification' => true,
        ];
    }

    /**
     * Escalate high severity incident
     *
     * Notifies: Incident Manager + CISO
     */
    private function escalateHigh(Incident $incident): array
    {
        $this->logger->warning('High severity incident escalation', [
            'incident_id' => $incident->getId(),
            'incident_number' => $incident->getIncidentNumber(),
        ]);

        $recipients = self::distinct($this->incidentManagers($incident), $this->cisos($incident));

        $slaDeadline = new DateTimeImmutable()->modify('+' . $this->getSlaHours($incident, 'high') . ' hours');

        // Create workflow for high severity response
        $workflowInstance = $this->workflowService->startWorkflow(
            'Incident',
            $incident->getId(),
            self::ESCALATION_WORKFLOWS['high']
        );

        if (!$workflowInstance instanceof WorkflowInstance) {
            $this->logger->warning('No workflow found for High Severity Incident', [
                'incident_id' => $incident->getId(),
            ]);
        }

        // Generate incident URL for email
        $incidentUrl = $this->urlGenerator->generate(
            'app_incident_show',
            ['id' => $incident->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $notifiedUsers = [];
        foreach ($recipients as $recipient) {
            $this->emailNotificationService->sendIncidentEscalationNotification($recipient, $incident, 'high', $slaDeadline, $incidentUrl);
            $notifiedUsers[] = $recipient;
        }

        $this->auditLogger->logCustom(
            'incident_escalation',
            'high_incident_escalated',
            $incident->getId(),
            null,
            [
                'incident_number' => $incident->getIncidentNumber(),
                'sla_deadline' => $slaDeadline->format('Y-m-d H:i:s'),
            ]
        );

        return [
            'escalation_level' => 'high',
            'workflow_started' => $workflowInstance instanceof WorkflowInstance,
            'workflow_instance' => $workflowInstance,
            'sla_deadline' => $slaDeadline,
            'sla_hours' => $this->getSlaHours($incident, 'high'),
            'notified_users' => $notifiedUsers,
            'requires_approval' => false,
            'auto_notification' => true,
        ];
    }

    /**
     * Escalate medium severity incident
     *
     * Notifies: Incident Manager
     */
    private function escalateMedium(Incident $incident): array
    {
        $incidentManagers = $this->incidentManagers($incident);
        $slaDeadline = new DateTimeImmutable()->modify('+' . $this->getSlaHours($incident, 'medium') . ' hours');

        $workflowInstance = $this->workflowService->startWorkflow(
            'Incident',
            $incident->getId(),
            self::ESCALATION_WORKFLOWS['medium']
        );

        if (!$workflowInstance instanceof WorkflowInstance) {
            $this->logger->warning('No workflow found for Medium Severity Incident', [
                'incident_id' => $incident->getId(),
            ]);
        }

        // Generate incident URL for email
        $incidentUrl = $this->urlGenerator->generate(
            'app_incident_show',
            ['id' => $incident->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        foreach ($incidentManagers as $recipient) {
            $this->emailNotificationService->sendIncidentEscalationNotification($recipient, $incident, 'medium', $slaDeadline, $incidentUrl);
        }

        $this->auditLogger->logCustom(
            'incident_escalation',
            'medium_incident_escalated',
            $incident->getId(),
            null,
            ['incident_number' => $incident->getIncidentNumber()]
        );

        return [
            'escalation_level' => 'medium',
            'workflow_started' => $workflowInstance instanceof WorkflowInstance,
            'workflow_instance' => $workflowInstance,
            'sla_deadline' => $slaDeadline,
            'sla_hours' => $this->getSlaHours($incident, 'medium'),
            'notified_users' => $incidentManagers,
            'requires_approval' => false,
            'auto_notification' => true,
        ];
    }

    /**
     * Escalate low severity incident
     *
     * Notifies: Incident Manager (low priority)
     */
    private function escalateLow(Incident $incident): array
    {
        $incidentManagers = $this->incidentManagers($incident);
        $slaDeadline = new DateTimeImmutable()->modify('+' . $this->getSlaHours($incident, 'low') . ' hours');

        // Generate incident URL for email
        $incidentUrl = $this->urlGenerator->generate(
            'app_incident_show',
            ['id' => $incident->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        // No workflow for low severity - just track SLA
        foreach ($incidentManagers as $recipient) {
            $this->emailNotificationService->sendIncidentEscalationNotification($recipient, $incident, 'low', $slaDeadline, $incidentUrl);
        }

        $this->auditLogger->logCustom(
            'incident_escalation',
            'low_incident_logged',
            $incident->getId(),
            null,
            ['incident_number' => $incident->getIncidentNumber()]
        );

        return [
            'escalation_level' => 'low',
            'workflow_started' => false,
            'workflow_instance' => null,
            'sla_deadline' => $slaDeadline,
            'sla_hours' => $this->getSlaHours($incident, 'low'),
            'notified_users' => $incidentManagers,
            'requires_approval' => false,
            'auto_notification' => true,
        ];
    }

    /**
     * Send the data breach notification to everybody the 72h duty names.
     *
     * @param list<User> $recipients
     */
    private function notifyDataBreach(Incident $incident, array $recipients, DateTimeImmutable $deadline): void
    {
        $incidentUrl = $this->urlGenerator->generate(
            'app_incident_show',
            ['id' => $incident->getId()],
            UrlGeneratorInterface::ABSOLUTE_URL
        );

        $context = [
            'incident' => $incident,
            'deadline' => $deadline,
            'deadline_formatted' => $deadline->format('d.m.Y H:i'),
            'hours_remaining' => round(($deadline->getTimestamp() - time()) / 3600, 1),
            'incident_url' => $incidentUrl,
        ];

        if ($recipients === []) {
            $this->logger->critical('Data breach 72h notification reached nobody: no DPO, CISO or top management', [
                'incident_id' => $incident->getId(),
            ]);
        }

        foreach ($recipients as $recipient) {
            $this->emailNotificationService->sendDataBreachNotification($recipient, $context);
        }
    }

    /**
     * Who is told about a data breach (GDPR Art. 33, 72 h): the DPO, the CISO and top
     * management — every holder, not the first hit. Without a DPO the other two still
     * get it; the gap itself shows in "Mein Tag" ({@see \App\Service\Privacy\DpoUnassignedSource}).
     * Last resort when none of the three exists is the admins (told, not asked to act:
     * the mail is information, the role steps stay reserved).
     *
     * @return list<User>
     */
    private function breachRecipients(Incident $incident): array
    {
        $tenant = $this->tenantOf($incident);
        if (!$tenant instanceof Tenant) {
            return [];
        }
        $users = $this->responsibility->recipients(
            Responsibility::roles('ROLE_DPO')
                ->thenRoles('ROLE_CISO', 'ROLE_TOP_MGMT')
                ->alsoInform('ROLE_CISO', 'ROLE_TOP_MGMT'),
            $tenant,
        );

        return $users !== [] ? $users : $this->responsibility->usersHolding($tenant, 'ROLE_ADMIN');
    }

    /**
     * The incident manager: whoever the incident names as responsible (or their deputy),
     * else the ISB, else the CISO — the resolver's chain, not "first user with a role".
     *
     * @return list<User>
     */
    private function incidentManagers(Incident $incident): array
    {
        $tenant = $this->tenantOf($incident);

        return $tenant instanceof Tenant ? $this->responsibility->resolve(
            Responsibility::holders($incident->getResponsiblePerson())->orRoles('ROLE_ISB')->thenRoles('ROLE_CISO'),
            $tenant,
        ) : [];
    }

    /** @return list<User> */
    private function cisos(Incident $incident): array
    {
        return $this->holding($incident, 'ROLE_CISO');
    }

    /** @return list<User> */
    private function managers(Incident $incident): array
    {
        return $this->holding($incident, 'ROLE_MANAGER');
    }

    /** @return list<User> */
    private function holding(Incident $incident, string $role): array
    {
        $tenant = $this->tenantOf($incident);

        return $tenant instanceof Tenant ? $this->responsibility->usersHolding($tenant, $role) : [];
    }

    /** Escalation mails carry incident details: never look outside the incident's organisation. */
    private function tenantOf(Incident $incident): ?Tenant
    {
        return $incident->getTenant();
    }

    /**
     * @param list<User> ...$groups
     * @return list<User> each user once
     */
    private static function distinct(array ...$groups): array
    {
        $unique = [];
        foreach ($groups as $group) {
            foreach ($group as $user) {
                $unique[$user->getId() ?? spl_object_id($user)] ??= $user;
            }
        }

        return array_values($unique);
    }

    /**
     * Check if incident requires immediate escalation
     */
    public function requiresImmediateEscalation(Incident $incident): bool
    {
        if ($incident->isDataBreachOccurred()) {
            return true;
        }
        return $incident->getSeverity() === self::SEVERITY_CRITICAL;
    }

    /**
     * Get escalation status for an incident
     */
    public function getEscalationStatus(Incident $incident): array
    {
        $workflowInstance = $this->workflowService->getWorkflowInstance('Incident', $incident->getId());

        if (!$workflowInstance instanceof WorkflowInstance) {
            return [
                'has_active_workflow' => false,
                'escalation_level' => null,
            ];
        }

        return [
            'has_active_workflow' => true,
            'escalation_level' => $this->determineEscalationLevel($incident),
            'workflow_instance' => $workflowInstance,
            'workflow_status' => $workflowInstance->getStatus(),
            'current_step' => $workflowInstance->getCurrentStep()?->getName(),
            'due_date' => $workflowInstance->getDueDate(),
            'is_overdue' => $workflowInstance->isOverdue(),
        ];
    }

    /**
     * Determine escalation level based on incident properties
     */
    private function determineEscalationLevel(Incident $incident): string
    {
        if ($incident->isDataBreachOccurred()) {
            return 'data_breach';
        }

        return match ($incident->getSeverity()) {
            self::SEVERITY_CRITICAL => 'critical',
            self::SEVERITY_HIGH => 'high',
            self::SEVERITY_MEDIUM => 'medium',
            default => 'low',
        };
    }

    /**
     * Generate escalation preview without actually triggering workflows
     *
     * Shows users what will happen BEFORE they create/update an incident,
     * so they understand workflow implications.
     *
     * @param Incident $incident Incident object (can be unsaved)
     * @return array Preview information
     *  - escalation_level: escalation level (data_breach, critical, high, medium, low)
     *  - workflow_started: whether a workflow was started
     *  - workflow_instance: workflow instance (if workflow was started)
     *  - hours_remaining: hours remaining until SLA deadline
     *  - notified_users: notified users (if workflow was started)
     *  - requires_approval: whether approval is required
     *  - approval_required_by: roles required for approval (if approval is required)
     *  - auto_notification: whether notifications are sent automatically
     *
     * @throws DateMalformedStringException
     */
    public function previewEscalation(Incident $incident): array
    {
        $severity = $incident->getSeverity();
        $isDataBreach = $incident->isDataBreachOccurred();
        $escalationLevel = $this->determineEscalationLevel($incident);

        // Determine workflow name based on escalation level
        $workflowKey = self::ESCALATION_WORKFLOWS[$escalationLevel] ?? null;
        $workflowName = $workflowKey === null
            ? null
            : ($this->workflowLoader?->getRegulatoryMetadata($workflowKey)['title'] ?? $workflowKey);

        // Determine if escalation will occur
        $willEscalate = in_array($severity, [self::SEVERITY_MEDIUM, self::SEVERITY_HIGH, self::SEVERITY_CRITICAL]) || $isDataBreach;

        // Get SLA hours
        $slaHours = match ($escalationLevel) {
            'data_breach' => $this->getSlaHours($incident, 'breach'),
            'critical' => $this->getSlaHours($incident, 'critical'),
            'high' => $this->getSlaHours($incident, 'high'),
            'medium' => $this->getSlaHours($incident, 'medium'),
            default => $this->getSlaHours($incident, 'low'),
        };

        // Build SLA description
        $slaDescription = match ($escalationLevel) {
            'data_breach' => 'Immediate response required (1 hour)',
            'critical' => 'Response within 2 hours',
            'high' => 'Response within 8 hours',
            'medium' => 'Response within 24 hours (1 day)',
            default => 'Response within 48 hours (2 days)',
        };

        // Determine notified roles and get actual users
        $notifiedRoles = [];
        $notifiedUsers = [];

        if ($isDataBreach) {
            $notifiedRoles = ['DPO', 'CISO', 'CEO'];
            $notifiedUsers = $this->breachRecipients($incident);
        } elseif ($severity === self::SEVERITY_CRITICAL) {
            $notifiedRoles = ['Incident Manager', 'CISO', 'Management'];
            $notifiedUsers = self::distinct(
                $this->incidentManagers($incident),
                $this->cisos($incident),
                $this->managers($incident),
            );
        } elseif ($severity === self::SEVERITY_HIGH) {
            $notifiedRoles = ['Incident Manager', 'CISO'];
            $notifiedUsers = self::distinct($this->incidentManagers($incident), $this->cisos($incident));
        } elseif ($severity === self::SEVERITY_MEDIUM) {
            $notifiedRoles = ['Incident Manager'];
            $notifiedUsers = $this->incidentManagers($incident);
        }

        // GDPR deadline calculation
        $gdprDeadline = null;
        if ($isDataBreach) {
            $detectedAt = $incident->getDetectedAt() ?? new DateTimeImmutable();
            $gdprDeadline = DateTimeImmutable::createFromInterface($detectedAt)->modify('+' . SlaDeadlineType::GdprNotification72h->durationHours() . ' hours');
        }

        // Approval requirements
        $requiresApproval = $isDataBreach;
        $approvalSteps = [];
        if ($isDataBreach) {
            $approvalSteps = [
                ['name' => 'DPO Review', 'role' => 'Data Protection Officer'],
                ['name' => 'CISO Approval', 'role' => 'Chief Information Security Officer'],
                ['name' => 'CEO Final Approval', 'role' => 'Chief Executive Officer'],
            ];
        }

        // Estimated completion time
        $estimatedCompletionTime = match ($escalationLevel) {
            'data_breach' => '72 hours (GDPR compliance required)',
            'critical' => '2-4 hours with immediate management attention',
            'high' => '8-24 hours with senior oversight',
            'medium' => '1-2 days standard process',
            default => '2-3 days standard process',
        };

        return [
            'will_escalate' => $willEscalate,
            'escalation_level' => $escalationLevel,
            'workflow_name' => $workflowName,
            'notified_roles' => $notifiedRoles,
            'notified_users' => $notifiedUsers,
            'sla_hours' => $slaHours,
            'sla_description' => $slaDescription,
            'is_gdpr_breach' => $isDataBreach,
            'gdpr_deadline' => $gdprDeadline,
            'requires_approval' => $requiresApproval,
            'approval_steps' => $approvalSteps,
            'estimated_completion_time' => $estimatedCompletionTime,
        ];
    }
}
