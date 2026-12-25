<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\FulfillmentInheritanceLog;
use App\Entity\Tenant;
use App\Entity\User;
use App\Exception\Workflow\InvalidStatusTransitionException;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\FulfillmentInheritanceLogRepository;
use App\Service\Compliance\Fulfillment\FulfillmentDerivationService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Orchestrates mapping-based inheritance suggestions with mandatory review.
 *
 * See docs/DATA_REUSE_IMPROVEMENT_PLAN.md v1.1 WS-1.
 *
 * Suggestions never write ComplianceRequirementFulfillment.fulfillmentPercentage
 * directly — they land in FulfillmentInheritanceLog with status pending_review.
 * Only confirm/override transitions the value into the fulfillment entity.
 */
class ComplianceInheritanceService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ComplianceMappingRepository $mappingRepository,
        private readonly ComplianceRequirementRepository $requirementRepository,
        private readonly ComplianceRequirementFulfillmentRepository $fulfillmentRepository,
        private readonly FulfillmentInheritanceLogRepository $inheritanceRepository,
        private readonly FourEyesApprovalService $fourEyesService,
        private readonly AuditLogger $auditLogger,
        private readonly CompliancePolicyService $policy,
        private readonly FulfillmentDerivationService $derivation,
        private readonly ?Security $security = null,
    ) {
    }

    /**
     * A confirmed or overridden suggestion lands in the fulfilment through the
     * one writer: a requirement a rule computes keeps its live value on
     * confirm (the suggestion only says "mapping accepted") and records an
     * explicit override on a different value; a requirement without rule takes
     * the value as its hand assessment.
     */
    private function writeSuggested(
        ComplianceRequirementFulfillment $fulfillment,
        int $percentage,
        ?User $reviewer = null,
        ?string $overrideReason = null,
    ): void {
        $percentage = min(100, max(0, $percentage));
        if (!$fulfillment->isDerived()) {
            $this->derivation->setManual($fulfillment, $percentage);
            return;
        }
        if ($overrideReason !== null) {
            $this->derivation->override(
                $fulfillment,
                $percentage,
                $overrideReason,
                new DateTimeImmutable('+1 year'),
                $reviewer,
                ComplianceRequirementFulfillment::OVERRIDE_INHERITANCE,
            );
            return;
        }
        $this->derivation->apply($fulfillment);
    }

    private function materialiseDerived(Tenant $tenant, ComplianceRequirement $requirement, bool $dryRun): bool
    {
        $fulfillment = $this->fulfillmentRepository->findOrCreateForTenantAndRequirement($tenant, $requirement);
        if (!$dryRun || $fulfillment->getId() === null) {
            $this->derivation->apply($fulfillment); // a dry run never changes a stored row
        }
        if (!$fulfillment->isDerived()) {
            return false;
        }
        if (!$dryRun && $fulfillment->getId() === null) {
            $this->entityManager->persist($fulfillment);
        }

        return true;
    }

    private function minCommentLength(): int
    {
        return $this->policy->getInt(CompliancePolicyService::KEY_MIN_COMMENT_LENGTH, 20);
    }

    private function minOverrideReasonLength(): int
    {
        return $this->policy->getInt(CompliancePolicyService::KEY_MIN_OVERRIDE_REASON_LENGTH, 20);
    }

    /**
     * @return array{created: int, skipped: int, logs: list<FulfillmentInheritanceLog>}
     */
    public function createInheritanceSuggestions(
        Tenant $tenant,
        ComplianceFramework $targetFramework,
        ?User $triggeredBy,
        bool $dryRun = false,
    ): array {
        $targetRequirements = $this->requirementRepository->findBy([
            'framework' => $targetFramework,
        ]);

        $created = 0;
        $skipped = 0;
        $logs = [];
        $now = new DateTimeImmutable();

        foreach ($targetRequirements as $targetRequirement) {
            // A requirement a rule computes inherits live through the approved
            // mappings — it gets its fulfilment row with the rule value instead of
            // a suggestion somebody has to confirm.
            if ($this->materialiseDerived($tenant, $targetRequirement, $dryRun)) {
                $skipped++;
                continue;
            }

            $candidates = $this->findActiveSourceMappings($targetRequirement, $tenant, $now);
            if ($candidates === []) {
                continue;
            }

            [$bestMapping, $suggestedPercentage] = $this->pickBestCandidate($candidates);
            if ($bestMapping === null) {
                $skipped++;
                continue;
            }

            $fulfillment = $this->fulfillmentRepository->findOneBy([
                'tenant' => $tenant,
                'requirement' => $targetRequirement,
            ]);
            if (!$fulfillment instanceof ComplianceRequirementFulfillment) {
                $fulfillment = new ComplianceRequirementFulfillment();
                $fulfillment->setTenant($tenant);
                $fulfillment->setRequirement($targetRequirement);
                if (!$dryRun) {
                    $this->entityManager->persist($fulfillment);
                }
            }

            $existingLog = $this->inheritanceRepository->findOneBy([
                'tenant' => $tenant,
                'fulfillment' => $fulfillment,
                'derivedFromMapping' => $bestMapping,
            ]);
            if ($existingLog instanceof FulfillmentInheritanceLog) {
                $skipped++;
                continue;
            }

            $log = (new FulfillmentInheritanceLog())
                ->setTenant($tenant)
                ->setFulfillment($fulfillment)
                ->setDerivedFromMapping($bestMapping)
                ->setSuggestedPercentage($suggestedPercentage)
                ->setReviewStatus(FulfillmentInheritanceLog::STATUS_PENDING_REVIEW);

            if (!$dryRun) {
                $this->entityManager->persist($log);
            }
            $logs[] = $log;
            $created++;
        }

        if (!$dryRun) {
            $this->entityManager->flush();
        }
        if (!$dryRun && ($created > 0 || $triggeredBy instanceof User)) {
            $this->auditLogger->logCustom(
                'compliance.inheritance.batch_created',
                'FulfillmentInheritanceLog',
                null,
                null,
                [
                    'tenant_id' => $tenant->getId(),
                    'framework' => $targetFramework->getCode(),
                    'created' => $created,
                    'skipped' => $skipped,
                    'triggered_by' => $triggeredBy?->getId(),
                ],
                sprintf('Batch created %d inheritance suggestions for %s', $created, $targetFramework->getCode()),
            );
        }

        return ['created' => $created, 'skipped' => $skipped, 'logs' => $logs];
    }

    /**
     * Pairs derived over ISO 27001 are proposals, not rule input (FulfillmentRuleEngine::counts()): for every
     * framework they point at, the organisation gets its pending suggestions here, so the pairs reach the queue
     * without a framework having to be activated again. Nothing happens with the feature switched off.
     *
     * @return int suggestions created
     */
    public function proposeDerivedPairs(Tenant $tenant): int
    {
        if (!$this->policy->getBool(CompliancePolicyService::KEY_INHERITANCE_ENABLED)) {
            return 0;
        }
        $created = 0;
        foreach ($this->inheritanceRepository->frameworksTargetedByHeuristicPairs() as $framework) {
            $created += $this->createInheritanceSuggestions($tenant, $framework, null)['created'];
        }

        return $created;
    }

    public function confirmInheritance(
        FulfillmentInheritanceLog $log,
        User $reviewer,
        string $comment,
        bool $requestImplementedTransition = false,
        ?User $fourEyesApprover = null,
    ): void {
        $this->assertPending($log);
        $this->assertMinLength($comment, $this->minCommentLength(), 'review_comment');

        $log->setReviewStatus(FulfillmentInheritanceLog::STATUS_CONFIRMED)
            ->setReviewedBy($reviewer)
            ->setReviewedAt(new DateTimeImmutable())
            ->setReviewComment($comment);

        $fulfillment = $log->getFulfillment();
        if ($fulfillment !== null) {
            $this->writeSuggested($fulfillment, (int) $log->getSuggestedPercentage(), $reviewer);
        }

        if ($requestImplementedTransition) {
            if ($fourEyesApprover === null || $fourEyesApprover->getId() === $reviewer->getId()) {
                throw new \App\Exception\BusinessRule\BusinessRuleException('Implementation status change requires a different approver (4-eyes).', 'self_approval');
            }
            $this->fourEyesService->requestApproval(
                actionType: \App\Entity\FourEyesApprovalRequest::ACTION_INHERITANCE_IMPLEMENT,
                payload: [
                    'inheritance_log_id' => $log->getId(),
                    'fulfillment_id' => $fulfillment?->getId(),
                    'requested_percentage' => $log->getSuggestedPercentage(),
                ],
                requester: $reviewer,
                specificApprover: $fourEyesApprover,
            );
        }

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'compliance.inheritance.confirmed',
            'FulfillmentInheritanceLog',
            $log->getId(),
            null,
            [
                'fulfillment_id' => $fulfillment?->getId(),
                'reviewer_id' => $reviewer->getId(),
                'percentage' => $log->getSuggestedPercentage(),
                'requested_implemented' => $requestImplementedTransition,
            ],
            'Inheritance suggestion confirmed',
        );
    }

    public function rejectInheritance(
        FulfillmentInheritanceLog $log,
        User $reviewer,
        string $reason,
    ): void {
        $this->assertPending($log);
        $this->assertMinLength($reason, $this->minCommentLength(), 'rejection_reason');

        $log->setReviewStatus(FulfillmentInheritanceLog::STATUS_REJECTED)
            ->setReviewedBy($reviewer)
            ->setReviewedAt(new DateTimeImmutable())
            ->setReviewComment($reason);

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'compliance.inheritance.rejected',
            'FulfillmentInheritanceLog',
            $log->getId(),
            null,
            ['reviewer_id' => $reviewer->getId()],
            'Inheritance suggestion rejected',
        );
    }

    /**
     * S34 (R3b): an override is a request. Nothing is written here — the value reaches
     * the fulfilment (through the one writer) only when the second person approves
     * ({@see applyApprovedOverride()}), so a manager alone never sets a fulfilment.
     */
    public function overrideInheritance(
        FulfillmentInheritanceLog $log,
        User $reviewer,
        int $newValue,
        string $reason,
        ?User $fourEyesApprover = null,
    ): void {
        $this->assertPending($log);
        $this->assertMinLength($reason, $this->minOverrideReasonLength(), 'override_reason');
        if ($newValue < 0 || $newValue > 100) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException('Override value must be within 0..100.', 'newValue');
        }
        if ($fourEyesApprover === null || $fourEyesApprover->getId() === $reviewer->getId()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Override requires a different approver (4-eyes).', 'self_approval');
        }
        if ($this->security !== null && !$this->security->isGrantedForUser($fourEyesApprover, 'ROLE_MANAGER')) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('The approver of an override needs the manager role.', 'approver_role');
        }

        $this->fourEyesService->requestApproval(
            actionType: \App\Entity\FourEyesApprovalRequest::ACTION_MAPPING_OVERRIDE,
            payload: [
                'inheritance_log_id' => $log->getId(),
                'override_value' => $newValue,
                'reason' => $reason,
            ],
            requester: $reviewer,
            specificApprover: $fourEyesApprover,
        );

        $this->auditLogger->logCustom(
            'compliance.inheritance.override_requested',
            'FulfillmentInheritanceLog',
            $log->getId(),
            null,
            [
                'reviewer_id' => $reviewer->getId(),
                'value' => $newValue,
                'approver_id' => $fourEyesApprover->getId(),
            ],
            'Inheritance override requested, waiting for the second person',
        );
    }

    /** S34 (R3b): the approved override takes effect; called when the second person approved. */
    public function applyApprovedOverride(\App\Entity\FourEyesApprovalRequest $request, User $approver): void
    {
        $payload = $request->getPayload();
        $log = $this->inheritanceRepository->find((int) ($payload['inheritance_log_id'] ?? 0));
        $reviewer = $request->getRequestedBy();
        $tenantId = $request->getTenant()?->getId();
        $fulfillment = $log?->getFulfillment();
        if ($log === null || $reviewer === null || $tenantId === null
            || $fulfillment?->getTenant()?->getId() !== $tenantId
            || !$log->isPendingReview()) {
            return; // stale: another decision was taken meanwhile
        }
        $value = min(100, max(0, (int) ($payload['override_value'] ?? 0)));
        $reason = (string) ($payload['reason'] ?? '');

        $log->setReviewStatus(FulfillmentInheritanceLog::STATUS_OVERRIDDEN)
            ->setOverriddenBy($reviewer)
            ->setOverriddenAt(new DateTimeImmutable())
            ->setOverrideReason($reason)
            ->setOverrideValue($value);
        $this->writeSuggested($fulfillment, $value, $reviewer, $reason);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'compliance.inheritance.overridden',
            'FulfillmentInheritanceLog',
            $log->getId(),
            null,
            ['reviewer_id' => $reviewer->getId(), 'approver_id' => $approver->getId(), 'value' => $value],
            'Inheritance suggestion overridden after approval',
        );
    }

    public function markSourceUpdated(FulfillmentInheritanceLog $log): void
    {
        if ($log->getReviewStatus() === FulfillmentInheritanceLog::STATUS_REJECTED) {
            return;
        }
        $log->setReviewStatus(FulfillmentInheritanceLog::STATUS_SOURCE_UPDATED);
    }

    public function getPendingReviewCount(Tenant $tenant, ?ComplianceFramework $framework = null): int
    {
        return $this->inheritanceRepository->countPendingReview($tenant, $framework);
    }

    /**
     * Returns the framework code of the first framework that has pending
     * inheritance suggestions for the given tenant, or null when there are none.
     * Used by DataReuseHubController to build a targeted CTA deep-link.
     */
    public function getFirstPendingFrameworkCode(Tenant $tenant): ?string
    {
        return $this->inheritanceRepository->findFirstFrameworkCodeWithPending($tenant);
    }

    /**
     * Bulk-confirm a batch of pending suggestions. Same confidence level required,
     * shared reviewer comment (≥20 chars). Items not in pending state are skipped,
     * and so are items of another framework when the caller names one (the
     * confirmation dialog is per framework; ids are user input).
     *
     * @param list<FulfillmentInheritanceLog> $logs
     * @return array{confirmed: int, skipped: int}
     */
    public function bulkConfirm(
        array $logs,
        User $reviewer,
        string $comment,
        ?ComplianceFramework $framework = null,
    ): array {
        $this->assertMinLength($comment, $this->minCommentLength(), 'bulk_review_comment');

        if ($framework !== null) {
            $inFramework = [];
            $foreign = 0;
            foreach ($logs as $log) {
                $logFramework = $log->getFulfillment()?->getRequirement()?->getFramework();
                if ($logFramework !== null && $logFramework->getId() === $framework->getId()) {
                    $inFramework[] = $log;
                } else {
                    ++$foreign;
                }
            }
            $logs = $inFramework;
        } else {
            $foreign = 0;
        }

        $confidences = [];
        foreach ($logs as $log) {
            $confidences[$log->getDerivedFromMapping()?->getConfidence() ?? 'unknown'] = true;
        }
        if (count($confidences) > 1) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Bulk confirm requires all items to share the same confidence level.', 'mixed_confidence');
        }

        $confirmed = 0;
        $skipped = $foreign;
        $at = new DateTimeImmutable();
        $perEntity = [];

        foreach ($logs as $log) {
            if (!$log->isPendingReview()) {
                $skipped++;
                continue;
            }
            $log->setReviewStatus(FulfillmentInheritanceLog::STATUS_CONFIRMED)
                ->setReviewedBy($reviewer)
                ->setReviewedAt($at)
                ->setReviewComment($comment);

            $fulfillment = $log->getFulfillment();
            if ($fulfillment !== null) {
                $this->writeSuggested($fulfillment, (int) $log->getSuggestedPercentage(), $reviewer);
            }
            $confirmed++;
            $perEntity[] = [
                'entity_id' => $log->getId(),
                'action' => 'update',
                'old_values' => ['review_status' => FulfillmentInheritanceLog::STATUS_PENDING_REVIEW],
                'new_values' => ['review_status' => FulfillmentInheritanceLog::STATUS_CONFIRMED],
            ];
        }

        $this->entityManager->flush();

        // ISO 27001 Cl. 7.5.3: one batch entry + one row per confirmed suggestion.
        $this->auditLogger->logBulk(
            'compliance.inheritance.bulk_confirmed',
            'FulfillmentInheritanceLog',
            [
                'reviewer_id' => $reviewer->getId(),
                'framework' => $framework?->getCode(),
                'row_count_success' => $confirmed,
                'row_count_skipped' => $skipped,
            ],
            $perEntity,
            sprintf('Bulk-confirmed %d inheritance suggestions (%d skipped)', $confirmed, $skipped),
        );

        return ['confirmed' => $confirmed, 'skipped' => $skipped];
    }

    /**
     * @return list<array{mapping: ComplianceMapping, source_fulfillment: ComplianceRequirementFulfillment, source_percentage: int, mapping_percentage: int, suggested_percentage: int}>
     */
    private function findActiveSourceMappings(
        ComplianceRequirement $target,
        Tenant $tenant,
        DateTimeImmutable $stichtag,
    ): array {
        // Operational mappings only — draft/review/deprecated mappings (incl. the
        // ~7000 imported decomposition drafts) must NOT drive inheritance
        // suggestions before review. findMappingsToRequirement() applies the
        // operational-state filter.
        $mappings = $this->mappingRepository->findMappingsToRequirement($target);
        $candidates = [];

        foreach ($mappings as $mapping) {
            if (!$mapping->isValidAt($stichtag)) {
                continue;
            }

            $sourceRequirement = $mapping->getSourceRequirement();
            if ($sourceRequirement === null) {
                continue;
            }

            $sourceFulfillment = $this->fulfillmentRepository->findOneBy([
                'tenant' => $tenant,
                'requirement' => $sourceRequirement,
            ]);
            if (!$sourceFulfillment instanceof ComplianceRequirementFulfillment) {
                continue;
            }
            if (!$sourceFulfillment->isApplicable()) {
                continue;
            }

            $sourcePercent = $sourceFulfillment->getFulfillmentPercentage();
            if ($sourcePercent <= 0) {
                continue;
            }

            $suggested = (int) round(($sourcePercent * $mapping->getMappingPercentage()) / 100);
            if ($suggested <= 0) {
                continue;
            }

            $candidates[] = [
                'mapping' => $mapping,
                'source_fulfillment' => $sourceFulfillment,
                'source_percentage' => $sourcePercent,
                'mapping_percentage' => $mapping->getMappingPercentage(),
                'suggested_percentage' => min(100, $suggested),
            ];
        }

        return $candidates;
    }

    /**
     * @param list<array{mapping: ComplianceMapping, source_fulfillment: ComplianceRequirementFulfillment, source_percentage: int, mapping_percentage: int, suggested_percentage: int}> $candidates
     * @return array{0: ComplianceMapping|null, 1: int}
     */
    private function pickBestCandidate(array $candidates): array
    {
        usort($candidates, function (array $a, array $b): int {
            $confidenceCompare = $this->confidenceWeight($b['mapping']->getConfidence())
                <=> $this->confidenceWeight($a['mapping']->getConfidence());
            if ($confidenceCompare !== 0) {
                return $confidenceCompare;
            }
            return $b['suggested_percentage'] <=> $a['suggested_percentage'];
        });

        $best = $candidates[0] ?? null;
        if ($best === null) {
            return [null, 0];
        }

        return [$best['mapping'], $best['suggested_percentage']];
    }

    private function confidenceWeight(string $confidence): int
    {
        return match ($confidence) {
            'high' => 3,
            'medium' => 2,
            'low' => 1,
            default => 0,
        };
    }

    private function assertPending(FulfillmentInheritanceLog $log): void
    {
        if (!$log->isPendingReview()) {
            throw new InvalidStatusTransitionException(
                (string) $log->getReviewStatus(),
                'reviewed',
                FulfillmentInheritanceLog::class,
                'Inheritance log is not in a pending state (status: ' . $log->getReviewStatus() . ').',
            );
        }
    }

    private function assertMinLength(string $value, int $min, string $field): void
    {
        if (mb_strlen(trim($value)) < $min) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf('Field "%s" requires at least %d characters.', $field, $min), 'field');
        }
    }
}
