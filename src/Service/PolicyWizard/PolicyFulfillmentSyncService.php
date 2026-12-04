<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\WizardRun;
use App\Repository\ComplianceRequirementRepository;
use App\Service\AuditLogger;
use App\Service\FrameworkModuleValidator;
use App\Service\Compliance\Fulfillment\FulfillmentDerivationService;
use App\Service\ComplianceRequirementFulfillmentService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Policy-Wizard — ComplianceRequirementFulfillment sync (2026-06-20).
 *
 * Closes the gap between policy generation and the per-requirement
 * compliance view: when a generated policy is APPROVED (a draft is no evidence,
 * {@see \App\EventListener\DocumentApprovalListener}), {@see SoaAutoUpdateService} bumps Control.implementationStatus
 * in the SoA, but ComplianceRequirementFulfillment rows were not touched.
 * This service mirrors the same STATUS_RANK + bump-only (no-downgrade)
 * logic for every requirement linked to the template's catalogues
 * (Annex A, BSI Bausteine, BSI Anforderungen, DORA Articles, ISO 27701).
 *
 * Status-transition matrix (NEVER downgrades):
 *   not_started / not_implemented  →  in_progress
 *   in_progress                    →  unchanged (manual progress preserved)
 *   implemented                    →  unchanged
 *   verified                       →  unchanged
 *
 * Only requirements of frameworks the organisation runs count: the framework is
 * active and its required modules are on for the document's organisation
 * ({@see FrameworkModuleValidator::isFrameworkOperationalFor()}). A requirement id
 * such as "A.5.15" appears in several catalogues; a framework the organisation did
 * not take up gets no fulfilment row from a policy.
 *
 * Additionally:
 *   - sets fulfillmentPercentage to 25 when it was still 0 (conservative signal)
 *   - attaches the generated Document as evidence via addEvidenceDocument()
 */
final class PolicyFulfillmentSyncService
{
    private const string TARGET_STATUS = 'in_progress';

    /**
     * Status-rank mirror of SoaAutoUpdateService::STATUS_RANK.
     * Only statuses valid for ComplianceRequirementFulfillment are included
     * (allowed: not_started, in_progress, implemented, verified).
     */
    private const array STATUS_RANK = [
        'not_started'  => 0,
        'in_progress'  => 3,
        'implemented'  => 4,
        'verified'     => 5,
    ];

    private const string AUDIT_TAG = 'policy-wizard';

    public function __construct(
        private readonly ComplianceRequirementFulfillmentService $fulfillmentService,
        private readonly ComplianceRequirementRepository $requirementRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly FulfillmentDerivationService $derivation,
        private readonly FrameworkModuleValidator $frameworkModules,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    /**
     * Walk the Document's source-template linked IDs and bump every
     * ComplianceRequirementFulfillment from a lower status to TARGET_STATUS.
     *
     * Returns a map of requirement_id → new_status for every row that was
     * actually changed. An empty map means "no changes" (template had no links,
     * or every linked row was already at or above target).
     *
     * @return array<string, string> requirement_id => new_status
     */
    public function syncForDocument(Document $document): array
    {
        $run = $document->getGeneratedFromWizardRun();
        $template = $document->getGeneratedFromTemplate();
        if ($template === null) {
            return [];
        }

        $tenant = $document->getTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        // Collect all requirement IDs from all linked fields, deduped and non-empty.
        $allIds = array_values(array_unique(array_filter(
            array_merge(
                $template->getLinkedAnnexAControls() ?? [],
                $template->getLinkedBausteine() ?? [],
                $template->getLinkedBsiBausteine() ?? [],
                $template->getLinkedDoraArticles() ?? [],
                $template->getIso27701Clauses2025() ?? [],
            ),
            static fn ($r): bool => $r !== '',
        )));

        if ($allIds === []) {
            return [];
        }

        $targetRank = self::STATUS_RANK[self::TARGET_STATUS];
        $result = [];

        foreach ($allIds as $reqId) {
            $requirements = $this->requirementRepository->findBy(['requirementId' => $reqId]);
            if ($requirements === []) {
                $this->logger->debug(
                    'PolicyFulfillmentSync: no ComplianceRequirement found for id {id}',
                    ['id' => $reqId],
                );
                continue;
            }

            foreach ($requirements as $requirement) {
                $framework = $requirement->getFramework();
                if ($framework === null || !$this->frameworkModules->isFrameworkOperationalFor($framework, $tenant)) {
                    continue;
                }
                $fulfillment = $this->fulfillmentService->getOrCreateFulfillment($tenant, $requirement);

                // A requirement a rule computes takes its value from the controls
                // (which the policy wizard's SoA update already moved); the
                // policy is attached as evidence only.
                $this->derivation->apply($fulfillment);
                if ($fulfillment->isDerived()) {
                    $fulfillment->addEvidenceDocument($document);
                    $this->entityManager->persist($fulfillment);
                    continue;
                }

                $currentStatus = $fulfillment->getStatus();
                $currentRank   = self::STATUS_RANK[$currentStatus] ?? 0;

                if ($currentRank >= $targetRank) {
                    continue; // do not downgrade — manual progress preserved
                }

                // Conservative partial-completion signal (at least 25 %) — a hand
                // value through the one writer of fulfilment values, which derives
                // the status (> 0 % → in_progress) from it.
                $this->derivation->setManual($fulfillment, max(25, $fulfillment->getFulfillmentPercentage()));

                // Attach the generated policy as evidence.
                $fulfillment->addEvidenceDocument($document);

                $this->entityManager->persist($fulfillment);
                $result[$reqId] = (string) $fulfillment->getStatus();
            }
        }

        if ($result !== []) {
            $this->entityManager->flush();
            $this->emitAuditBatch($result, $document, $run);
        }

        return $result;
    }

    /**
     * Emit a single audit-log entry summarising all fulfillment bumps that
     * happened in this sync call. Mirrors the SoaAutoUpdateService logCustom
     * pattern; uses the requirement_id list as entity context since there is
     * no single entity to attach the event to.
     *
     * @param array<string, string> $result requirement_id => new_status
     */
    private function emitAuditBatch(array $result, Document $document, ?WizardRun $run): void
    {
        if ($this->auditLogger === null) {
            return;
        }
        $this->auditLogger->logCustom(
            action: 'policy_wizard.fulfillment_auto_updated',
            entityType: 'ComplianceRequirementFulfillment',
            entityId: null,
            oldValues: null,
            newValues: [
                'requirement_ids' => array_keys($result),
                'new_status'      => self::TARGET_STATUS,
                'document_id'     => $document->getId(),
                'wizard_run_id'   => $run?->getId(),
                'tag'             => self::AUDIT_TAG,
            ],
            description: sprintf(
                '[%s] %d fulfillment(s) bumped to "%s" (Document #%d, WizardRun #%d)',
                self::AUDIT_TAG,
                count($result),
                self::TARGET_STATUS,
                $document->getId() ?? 0,
                $run?->getId() ?? 0,
            ),
        );
    }
}
