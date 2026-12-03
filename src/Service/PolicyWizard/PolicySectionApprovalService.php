<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\DocumentSection;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Entity\WorkflowInstance;
use App\Enum\WorkflowInstanceStatus;
use App\Lifecycle\EventListener\FourEyesValidator;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\DocumentSectionRepository;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\EmailNotificationService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Throwable;

/**
 * PolicySectionApprovalService
 *
 * Drives the privacy-section sub-workflow `privacy-section-approval`
 * defined in `docs/plans/policy-wizard/06-dpo-input.md` §0.A.
 *
 * Public surface:
 *
 *   - approve()  : DPO sign-off → DocumentSection.status = approved.
 *                  When ALL gated sections of the host Document are
 *                  approved AND the host workflow is at the
 *                  `top_mgmt_signoff` step, advances the host workflow
 *                  to `published`.
 *   - reject()   : DPO veto → DocumentSection.status = rejected,
 *                  rationale required (Art. 38(3) audit-trail).
 *
 * Every transition emits an audit-log entry tagged with
 * `policy-section-approval` so the per-section history is queryable
 * separately from the host-document workflow history.
 */
final class PolicySectionApprovalService
{
    private const string AUDIT_TAG = 'policy-section-approval';
    private const string SECTION_LIFECYCLE = 'document_section_lifecycle';
    private const string WORKFLOW_INSTANCE_LIFECYCLE = 'workflow_instance_lifecycle';
    private const string HOST_RELEASE_REASON = 'All gated policy sections approved';

    /**
     * tenant-setting key holding the org-level GDPR-scope
     * marker. When `true` the tenant processes personal data of natural
     * persons and the DPO role MUST be in the approval chain. When
     * `false`/missing, BSI-pure tenants still load `dpo`-roled templates
     * but the resolver gracefully falls back to a CISO sign-off so the
     * gate never deadlocks.
     */
    public const string SETTING_GDPR_SUBJECT = 'org.is_gdpr_subject';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DocumentSectionRepository $sectionRepository,
        private readonly AuditLogger $auditLogger,
        private readonly LifecycleTransitionInterface $lifecycle,
        private readonly ?UserRepository $userRepository = null,
        private readonly LoggerInterface $logger = new NullLogger(),
        private readonly ?GenerationApprovalElapsedGuard $elapsedGuard = null,
        private readonly ?EmailNotificationService $emailNotificationService = null,
        private readonly ?TopicApproverRoleResolver $topicApproverRoleResolver = null,
        // Pre-flight for the host release (see approve()). Always autowired
        // in the container; null only in unit fixtures that do not exercise
        // the host release — then the refusal surfaces from the transition.
        private readonly ?FourEyesValidator $fourEyesValidator = null,
    ) {
    }

    /**
     * Approver-Role Validation per Topic.
     *
     * Validates that $approver carries a role recommended for the
     * Document's topic (resolved via the host
     * {@see Document::getGeneratedFromTemplate()}). Emits ONE of three
     * audit-events:
     *
     *  - `policy_wizard.approver_role_match`            (strict_match)
     *  - `policy_wizard.approver_role_weak_match_warning` (weak_match)
     *  - `policy_wizard.approver_role_mismatch_warning` (mismatch)
     *
     * NOT blocking — the wizard-starter is allowed to overrule the
     * recommendation (e.g. a Top-Mgmt user formally approves a
     * Cryptography Policy after the CISO already vetted it). The audit
     * trail provides the "warum DIESER Approver fuer DIESES Topic"
     * defence required by the External-Auditor walkthrough.
     *
     * Defensive: silent no-op when no resolver is wired (legacy DI
     * graphs / unit fixtures without TopicApproverRoleResolver) — the
     * security contract is "approval still proceeds" anyway, the audit
     * trail simply lacks the role-match event.
     */
    public function assertApproverRoleMatch(DocumentSection $section, User $approver): ?ApproverMatchResult
    {
        if ($this->topicApproverRoleResolver === null) {
            return null;
        }

        $topicKey = $this->resolveTopicKey($section);
        $result = $this->topicApproverRoleResolver->validateApproverForTopic($approver, $topicKey);

        $document = $section->getDocument();
        $payload = $result->toAuditPayload() + [
            'section_key'       => $section->getSectionKey(),
            'document_id'       => $document?->getId(),
            'approver_user_id'  => $approver->getId(),
            'tag'               => self::AUDIT_TAG,
        ];

        if ($result->isStrictMatch()) {
            $this->auditLogger->logCustom(
                action: 'policy_wizard.approver_role_match',
                entityType: 'DocumentSection',
                entityId: $section->getId(),
                oldValues: null,
                newValues: $payload,
                description: sprintf(
                    '[%s] Approver role STRICT-MATCH for section "%s" (document #%d, topic "%s", approver #%d)',
                    self::AUDIT_TAG,
                    $section->getSectionKey() ?? '?',
                    $document?->getId() ?? 0,
                    $topicKey ?? '?',
                    $approver->getId() ?? 0,
                ),
            );
        } elseif ($result->isWeakMatch()) {
            $this->auditLogger->logCustom(
                action: 'policy_wizard.approver_role_weak_match_warning',
                entityType: 'DocumentSection',
                entityId: $section->getId(),
                oldValues: null,
                newValues: $payload,
                description: sprintf(
                    '[%s] Approver role WEAK-MATCH for section "%s" (document #%d, topic "%s", approver #%d) — broad-authority role used in lieu of topic-specialist',
                    self::AUDIT_TAG,
                    $section->getSectionKey() ?? '?',
                    $document?->getId() ?? 0,
                    $topicKey ?? '?',
                    $approver->getId() ?? 0,
                ),
            );
        } else {
            $this->auditLogger->logCustom(
                action: 'policy_wizard.approver_role_mismatch_warning',
                entityType: 'DocumentSection',
                entityId: $section->getId(),
                oldValues: null,
                newValues: $payload,
                description: sprintf(
                    '[%s] Approver role MISMATCH WARNING for section "%s" (document #%d, topic "%s", approver #%d) — wizard-starter overruled the recommendation',
                    self::AUDIT_TAG,
                    $section->getSectionKey() ?? '?',
                    $document?->getId() ?? 0,
                    $topicKey ?? '?',
                    $approver->getId() ?? 0,
                ),
            );
        }

        return $result;
    }

    /**
     * Resolve the topic key for the host Document. Uses the linked
     * PolicyTemplate where available; falls back to the section-key
     * itself so off-template sections (test fixtures / ad-hoc renders)
     * still receive a defensible audit-event.
     */
    private function resolveTopicKey(DocumentSection $section): ?string
    {
        $document = $section->getDocument();
        if ($document instanceof Document) {
            $template = $document->getGeneratedFromTemplate();
            if ($template !== null) {
                $topic = $template->getTopic();
                if (is_string($topic) && $topic !== '') {
                    return $topic;
                }
            }
        }
        return $section->getSectionKey();
    }

    /**
     * DPO signs off the section. Idempotent: re-approving an already-
     * approved section is a no-op (returns silently).
     *
     * @throws \App\Exception\InvalidArgument\InvalidArgumentException if the section is in `rejected`
     *         state and not first reset to `draft` via a save.
     * @throws FourEyesRequiredException when this sign-off would release the
     *         host workflow but $approver may not grant the host's four-eyes
     *         `approve` (e.g. they initiated it). Nothing is written then —
     *         neither the section nor the host change.
     */
    public function approve(DocumentSection $section, User $approver): void
    {
        if ($section->isApproved()) {
            return;
        }

        if ($section->getStatus() === DocumentSection::STATUS_REJECTED) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(
                'Cannot approve a section in `rejected` state — section must be edited '
                . 'and re-saved (back to draft) before re-approval.',
            );
        }

        // Art. 38(3) self-approval prohibition: the user
        // who authored the section content MUST NOT be the user who
        // signs it off. Throws InvalidArgumentException on violation.
        $this->assertNotSelfApproval($section, $approver);

        // If this sign-off releases the host workflow, its four-eyes
        // `approve` must succeed too. Check it BEFORE touching the section:
        // the section transition flushes, so a host refusal afterwards
        // would leave the section approved and the host stuck at the gate
        // with nothing left to re-trigger the release. Runs before the
        // role-match audit event so a refused sign-off leaves no trace.
        $releasedHost = $this->findHostReleasedBy($section);
        if ($releasedHost !== null && $this->fourEyesValidator !== null) {
            $this->fourEyesValidator->assertSatisfied(
                $releasedHost,
                self::WORKFLOW_INSTANCE_LIFECYCLE,
                'approve',
                [
                    'user' => $releasedHost->getInitiatedBy(),
                    'reason' => self::HOST_RELEASE_REASON,
                    'four_eyes_approver' => $approver,
                    // The fixed release reason is not a user-documented
                    // offline counter-signature: no single-approver escape.
                    'four_eyes_self_approval_escape' => false,
                ],
            );
        }

        // Approver-Role Validation per Topic: emits one of three audit-events
        // (match / weak-match / mismatch) so the external auditor can answer
        // "warum DIESER Approver fuer DIESES Topic". S28 (F-11): a mismatch
        // refuses the sign-off — the warning alone let anybody sign.
        $match = $this->assertApproverRoleMatch($section, $approver);
        if ($match !== null && $match->isMismatch()) {
            throw new \Symfony\Component\Security\Core\Exception\AccessDeniedException(sprintf(
                'The approver does not hold a role that signs off sections of topic "%s" (S28).',
                $this->resolveTopicKey($section) ?? '?',
            ));
        }

        // audit-defang gap #2 — generation-to-approval min-elapsed
        // gate. Blocks the same-second approval anti-pattern by
        // requiring a plausible reading window between Document
        // generation and DPO sign-off (`docs/plans/policy-wizard/
        // persona-reviews/06-external-auditor-review.md` lines 175-178).
        // Optional: when the guard is not wired (legacy DI graphs /
        // unit fixtures) we fall through to the old behaviour.
        if ($this->elapsedGuard !== null) {
            $document = $section->getDocument();
            if ($document instanceof Document) {
                $this->elapsedGuard->assertMinimumElapsed($document, $approver);
            }
        }

        $previousStatus = $section->getStatus();
        $section->setApprovedAt(new DateTimeImmutable());
        $section->setApprovedByUser($approver);
        // Clear any prior rejection metadata so the audit trail reads
        // cleanly after a draft → dpo_sign_off → approved cycle.
        $section->setRejectedAt(null);
        $section->setRejectedByUser(null);
        $section->setRejectionReason(null);

        // once a `dpo`-roled section receives sign-off the
        // CISO must be locked out of further edits. `joint`/`ciso` rows
        // also lock so a re-edit can never silently mutate signed-off
        // evidence.
        $this->lockSectionForCisoEdits($section);

        $this->entityManager->persist($section);
        // draft|dpo_sign_off → approved; LifecycleService flushes.
        $this->lifecycle->transition($section, self::SECTION_LIFECYCLE, 'approve', $approver);

        $this->auditLogger->logCustom(
            action: 'section_approved',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: ['status' => $previousStatus],
            newValues: [
                'status' => DocumentSection::STATUS_APPROVED,
                'section_key' => $section->getSectionKey(),
                'document_id' => $section->getDocument()?->getId(),
                'approver_id' => $approver->getId(),
                'tag' => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] DPO approved privacy section "%s" of document #%d',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $section->getDocument()?->getId() ?? 0,
            ),
        );

        $this->maybeAdvanceHostWorkflow($section, $approver);
    }

    /**
     * DPO veto. Rationale is mandatory — Art. 38(3) needs a positive
     * audit-trail of WHY the DPO blocked publication.
     */
    public function reject(DocumentSection $section, User $approver, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(
                'A rejection reason is mandatory (GDPR Art. 38(3) audit-trail requirement).',
            );
        }

        // Idempotent: vetoing an already-rejected section is a no-op (the
        // first veto and its rationale stay on record).
        if ($section->getStatus() === DocumentSection::STATUS_REJECTED) {
            return;
        }

        // same self-approval prohibition applies to vetoes.
        // An author cannot use their own veto power on the same section.
        $this->assertNotSelfApproval($section, $approver);

        $previousStatus = $section->getStatus();
        $section->setRejectedAt(new DateTimeImmutable());
        $section->setRejectedByUser($approver);
        $section->setRejectionReason($reason);
        // Clear any approved-flags so the row reflects the latest state.
        $section->setApprovedAt(null);
        $section->setApprovedByUser(null);
        // DPO veto reverts the section to a re-editable
        // state; the author / CISO must rework the content before another
        // sign-off attempt.
        $section->setEditLocked(false);

        $this->entityManager->persist($section);
        $this->lifecycle->transition($section, self::SECTION_LIFECYCLE, 'reject', $approver, $reason);

        $this->auditLogger->logCustom(
            action: 'section_rejected',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: ['status' => $previousStatus],
            newValues: [
                'status' => DocumentSection::STATUS_REJECTED,
                'section_key' => $section->getSectionKey(),
                'document_id' => $section->getDocument()?->getId(),
                'rejected_by_id' => $approver->getId(),
                'reason' => $reason,
                'tag' => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] DPO REJECTED privacy section "%s" of document #%d — %s',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $section->getDocument()?->getId() ?? 0,
                mb_substr($reason, 0, 120),
            ),
        );

        // Notify the Document owner (or wizard-run starter as
        // fallback) of the rejection so the rework cycle starts immediately
        // instead of waiting for the next inbox poll. ISB review
        // "Bulk-approval ergonomics" #2 (07-phase4-sprint-reconciliation.md
        // line 232).
        $this->notifyRejectionTarget($section, $approver, $reason);
    }

    /**
     * Record a witness/co-signature on the host WorkflowInstance
     * of the given section. Used when DPO + CISO jointly sign off a
     * privacy section: the primary approver runs through {@see approve()},
     * the co-signatory is recorded here against the host workflow.
     *
     * Returns false (no-op) when no host WorkflowInstance is wired (test
     * fixtures / ad-hoc renders) so the rejection path is not blocked.
     *
     * Spec: docs/plans/policy-wizard/07-phase4-sprint-reconciliation.md
     *       lines 302-304 (CISO "What's missing" Witnessing).
     */
    public function recordWitness(DocumentSection $section, User $witness): bool
    {
        $document = $section->getDocument();
        if (!$document instanceof Document) {
            return false;
        }

        $hostInstance = $this->entityManager->getRepository(WorkflowInstance::class)
            ->findOneBy([
                'entityType' => 'Document',
                'entityId'   => $document->getId(),
            ]);
        if (!$hostInstance instanceof WorkflowInstance) {
            return false;
        }

        $existing = $hostInstance->getWitnessUser();
        if ($existing instanceof User && $existing->getId() !== $witness->getId()) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf(
                'WorkflowInstance #%d already witnessed by user #%d — refusing to overwrite (audit-trail immutability).',
                $hostInstance->getId() ?? 0,
                $existing->getId() ?? 0,
            ));
        }
        if ($existing instanceof User && $existing->getId() === $witness->getId()) {
            return true;
        }

        $witnessedAt = new DateTimeImmutable();
        $hostInstance->setWitnessUser($witness);
        $hostInstance->setWitnessedAt($witnessedAt);
        $hostInstance->addApprovalHistoryEntry([
            'event'           => 'witness_recorded',
            'witness_user_id' => $witness->getId(),
            'witnessed_at'    => $witnessedAt->format(\DateTimeInterface::ATOM),
            'document_id'     => $document->getId(),
            'section_key'     => $section->getSectionKey(),
            'tag'             => self::AUDIT_TAG,
        ]);
        $this->entityManager->persist($hostInstance);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            action: 'section_witness_recorded',
            entityType: 'WorkflowInstance',
            entityId: $hostInstance->getId(),
            oldValues: null,
            newValues: [
                'witness_user_id' => $witness->getId(),
                'witnessed_at'    => $witnessedAt->format(\DateTimeInterface::ATOM),
                'document_id'     => $document->getId(),
                'section_key'     => $section->getSectionKey(),
                'tag'             => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] DPO/CISO witness recorded for section "%s" of document #%d (workflow #%d)',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $document->getId() ?? 0,
                $hostInstance->getId() ?? 0,
            ),
        );

        return true;
    }

    /**
     * If every gated section has reached `approved` AND the host
     * workflow is parked at `top_mgmt_signoff`, advance the host to
     * `published`.
     *
     * The check is intentionally defensive: when no host WorkflowInstance
     * exists (test fixtures, ad-hoc renders), we silently skip — the
     * approval still persisted and the audit-log entry was written.
     */
    private function maybeAdvanceHostWorkflow(DocumentSection $section, User $finalApprover): void
    {
        $document = $section->getDocument();
        if (!$document instanceof Document) {
            return;
        }

        if (!$this->sectionRepository->allSectionsApproved($document)) {
            return;
        }

        $hostInstance = $this->findParkedHost($document);
        if (!$hostInstance instanceof WorkflowInstance) {
            return;
        }

        $previousStatus = $hostInstance->getStatus();
        $hostInstance->setCompletedAt(new DateTimeImmutable());
        $hostInstance->addApprovalHistoryEntry([
            'event'      => 'privacy_section_gate_released',
            'document'   => $document->getId(),
            'released_at' => (new DateTimeImmutable())->format(DATE_ATOM),
            'tag'        => self::AUDIT_TAG,
        ]);
        $this->entityManager->persist($hostInstance);

        // in_progress → approved through workflow_instance_lifecycle. The
        // transition is four-eyes: the initiator requested the approval,
        // the user who signed off the last gated section grants it.
        $this->lifecycle->transition(
            $hostInstance,
            self::WORKFLOW_INSTANCE_LIFECYCLE,
            'approve',
            $hostInstance->getInitiatedBy(),
            self::HOST_RELEASE_REASON,
            $finalApprover,
            allowSelfApprovalEscape: false,
        );

        $this->auditLogger->logCustom(
            action: 'host_workflow_advanced',
            entityType: 'WorkflowInstance',
            entityId: $hostInstance->getId(),
            oldValues: ['status' => $previousStatus],
            newValues: [
                'status'       => WorkflowInstanceStatus::Approved->value,
                'document_id'  => $document->getId(),
                'next_state'   => 'published',
                'tag'          => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] Host workflow advanced after all gated sections approved (document #%d)',
                self::AUDIT_TAG,
                $document->getId(),
            ),
        );
    }

    /**
     * The host workflow that approving $section would release: every OTHER
     * section of the document is already approved and the host is parked
     * at the gate (see findParkedHost()). Null when this sign-off releases
     * nothing.
     */
    private function findHostReleasedBy(DocumentSection $section): ?WorkflowInstance
    {
        $document = $section->getDocument();
        if (!$document instanceof Document) {
            return null;
        }

        foreach ($this->sectionRepository->findByDocument($document) as $other) {
            $isThisSection = $other === $section
                || ($other->getId() !== null && $other->getId() === $section->getId());
            if (!$isThisSection && !$other->isApproved()) {
                return null;
            }
        }

        return $this->findParkedHost($document);
    }

    /**
     * The document's host WorkflowInstance when it is running and parked at
     * `top_mgmt_signoff` / the privacy-section gate (spec §0.A.2 step 5).
     * Pending, approved, rejected or cancelled instances are never released.
     */
    private function findParkedHost(Document $document): ?WorkflowInstance
    {
        $hostInstance = $this->entityManager->getRepository(WorkflowInstance::class)
            ->findOneBy([
                'entityType' => 'Document',
                'entityId'   => $document->getId(),
            ]);
        if (!$hostInstance instanceof WorkflowInstance) {
            return null;
        }

        $currentStep = $hostInstance->getCurrentStep();
        if ($currentStep === null) {
            return null;
        }

        $stepName = strtolower($currentStep->getName() ?? '');
        if (!str_contains($stepName, 'top_mgmt_signoff')
            && !str_contains($stepName, 'top-mgmt-signoff')
            && !str_contains($stepName, 'top mgmt signoff')
            && !str_contains($stepName, 'privacy_section_gate')
        ) {
            return null;
        }

        if ($hostInstance->getStatus() !== WorkflowInstanceStatus::InProgress->value) {
            return null;
        }

        return $hostInstance;
    }

    /**
     * once a section is signed off, set the `editLocked`
     * flag so the CISO can no longer rework it. Idempotent on already-
     * locked rows. The DPO is exempt: {@see assertSectionEditable} treats
     * ROLE_DPO actors as authorised regardless of the flag, and the same
     * voter routes "DPO re-edit" through {@see reopenForDpoEdit} which
     * clears the lock and re-opens the section.
     */
    public function lockSectionForCisoEdits(DocumentSection $section): void
    {
        if ($section->isEditLocked()) {
            return;
        }
        $section->setEditLocked(true);
        $this->entityManager->persist($section);
        // Caller (approve()) flushes downstream — we avoid an extra
        // flush here so the audit-log entry sits in the same UoW.
    }

    /**
     * guard called by the section editor controller before
     * accepting any save from a non-DPO actor. CISO/Top-Mgmt edits raise
     * {@see LockedSectionException}; DPO edits pass through (and the
     * caller is expected to {@see reopenForDpoEdit} the section so the
     * approval state machine resets).
     *
     * @throws LockedSectionException when $editor is not a ROLE_DPO actor
     *                                AND $section is locked.
     */
    public function assertSectionEditable(DocumentSection $section, User $editor): void
    {
        if (!$section->isEditLocked()) {
            return;
        }
        $editorIsDpo = in_array('ROLE_DPO', $editor->getRoles(), true);
        if ($editorIsDpo) {
            return;
        }

        $this->auditLogger->logCustom(
            action: 'section_edit_blocked',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: null,
            newValues: [
                'section_key' => $section->getSectionKey(),
                'document_id' => $section->getDocument()?->getId(),
                'editor_id'   => $editor->getId(),
                'editor_roles' => $editor->getRoles(),
                'tag'         => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] CISO/Top-Mgmt edit blocked on locked section "%s" (document #%d, editor #%d)',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $section->getDocument()?->getId() ?? 0,
                $editor->getId() ?? 0,
            ),
        );

        throw new LockedSectionException($section, $editor);
    }

    /**
     * DPO re-edits an already-signed-off section. Resets
     * status to `dpo_sign_off` (per §0.A.2 the section sub-state goes
     * back into the pending pool), clears the edit-lock so the
     * subsequent flow can re-approve, and emits a `dpo_section_reopened`
     * audit entry. The host workflow is NOT auto-advanced — that fires
     * only on the next approve() call.
     */
    public function reopenForDpoEdit(DocumentSection $section, User $editor): void
    {
        // Idempotent: a section already back in `dpo_sign_off` is open for
        // the DPO — nothing to reopen.
        if ($section->getStatus() === DocumentSection::STATUS_DPO_SIGN_OFF) {
            return;
        }

        $previousStatus = $section->getStatus();
        $section->setEditLocked(false);
        $section->setApprovedAt(null);
        $section->setApprovedByUser(null);
        $section->setAuthoredByUser($editor);
        $this->entityManager->persist($section);
        $this->lifecycle->transition($section, self::SECTION_LIFECYCLE, 'reopen_for_dpo_edit', $editor);

        $this->auditLogger->logCustom(
            action: 'section_reopened_by_dpo',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: ['status' => $previousStatus, 'edit_locked' => true],
            newValues: [
                'status'      => DocumentSection::STATUS_DPO_SIGN_OFF,
                'edit_locked' => false,
                'editor_id'   => $editor->getId(),
                'tag'         => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] DPO re-opened locked section "%s" (document #%d) — status reverted to dpo_sign_off',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $section->getDocument()?->getId() ?? 0,
            ),
        );
    }

    /**
     * Art. 38(3) self-approval prohibition with single-
     * user-tenant graceful degradation.
     *
     * Logic:
     *  1. Author === Approver mismatch → silent pass (the common path).
     *  2. Author === Approver AND tenant has ≥ 2 active approver-eligible
     *     Users → throw InvalidArgumentException (4-eyes enforced).
     *  3. Author === Approver AND tenant has exactly 1 approver-eligible
     *     User (Solo-Berater / GF=CISO / Initial-Setup) → log a
     *     `policy_wizard.self_approval_single_user_tenant_bypass` audit
     *     event and ALLOW the approval. Once a 2nd approver-User is
     *     created the strict 4-eyes guard fires automatically again.
     *
     * Defensive fallback: if no UserRepository is wired (legacy DI graphs
     * or unit fixtures), the method falls back to the strict 4-eyes throw
     * so the security default is "block" rather than "silently allow".
     *
     * Mirrors the same single-user-tenant heuristic as
     * {@see \App\Service\PolicyWizard\Step\RolesStep::validate} so the
     * runtime guard never contradicts the wizard-time guard.
     *
     * @throws \App\Exception\InvalidArgument\InvalidArgumentException on violation (≥ 2 approvers OR
     *                                  fallback when UserRepository is
     *                                  missing).
     */
    public function assertNotSelfApproval(DocumentSection $section, User $approver): void
    {
        $author = $section->getAuthoredByUser();
        if ($author === null) {
            return;
        }
        if ($author->getId() === null || $approver->getId() === null) {
            return;
        }
        if ($author->getId() !== $approver->getId()) {
            return;
        }

        // Author === Approver. Decide between hard-block and single-user
        // bypass based on the tenant's approver pool size.
        $tenant = $this->resolveTenantFor($section);
        $approverCount = $this->countApproverEligibleUsersInTenant($tenant);

        // approverCount === null → UserRepository missing. Defensive
        // fallback: enforce the strict 4-eyes throw (security default).
        if ($approverCount === null || $approverCount >= 2) {
            $this->auditLogger->logCustom(
                action: 'section_self_approval_blocked',
                entityType: 'DocumentSection',
                entityId: $section->getId(),
                oldValues: null,
                newValues: [
                    'section_key' => $section->getSectionKey(),
                    'document_id' => $section->getDocument()?->getId(),
                    'actor_id'    => $approver->getId(),
                    'approver_pool_size' => $approverCount,
                    'tag'         => self::AUDIT_TAG,
                ],
                description: sprintf(
                    '[%s] Self-approval blocked on section "%s" (document #%d, actor #%d) — Art. 38(3)',
                    self::AUDIT_TAG,
                    $section->getSectionKey() ?? '?',
                    $section->getDocument()?->getId() ?? 0,
                    $approver->getId() ?? 0,
                ),
            );

            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf(
                'Self-approval blocked on section #%d: author and approver are the same user (Art. 38(3) GDPR / §0.A.5).',
                $section->getId() ?? 0,
            ));
        }

        // approverCount === 1 (or 0 — implausible but treated as 1):
        // single-user-tenant bypass. Document the self-approval in the
        // audit-trail so the next external auditor sees a defensible
        // "Solo-Berater self-approved" row instead of a missing approval.
        $document = $section->getDocument();
        $wizardRunId = $document instanceof Document
            ? $document->getGeneratedFromWizardRun()?->getId()
            : null;
        $this->auditLogger->logCustom(
            action: 'policy_wizard.self_approval_single_user_tenant_bypass',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: null,
            newValues: [
                'section_key'   => $section->getSectionKey(),
                'document_id'   => $document?->getId(),
                'tenant_id'     => $tenant?->getId(),
                'wizard_run_id' => $wizardRunId,
                'user_id'       => $approver->getId(),
                'approver_pool_size' => $approverCount,
                'tag'           => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] Single-user-tenant self-approval bypass for section "%s" (document #%d, '
                . 'tenant #%d, user #%d) — author === approver, only 1 approver-User exists',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $document?->getId() ?? 0,
                $tenant?->getId() ?? 0,
                $approver->getId() ?? 0,
            ),
        );
        // Allow the approval — caller proceeds with state-machine update.
    }

    /**
     * Resolve the {@see Tenant} owning a section. Prefers the section's
     * direct tenant pointer, falls back to the host Document's tenant
     * (test fixtures sometimes only set one of the two).
     */
    private function resolveTenantFor(DocumentSection $section): ?Tenant
    {
        $tenant = $section->getTenant();
        if ($tenant instanceof Tenant) {
            return $tenant;
        }
        $document = $section->getDocument();
        if ($document instanceof Document) {
            return $document->getTenant();
        }
        return null;
    }

    /**
     * Count approver-eligible Users in a tenant via
     * {@see UserRepository::findApproversInTenant}. Returns null when no
     * UserRepository is wired — caller treats null as "fall back to
     * strict 4-eyes" so the security default never silently degrades.
     */
    private function countApproverEligibleUsersInTenant(?Tenant $tenant): ?int
    {
        if ($this->userRepository === null) {
            return null;
        }
        try {
            return count($this->userRepository->findApproversInTenant($tenant));
        } catch (Throwable $error) {
            $this->logger->warning(
                'PolicySectionApprovalService: findApproversInTenant lookup failed',
                ['tenant_id' => $tenant?->getId(), 'error' => $error->getMessage()],
            );
            return null;
        }
    }

    /**
     * BSI-tenant graceful degradation. Resolve which role
     * actually owns the approval for ($tenant, $sectionKey).
     *
     * Logic:
     *  1. If the host template requested `dpo` BUT the tenant has no
     *     DPO appointed AND no `org.is_gdpr_subject=true` setting, fall
     *     back to `ciso`. Logs a `dpo_role_fallback_to_ciso` warning so
     *     the operator sees the silent suppression in their feed.
     *  2. Otherwise return the requested role unchanged.
     *
     * Callers pass the templated role (typically read from the seed
     * config or {@see PolicyTemplate::getDpoGatedSectionKeys()} metadata).
     * Returning a single approver-role string keeps the caller branch-
     * less.
     *
     * @param string $requestedRole one of APPROVAL_ROLE_* constants.
     * @return string resolved role, one of APPROVAL_ROLE_* constants.
     */
    public function resolveApprovalRole(
        Tenant $tenant,
        string $sectionKey,
        string $requestedRole = DocumentSection::APPROVAL_ROLE_DPO,
    ): string {
        if (!in_array($requestedRole, DocumentSection::ALLOWED_APPROVAL_ROLES, true)) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf(
                'Unknown approval role "%s" requested for section "%s".',
                $requestedRole,
                $sectionKey,
            ));
        }

        // CISO-roled sections never degrade — short-circuit so the
        // user-repository lookup stays off the hot path.
        if ($requestedRole === DocumentSection::APPROVAL_ROLE_CISO) {
            return DocumentSection::APPROVAL_ROLE_CISO;
        }

        $isGdprSubject = $this->isGdprSubject($tenant);
        $hasDpoAppointed = $this->tenantHasDpoAppointed($tenant);

        if ($requestedRole === DocumentSection::APPROVAL_ROLE_DPO
            && !$hasDpoAppointed
            && !$isGdprSubject
        ) {
            $this->logger->warning(
                'PolicySectionApprovalService: dpo_role_fallback_to_ciso',
                [
                    'tenant_id'   => $tenant->getId(),
                    'section_key' => $sectionKey,
                    'reason'      => 'no DPO appointed and tenant is not flagged as GDPR subject',
                ],
            );
            $this->auditLogger->logCustom(
                action: 'dpo_role_fallback_to_ciso',
                entityType: 'Tenant',
                entityId: $tenant->getId(),
                oldValues: ['requested_role' => $requestedRole],
                newValues: [
                    'resolved_role' => DocumentSection::APPROVAL_ROLE_CISO,
                    'section_key'   => $sectionKey,
                    'tag'           => self::AUDIT_TAG,
                ],
                description: sprintf(
                    '[%s] Tenant #%d has no DPO appointment and gdpr_subject=false → '
                    . 'section "%s" falls back from dpo to ciso approval',
                    self::AUDIT_TAG,
                    $tenant->getId() ?? 0,
                    $sectionKey,
                ),
            );
            return DocumentSection::APPROVAL_ROLE_CISO;
        }

        // `joint` with no DPO appointed → still degrade to ciso to keep
        // the gate from deadlocking. The same warning fires so the
        // operator notices the missing DPO.
        if ($requestedRole === DocumentSection::APPROVAL_ROLE_JOINT
            && !$hasDpoAppointed
            && !$isGdprSubject
        ) {
            $this->logger->warning(
                'PolicySectionApprovalService: dpo_role_fallback_to_ciso (joint)',
                [
                    'tenant_id'   => $tenant->getId(),
                    'section_key' => $sectionKey,
                ],
            );
            return DocumentSection::APPROVAL_ROLE_CISO;
        }

        return $requestedRole;
    }

    /**
     * Does the tenant have at least one user
     * carrying ROLE_DPO? Defensive: when no UserRepository is wired (DI
     * graphs missing it in legacy tests) we return false so the
     * fallback path runs and never hangs the gate.
     */
    private function tenantHasDpoAppointed(Tenant $tenant): bool
    {
        if ($this->userRepository === null) {
            return false;
        }
        // Tenant-scoped lookup: a DPO appointed in another organisation does
        // not count for this tenant.
        // @role-lookup-ok: existence check (is a DPO appointed), no recipient
        return $this->userRepository->findByRoleInTenant('ROLE_DPO', $tenant) !== [];
    }

    /**
     * Read the `org.is_gdpr_subject` flag out of
     * the tenant settings JSON. Returns false on missing / non-boolean
     * values so a misconfigured tenant defaults to the safe fallback.
     */
    private function isGdprSubject(Tenant $tenant): bool
    {
        $settings = $tenant->getSettings();
        if (!is_array($settings)) {
            return false;
        }
        // Support both flat `is_gdpr_subject` and nested `org.is_gdpr_subject`
        // (current TenantSettingResolver convention) for forward-compat.
        $flag = $settings[self::SETTING_GDPR_SUBJECT]
            ?? ($settings['org']['is_gdpr_subject'] ?? null);
        return $flag === true;
    }

    /**
     * Pick the User to notify when a DocumentSection is
     * rejected. Spec: ISB review "Bulk-approval ergonomics" #2 — the
     * Document.owner (modelled here as `Document.uploadedBy`) is the
     * primary recipient; when missing, fall back to
     * {@see WizardRun::getStartedByUser()}.
     *
     * Returns null when neither target is available — the caller still
     * writes the audit-log event (`policy_wizard.rejection_notification`)
     * so the rejection trail is preserved even without a notify target.
     */
    public function resolveRejectionNotifyTarget(Document $document, ?WizardRun $run): ?User
    {
        $owner = $document->getUploadedBy();
        if ($owner instanceof User) {
            return $owner;
        }
        $starter = $run?->getStartedByUser();
        if ($starter instanceof User) {
            return $starter;
        }
        return null;
    }

    /**
     * Wraps the notify-target resolution + email dispatch so
     * the rejection path stays single-purpose. Failures (no target, no
     * mailer wired, transport error) degrade silently to an audit-log
     * entry — rejection persistence MUST never be blocked by a notify
     * pipeline failure.
     */
    private function notifyRejectionTarget(DocumentSection $section, User $approver, string $reason): void
    {
        $document = $section->getDocument();
        if (!$document instanceof Document) {
            return;
        }

        $run = $document->getGeneratedFromWizardRun();
        $target = $this->resolveRejectionNotifyTarget($document, $run);

        $this->auditLogger->logCustom(
            action: 'policy_wizard.rejection_notification',
            entityType: 'DocumentSection',
            entityId: $section->getId(),
            oldValues: null,
            newValues: [
                'document_id'   => $document->getId(),
                'section_key'   => $section->getSectionKey(),
                'rejected_by_id' => $approver->getId(),
                'notify_target_id' => $target?->getId(),
                'notify_source' => $target === null
                    ? 'none'
                    : ($document->getUploadedBy() === $target ? 'document_owner' : 'wizard_run_starter'),
                'reason_excerpt' => mb_substr($reason, 0, 240),
                'tag' => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] Rejection notification dispatched for section "%s" of document #%d → user #%s',
                self::AUDIT_TAG,
                $section->getSectionKey() ?? '?',
                $document->getId() ?? 0,
                $target?->getId() ?? 'none',
            ),
        );

        if ($target === null || $this->emailNotificationService === null) {
            return;
        }

        try {
            $this->emailNotificationService->sendGenericNotification(
                subject: '[ISMS] Policy section rejected — rework required',
                template: 'emails/policy_wizard_rejection_notification.html.twig',
                context: [
                    'document'    => $document,
                    'section'     => $section,
                    'approver'    => $approver,
                    'reason'      => $reason,
                    'notify_target' => $target,
                ],
                recipients: [$target],
            );
        } catch (Throwable $error) {
            $this->logger->warning(
                'PolicySectionApprovalService: rejection notification email dispatch failed',
                [
                    'document_id' => $document->getId(),
                    'section_id'  => $section->getId(),
                    'target_id'   => $target->getId(),
                    'error'       => $error->getMessage(),
                ],
            );
        }
    }
}
