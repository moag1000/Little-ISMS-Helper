<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\User;
use App\Entity\WorkflowInstance;
use App\Entity\WorkflowStep;
use App\Enum\WorkflowInstanceStatus;
use App\Lifecycle\AutomaticCloseRefusal;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Repository\WorkflowInstanceRepository;
use App\Service\Notification\SlaDeadlineWatcher;
use App\Service\WorkflowService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityNotFoundException;
use Exception;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Process Time-Based Workflow Auto-Progression
 *
 * This command handles two concerns:
 *
 * 1. Time-based auto-progression: workflow steps with `autoProgressConditions.type = "time_based"`
 *    are progressed once their configured delay (e.g. "24 hours") has elapsed since the step
 *    became active. The field-completion auto-progression (Doctrine-event-driven) is handled
 *    automatically by {@see \App\Lifecycle\EventListener\FieldCompletionAutoTransition} on every
 *    flush(); this command is only needed for the time-delay variant.
 *
 * 2. SLA deadline monitoring: first retries SLA clocks the flush-time spawner could not
 *    start ({@see \App\Service\Notification\SlaDeadlineMonitorRetry}, idempotent), then
 *    ticks {@see \App\Service\Notification\SlaDeadlineWatcher} to fire approaching-deadline
 *    and missed-deadline notifications across all tenants.
 *
 * Time-based steps are approved through {@see WorkflowService::moveToNextStep()} with the
 * workflow initiator as acting user, flagged as automatic. An automatic approval never
 * satisfies four-eyes (FourEyesValidator, reason code `automatic_actor`): when approving the
 * step would close the workflow through the four-eyes `approve` transition (last step, or only
 * notification steps follow), the step stays pending for a human approver. That is reported
 * as a notice, not as an error — it is the expected state until someone approves.
 *
 * Example workflow step metadata:
 * {
 *   "autoProgressConditions": {
 *     "type": "time_based",
 *     "delay": "24 hours"
 *   }
 * }
 *
 * Recommended cron: every 15 minutes
 */
#[AsCommand(
    name: 'app:process-timed-workflows',
    description: 'Process time-based workflow auto-progression (run via cron)'
)]
class ProcessTimedWorkflowsCommand extends Command
{
    public function __construct(
        private readonly WorkflowInstanceRepository $workflowInstanceRepository,
        private readonly WorkflowService $workflowService,
        private readonly EntityManagerInterface $entityManager,
        private readonly SlaDeadlineWatcher $slaDeadlineWatcher,
        private readonly ?\App\Service\TenantContext $tenantContext = null,
        private readonly ?\App\Service\Notification\SlaDeadlineMonitorRetry $slaMonitorRetry = null,
        private readonly ?\App\Doctrine\EntityManagerRecovery $entityManagerRecovery = null,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would be processed without making changes')
            ->setHelp(
                <<<'HELP'
This command processes time-based workflow auto-progression AND SLA deadline monitoring.

<info>Time-Based Auto-Progression:</info>
Workflow steps can be configured to auto-progress after a time delay.
This is useful for:
  • Notification steps that auto-close after acknowledgment period
  • Review steps with automatic escalation after timeout
  • Compliance steps with mandatory waiting periods

<info>SLA Deadline Monitoring (Sprint 7A — F3 Wave 2):</info>
In addition to workflow progression, this command first starts SLA clocks whose
creation failed when the record was saved (idempotent retry, only for deadlines
still ahead), then ticks the SlaDeadlineWatcher for every active tenant. The watcher:
  • Fires approaching-deadline notifications at configured checkpoints (hours before deadline)
  • Marks overdue SlaDeadlineMonitor records as 'missed' and emits critical notifications
  • Covers GDPR Art. 33 (72h), DORA Art. 19 (4h after classification, max. 24h / 72h / 1mo), NIS2 Art. 23 (24h/72h/1mo),
    and ISO 27001 Cl. 10.1 corrective-action 30d deadlines

<info>Examples:</info>
  # Process time-based workflows + tick SLA watcher
  <comment>php bin/console app:process-timed-workflows</comment>

  # Dry run (see what would be processed; SLA watcher skipped in dry-run)
  <comment>php bin/console app:process-timed-workflows --dry-run</comment>

<info>Cron Setup:</info>
Add to crontab to run every 15 minutes:
  <comment>0,15,30,45 * * * * cd /path/to/app && php bin/console app:process-timed-workflows</comment>

<info>Step Metadata Example:</info>
{
  "autoProgressConditions": {
    "type": "time_based",
    "delay": "24 hours"
  }
}
A time-based step whose approval would close the workflow (last step, or
only notification steps follow) is not auto-approved when the final approval
is four-eyes: it stays pending for a human approver and is listed as a notice.
HELP
            );
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');

        if ($dryRun) {
            $io->note('DRY RUN MODE - No changes will be made');
        }

        $io->title('Time-Based Workflow Processor');

        // Get all active workflow instances
        $activeWorkflows = $this->workflowInstanceRepository->findBy([ // @phpstan-ignore tenant.unscopedBackgroundQuery (scheduler: advances the running workflows of every organisation, each in its own record)
            'status' => WorkflowInstanceStatus::InProgress->value,
        ]);

        if (empty($activeWorkflows)) {
            $io->success('No active workflows to process');

            // The SLA clocks do not depend on workflows: tick them anyway.
            return $this->runSlaMonitoring($io, (bool) $dryRun);
        }

        $io->text(sprintf('Found %d active workflow(s)', count($activeWorkflows)));

        $processed = 0;
        $awaitingFourEyes = [];
        $skipped = 0;
        $escalated = 0;
        $errors = [];

        // The loop pins each instance's organisation; an exception must never
        // leave a tenant pinned for the SLA watcher or the next caller in this process.
        $restoreContext = $this->tenantContext?->capture();
        try {
            foreach ($activeWorkflows as $workflowInstance) {
                // No request: pin the instance's organisation (lifecycle guards, tenant filter).
                $this->tenantContext?->setCurrentTenant($workflowInstance->getTenant());
                $currentStep = $workflowInstance->getCurrentStep();

                if (!$currentStep) {
                    continue; // No current step
                }

                // A step row removed since the instance started (legacy DB workflow) must not
                // abort the run for every other instance.
                try {
                    $currentStep->getName();
                } catch (EntityNotFoundException) {
                    $io->warning(sprintf('Workflow #%d points at a missing step, skipped.', $workflowInstance->getId()));
                    $skipped++;
                    continue;
                }

                // Check for SLA breaches and escalation (GDPR 72h deadline)
                $slaStatus = $this->checkSLAStatus($workflowInstance);
                if ($slaStatus === 'escalate') {
                    $io->text(sprintf(
                        '  ⚠️  ESCALATING: %s (Step: %s) - SLA threshold reached',
                        $workflowInstance->getWorkflow()->getName(),
                        $currentStep->getName()
                    ));

                    if (!$dryRun) {
                        try {
                            $this->escalateWorkflow($workflowInstance, $currentStep);
                            $escalated++;
                        } catch (Exception $e) {
                            $errors[] = sprintf(
                                'Error escalating workflow #%d: %s',
                                $workflowInstance->getId(),
                                $e->getMessage()
                            );
                        }
                    } else {
                        $escalated++;
                    }
                    continue; // Don't auto-progress, escalation takes priority
                }

                // Check if step has time-based auto-progression
                if (!$this->shouldAutoProgressByTime($workflowInstance, $currentStep)) {
                    $skipped++;
                    continue;
                }

                // Automatic approval never satisfies four-eyes: a step whose
                // approval would close the workflow stays pending (notice, not error).
                try {
                    $this->workflowService->assertAutomaticApprovalAllowed($workflowInstance, $currentStep);
                } catch (FourEyesRequiredException $e) {
                    $awaitingFourEyes[] = $this->awaitingFourEyesLine($workflowInstance, $currentStep, $e);
                    continue;
                }

                $io->text(sprintf(
                    '  ✓ Auto-progressing: %s (Step: %s)',
                    $workflowInstance->getWorkflow()->getName(),
                    $currentStep->getName()
                ));

                if (!$dryRun) {
                    try {
                        $user = $workflowInstance->getInitiatedBy();

                        if (!$user) {
                            $errors[] = sprintf(
                                'Workflow #%d has no initiator - cannot auto-progress',
                                $workflowInstance->getId()
                            );
                            continue;
                        }

                        $this->approveByTime($workflowInstance, $currentStep, $user);

                        $processed++;
                    } catch (\Throwable $e) {
                        // Refused at transition time (rolled back in approveByTime):
                        // four-eyes or a lifecycle guard → waits for a human (notice).
                        if (AutomaticCloseRefusal::isRefusal($e)) {
                            $awaitingFourEyes[] = $this->awaitingFourEyesLine($workflowInstance, $currentStep, $e);
                            continue;
                        }
                        $errors[] = sprintf(
                            'Error processing workflow #%d: %s',
                            $workflowInstance->getId(),
                            $e->getMessage()
                        );
                    }
                } else {
                    $processed++;
                }
            }
        } finally {
            if ($restoreContext !== null) {
                $restoreContext();
            }
        }

        $io->newLine();
        $io->horizontalTable(
            ['Metric', 'Count'],
            [
                ['Total Active Workflows', count($activeWorkflows)],
                ['Auto-Progressed', $processed],
                ['Awaiting human approval', count($awaitingFourEyes)],
                ['Escalated (SLA Breach)', $escalated],
                ['Skipped', $skipped],
                ['Errors', count($errors)],
            ]
        );

        if ($awaitingFourEyes !== []) {
            $io->note('Not approved automatically — needs a human approver:');
            $io->listing($awaitingFourEyes);
        }

        if (!empty($errors)) {
            $io->error('Errors encountered:');
            $io->listing($errors);
            return Command::FAILURE;
        }

        if ($dryRun && $processed > 0) {
            $io->warning(sprintf('DRY RUN: Would have auto-progressed %d workflow(s)', $processed));
        } elseif ($processed > 0) {
            $io->success(sprintf('Successfully auto-progressed %d workflow(s)', $processed));
        } else {
            $io->success('No workflows needed time-based auto-progression');
        }

        return $this->runSlaMonitoring($io, (bool) $dryRun);
    }

    /**
     * SLA part of the run: spawn retry (best effort), then the deadline
     * watcher. Runs on every invocation — also when no workflow is active —
     * because the regulatory clocks do not depend on workflows.
     */
    private function runSlaMonitoring(SymfonyStyle $io, bool $dryRun): int
    {
        // --- SLA Deadline Watcher --------------------------------
        if ($dryRun) {
            $io->note('SLA Deadline Watcher: skipped in dry-run mode');
        } else {
            $io->section('SLA Deadline Monitor');

            // Retry SLA clocks the flush-time spawner could not start. Best
            // effort: its failure must never switch off the deadline watcher
            // below (GDPR 72h, NIS2, DORA notifications for every tenant).
            try {
                $retried = $this->slaMonitorRetry?->spawnMissing() ?? 0;
                if ($retried > 0) {
                    $io->note(sprintf('Started %d missing SLA monitor(s) (spawn retry)', $retried));
                }
            } catch (\Throwable $e) {
                $io->warning(sprintf('SLA monitor spawn retry failed (watcher continues): %s', $e->getMessage()));
            }
            // A failed flush closes the EntityManager; the watcher needs a usable one.
            if (!$this->entityManager->isOpen()) {
                $this->entityManagerRecovery?->recover();
            }

            try {
                $slaResult = $this->slaDeadlineWatcher->tickAll();

                $io->horizontalTable(
                    ['Metric', 'Count'],
                    [
                        ['Approaching checkpoint notifications', $slaResult['approached']],
                        ['Deadlines marked missed',              $slaResult['missed']],
                        ['Tenant errors',                        count($slaResult['errors'])],
                    ],
                );

                if (!empty($slaResult['errors'])) {
                    $io->warning('SLA watcher encountered errors:');
                    $io->listing($slaResult['errors']);
                } else {
                    $io->success('SLA deadline watcher completed without errors');
                }
            } catch (\Throwable $e) {
                $io->error(sprintf('SLA deadline watcher failed: %s', $e->getMessage()));
                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }

    /**
     * Check if workflow step should auto-progress based on time delay
     */
    private function shouldAutoProgressByTime(WorkflowInstance $workflowInstance, WorkflowStep $step): bool
    {
        $metadata = $step->getMetadata();

        if (!$metadata || !isset($metadata['autoProgressConditions'])) {
            return false;
        }

        $conditions = $metadata['autoProgressConditions'];

        if (!isset($conditions['type']) || $conditions['type'] !== 'time_based') {
            return false;
        }

        if (!isset($conditions['delay'])) {
            return false; // No delay specified
        }

        // Check if step has been active long enough
        $stepStartTime = $this->getStepStartTime($workflowInstance, $step);

        if (!$stepStartTime) {
            return false; // Cannot determine when step started
        }

        $delayString = $conditions['delay'];
        $requiredDelay = $this->parseDelay($delayString);

        if (!$requiredDelay) {
            return false; // Invalid delay format
        }

        $now = new DateTimeImmutable();
        $elapsed = $now->getTimestamp() - $stepStartTime->getTimestamp();

        return $elapsed >= $requiredDelay;
    }

    /**
     * Get the time when current step started
     */
    private function getStepStartTime(WorkflowInstance $workflowInstance, WorkflowStep $step): ?DateTimeImmutable
    {
        // The current step became active when the previous step was approved;
        // history entries are written for the step that was completed, so the
        // latest approval of ANOTHER step marks the start of this one.
        $history = $workflowInstance->getApprovalHistory() ?? [];

        foreach (array_reverse($history) as $entry) {
            if (
                in_array($entry['action'] ?? null, ['approved', 'auto_approved'], true)
                && ($entry['step_id'] ?? null) !== $step->getId()
                && isset($entry['timestamp'])
            ) {
                return new DateTimeImmutable($entry['timestamp']);
            }
        }

        // No step approved yet: the step has been active since the workflow started
        return $workflowInstance->getStartedAt();
    }

    /**
     * Parse delay string (e.g., "24 hours", "2 days") into seconds
     */
    private function parseDelay(string $delayString): ?int
    {
        // Parse format: "X hours", "X days", "X minutes"
        if (preg_match('/^(\d+)\s+(hour|hours|day|days|minute|minutes)$/i', $delayString, $matches)) {
            $amount = (int)$matches[1];
            $unit = strtolower($matches[2]);

            return match (true) {
                str_starts_with($unit, 'minute') => $amount * 60,
                str_starts_with($unit, 'hour') => $amount * 3600,
                str_starts_with($unit, 'day') => $amount * 86400,
                default => null,
            };
        }

        return null;
    }

    private function awaitingFourEyesLine(
        WorkflowInstance $workflowInstance,
        WorkflowStep $step,
        \Throwable $cause,
    ): string {
        return sprintf(
            'Workflow #%d %s (Step: %s) — %s',
            (int) $workflowInstance->getId(),
            (string) $workflowInstance->getWorkflow()?->getName(),
            (string) $step->getName(),
            AutomaticCloseRefusal::describe($cause),
        );
    }

    /**
     * Approve a time-based step and activate the next one, as an automatic
     * actor: a closing four-eyes approval is refused (FourEyesRequiredException)
     * and the attempt is rolled back.
     */
    private function approveByTime(WorkflowInstance $workflowInstance, WorkflowStep $step, User $user): void
    {
        $comment = sprintf(
            'Step automatically approved after time delay of %s',
            (string) ($step->getMetadata()['autoProgressConditions']['delay'] ?? '?'),
        );

        // A refusal further down (e.g. a closing notification step whose
        // four-eyes `approve` has no approver) must not leave this
        // instance's progress in memory: the next instance's flush would
        // persist it. Same pattern as WorkflowService::approveStep().
        $snapshot = $workflowInstance->captureProgress();
        try {
            $this->recordTimeBasedApproval($workflowInstance, $step, $user, $comment);
        } catch (\Throwable $e) {
            $workflowInstance->restoreProgress($snapshot);
            throw $e;
        }

        $this->entityManager->flush();
    }

    private function recordTimeBasedApproval(
        WorkflowInstance $workflowInstance,
        WorkflowStep $step,
        User $user,
        string $comment,
    ): void {
        $workflowInstance->addApprovalHistoryEntry([
            'step_id' => $step->getId(),
            'step_name' => $step->getName(),
            'action' => 'auto_approved',
            'approver_id' => $user->getId(),
            'approver_name' => $user->getFirstName() . ' ' . $user->getLastName(),
            'comments' => $comment,
            'timestamp' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
            'auto_progression' => true,
            'trigger' => 'time_based',
        ]);
        $workflowInstance->addCompletedStep($step->getId());

        $nextStep = $this->workflowService->moveToNextStep($workflowInstance, $user, $comment, automatic: true);
        if ($nextStep instanceof WorkflowStep) {
            $this->workflowService->handleStepAssignment($workflowInstance, $nextStep, automatic: true);
        }
    }

    /**
     * Check SLA status for workflow instance
     *
     * For GDPR Data Breach workflows (72h deadline):
     * - Escalate at 60h (12h before deadline)
     * - Alert at 48h (warning threshold)
     *
     * @return string 'escalate', 'warning', or 'ok'
     */
    private function checkSLAStatus(WorkflowInstance $workflowInstance): string
    {
        $workflow = $workflowInstance->getWorkflow();
        $metadata = $workflow->getMetadata() ?? [];

        // Check if workflow has SLA enforcement enabled
        if (!isset($metadata['slaEnforcement']) || !$metadata['slaEnforcement']) {
            return 'ok';
        }

        // Get workflow SLA deadline (in hours)
        $slaDeadlineHours = $metadata['slaDeadlineHours'] ?? null;
        if (!$slaDeadlineHours) {
            return 'ok'; // No SLA deadline configured
        }

        // Get escalation threshold (default: 12h before deadline)
        $escalationThresholdHours = $metadata['escalationThresholdHours'] ?? ($slaDeadlineHours - 12);

        // Calculate elapsed time since workflow start
        $startedAt = $workflowInstance->getStartedAt();
        if (!$startedAt) {
            return 'ok';
        }

        $now = new DateTimeImmutable();
        $elapsedHours = ($now->getTimestamp() - $startedAt->getTimestamp()) / 3600;

        // Check escalation threshold
        if ($elapsedHours >= $escalationThresholdHours) {
            return 'escalate';
        }

        // Warning at 2/3 of deadline
        $warningThreshold = $slaDeadlineHours * 2 / 3;
        if ($elapsedHours >= $warningThreshold) {
            return 'warning';
        }

        return 'ok';
    }

    /**
     * Escalate workflow to management/board
     *
     * For GDPR Data Breach: escalate to board if 60h elapsed without resolution
     */
    private function escalateWorkflow(WorkflowInstance $workflowInstance, WorkflowStep $step): void
    {
        $workflow = $workflowInstance->getWorkflow();
        $metadata = $workflow->getMetadata() ?? [];

        // Get escalation target role
        $escalationRole = $metadata['escalationRole'] ?? 'ROLE_ADMIN';

        // Add escalation entry to approval history
        $workflowInstance->addApprovalHistoryEntry([
            'step_id' => $step->getId(),
            'step_name' => $step->getName(),
            'action' => 'escalated',
            'escalation_role' => $escalationRole,
            'comments' => sprintf(
                'SLA threshold exceeded - escalated to %s (%.1f hours elapsed)',
                $escalationRole,
                ($this->getElapsedHours($workflowInstance))
            ),
            'timestamp' => new DateTimeImmutable()->format('Y-m-d H:i:s'),
            'auto_escalation' => true,
            'trigger' => 'sla_enforcement',
        ]);

        // BACKLOG: Send escalation notification to users with $escalationRole.
        // Requires injecting EmailNotificationService into this command and querying
        // UserRepository::findByRoleInTenant($escalationRole, $workflowInstance->getTenant()).
        // EmailNotificationService::sendGenericNotification() is the target method.
        // Not implemented here to avoid constructor changes without full test coverage.

        $this->entityManager->flush();
    }

    /**
     * Get elapsed hours since workflow start
     */
    private function getElapsedHours(WorkflowInstance $workflowInstance): float
    {
        $startedAt = $workflowInstance->getStartedAt();
        if (!$startedAt) {
            return 0.0;
        }

        $now = new DateTimeImmutable();
        return ($now->getTimestamp() - $startedAt->getTimestamp()) / 3600;
    }
}
