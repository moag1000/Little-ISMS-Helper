<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\WorkflowInstance;
use Exception;
use App\Entity\WorkflowStep;
use App\Entity\User;
use App\Entity\RiskTreatmentPlan;
use App\Enum\WorkflowInstanceStatus;
use App\Repository\UserRepository;
use Psr\Log\LoggerInterface;

/**
 * Risk Treatment Plan Approval Service
 *
 * ISO 27005:2022 Clause 8.5.7 (Risk treatment plan approval) compliant
 * ISO 27001:2022 Clause 6.1.3 (Risk treatment) compliant
 *
 * Implements automatic approval workflow for risk treatment plans based on budget thresholds.
 *
 * Approval Levels (based on budget):
 * - Low-cost (< €10k): Single approval from Risk Manager (48h SLA)
 * - Medium-cost (€10k - €50k): Risk Manager + CISO approval required (72h SLA)
 * - High-cost (> €50k): Risk Manager + CISO + Management approval required (120h SLA)
 *
 * Prerequisites:
 * - Workflow definition must exist in database with entityType='RiskTreatmentPlan'
 * - Workflow rows are written by Quick-Fix "Workflow-Definitionen abgleichen" (RegulatoryWorkflowMirror)
 *
 * Usage:
 * - Automatically triggered by WorkflowAutoTriggerListener on RiskTreatmentPlan postPersist
 * - Manual trigger: $service->requestApproval($plan)
 */
class RiskTreatmentPlanApprovalService
{
    // Cost thresholds for approval levels (in EUR)
    private const int THRESHOLD_MEDIUM = 10000;  // €10,000
    private const int THRESHOLD_HIGH = 50000;    // €50,000

    public function __construct(
        private readonly WorkflowService $workflowService,
        private readonly EmailNotificationService $emailNotificationService,
        private readonly UserRepository $userRepository,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Request approval for a risk treatment plan
     *
     * @param RiskTreatmentPlan $riskTreatmentPlan The treatment plan requiring approval
     * @return array Approval status and workflow information
     */
    public function requestApproval(RiskTreatmentPlan $riskTreatmentPlan): array
    {
        $this->logger->info('Requesting approval for risk treatment plan', [
            'plan_id' => $riskTreatmentPlan->getId(),
            'risk_id' => $riskTreatmentPlan->getRisk()?->getId(),
            'budget' => $riskTreatmentPlan->getBudget(),
        ]);

        // Determine approval level based on budget
        $approvalLevel = $this->determineApprovalLevel($riskTreatmentPlan);

        // Check if workflow already exists for this plan
        $existingWorkflow = $this->workflowService->getWorkflowInstance(
            'RiskTreatmentPlan',
            $riskTreatmentPlan->getId()
        );

        if ($existingWorkflow instanceof WorkflowInstance && in_array($existingWorkflow->getStatus(), [WorkflowInstanceStatus::Pending->value, WorkflowInstanceStatus::InProgress->value])) {
            $this->logger->info('Active workflow already exists for treatment plan', [
                'plan_id' => $riskTreatmentPlan->getId(),
                'workflow_id' => $existingWorkflow->getId(),
                'status' => $existingWorkflow->getStatus(),
            ]);

            return [
                'approval_level' => $approvalLevel,
                'workflow_started' => false,
                'reason' => 'workflow_already_active',
                'workflow_id' => $existingWorkflow->getId(),
            ];
        }

        // Start workflow using WorkflowService
        // This will look for a Workflow definition with entityType='RiskTreatmentPlan'
        try {
            $workflowInstance = $this->workflowService->startWorkflow(
                'RiskTreatmentPlan',
                $riskTreatmentPlan->getId(),
                'risk_treatment_plan_approval' // Optional: specific workflow name
            );

            if (!$workflowInstance instanceof WorkflowInstance) {
                $this->logger->warning('No workflow definition found for RiskTreatmentPlan', [
                    'plan_id' => $riskTreatmentPlan->getId(),
                ]);

                return [
                    'approval_level' => $approvalLevel,
                    'workflow_started' => false,
                    'reason' => 'no_workflow_definition',
                    'message' => 'Workflow definition for RiskTreatmentPlan not found. Run Quick-Fix "Workflow-Definitionen abgleichen".',
                ];
            }

            // Send notifications to approvers
            $this->sendApprovalNotifications($riskTreatmentPlan, $workflowInstance, $approvalLevel);

            // Log audit event
            $this->auditLogger->logCustom(
                'risk_treatment_plan_approval_requested',
                'RiskTreatmentPlan',
                $riskTreatmentPlan->getId(),
                null, // oldValues
                [
                    'approval_level' => $approvalLevel,
                    'workflow_id' => $workflowInstance->getId(),
                    'budget' => $riskTreatmentPlan->getBudget(),
                ], // newValues
                sprintf(
                    'Approval requested for treatment plan (level: %s, budget: %s)',
                    $approvalLevel,
                    $riskTreatmentPlan->getBudget()
                ) // description
            );

            $this->logger->info('Treatment plan approval workflow started', [
                'plan_id' => $riskTreatmentPlan->getId(),
                'workflow_id' => $workflowInstance->getId(),
                'approval_level' => $approvalLevel,
                'status' => $workflowInstance->getStatus(),
            ]);

            return [
                'approval_level' => $approvalLevel,
                'workflow_started' => true,
                'workflow_id' => $workflowInstance->getId(),
                'status' => $workflowInstance->getStatus(),
            ];

        } catch (Exception $e) {
            $this->logger->error('Failed to start treatment plan approval workflow', [
                'plan_id' => $riskTreatmentPlan->getId(),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'approval_level' => $approvalLevel,
                'workflow_started' => false,
                'reason' => 'workflow_start_failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Determine approval level based on budget
     *
     * @return string Approval level (low_cost, medium_cost, high_cost)
     */
    private function determineApprovalLevel(RiskTreatmentPlan $riskTreatmentPlan): string
    {
        $budget = $riskTreatmentPlan->getBudget() ? (float)$riskTreatmentPlan->getBudget() : 0;

        if ($budget >= self::THRESHOLD_HIGH) {
            return 'high_cost'; // > €50k: Management approval required
        } elseif ($budget >= self::THRESHOLD_MEDIUM) {
            return 'medium_cost'; // €10k - €50k: CISO approval required
        }

        return 'low_cost'; // < €10k: Risk Manager only
    }

    /**
     * Send approval notifications to workflow approvers
     */
    private function sendApprovalNotifications(
        RiskTreatmentPlan $riskTreatmentPlan,
        WorkflowInstance $workflowInstance,
        string $approvalLevel
    ): void {
        // Get current step approver
        $currentStep = $workflowInstance->getCurrentStep();
        if (!$currentStep instanceof WorkflowStep) {
            return;
        }

        $assignedUsers = $currentStep->getApproverUsers();
        $assignedRole = $currentStep->getApproverRole();

        // Send to specific users if assigned
        if ($assignedUsers && is_array($assignedUsers)) {
            // Restricted to the plan's organisation: step user ids are plain
            // integers and must never reach another tenant's users.
            foreach ($this->userRepository->findByIdsInTenant($assignedUsers, $riskTreatmentPlan->getTenant()) as $user) {
                $this->sendNotificationToUser($riskTreatmentPlan, $user, $approvalLevel);
            }
        }

        // Send to all users with assigned role
        if ($assignedRole) {
            // @role-lookup-ok: the role is the step row's approver_role, written only from the YAML that Gate 82 checks
            $roleUsers = $this->userRepository->findByRoleInTenant($assignedRole, $riskTreatmentPlan->getTenant());
            foreach ($roleUsers as $roleUser) {
                $this->sendNotificationToUser($riskTreatmentPlan, $roleUser, $approvalLevel);
            }
        }
    }

    /**
     * Send notification email to a specific user
     */
    private function sendNotificationToUser(
        RiskTreatmentPlan $riskTreatmentPlan,
        User $user,
        string $approvalLevel
    ): void {
        try {
            $this->emailNotificationService->sendGenericNotification(
                new \Symfony\Component\Translation\TranslatableMessage('emails.subject.treatment_plan_approval', [], 'emails'),
                'emails/treatment_plan_approval_notification.html.twig',
                [
                    'plan' => $riskTreatmentPlan,
                    'user' => $user,
                    'approval_level' => $approvalLevel,
                    'budget' => $riskTreatmentPlan->getBudget(),
                ],
                [$user->getEmail()],
            );

            $this->logger->info('Approval notification sent', [
                'plan_id' => $riskTreatmentPlan->getId(),
                'user_email' => $user->getEmail(),
            ]);

        } catch (Exception $e) {
            $this->logger->error('Failed to send approval notification', [
                'plan_id' => $riskTreatmentPlan->getId(),
                'user_email' => $user->getEmail(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
