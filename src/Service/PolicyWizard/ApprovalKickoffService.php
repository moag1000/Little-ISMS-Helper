<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\User;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Service\AuditLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * Policy wizard — approval kickoff for bulk runs.
 *
 * Every freshly generated policy of a full run is submitted for review in the one
 * document lifecycle (`document_lifecycle`: draft → in_review). Who approves and publishes is
 * decided there: a policy document is approved by the CISO or top management
 * ({@see \App\Entity\Document::transitionRoles()}), publishing needs the second person
 * (four eyes). A single-topic (targeted) run ends as a draft and takes the same steps by hand.
 *
 * Until 2026-12 a second, hand-written approval chain ("Policy Approval (W3)", a workflow row
 * only the CLI seeder `app:seed-policy-approval-workflow` wrote) ran beside it, and a run on an
 * instance without that seed skipped the approval without notice. That chain and the seeder are
 * gone; running chains of the old kind finish through `WorkflowService` unchanged.
 *
 * A failed submission is logged as an error and does not stop the run: the policy stays a draft,
 * which the compliance check "policy approval completed" counts as not approved.
 */
final class ApprovalKickoffService
{
    private const string AUDIT_TAG = 'policy-approval';
    private const string LIFECYCLE = 'document_lifecycle';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly LifecycleTransitionInterface $lifecycle,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Submits the policy for review. Returns false when nothing was submitted (sandbox or targeted run,
     * policy no longer a draft, or the transition was refused).
     */
    public function kickoff(Document $document, User $initiator): bool
    {
        $run = $document->getGeneratedFromWizardRun();
        if ($run !== null && $run->getMode() !== WizardStepKeys::MODE_FULL) {
            // Sandbox (§6.4) never persists approval state; a targeted run (one topic) hands the
            // person a draft to read first and submit themselves.
            return false;
        }
        if ($document->getStatus() !== 'draft') {
            return false;
        }

        try {
            $this->lifecycle->transition(
                $document,
                self::LIFECYCLE,
                'submit_for_review',
                $initiator,
                'Policy wizard run',
            );
        } catch (Throwable $error) {
            $this->logger->error('PolicyWizard ApprovalKickoff: submit for review refused, policy stays a draft', [
                'document_id' => $document->getId(),
                'wizard_run_id' => $run?->getId(),
                'error' => $error->getMessage(),
            ]);

            return false;
        }

        $this->auditLogger->logCustom(
            action: 'policy_approval_kickoff',
            entityType: 'Document',
            entityId: $document->getId(),
            oldValues: null,
            newValues: [
                'wizard_run_id' => $run?->getId(),
                'initiator_id' => $initiator->getId(),
                'current_status' => 'in_review',
                'tag' => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] Document #%d submitted for review by the policy wizard',
                self::AUDIT_TAG,
                $document->getId() ?? 0,
            ),
        );

        return true;
    }
}
