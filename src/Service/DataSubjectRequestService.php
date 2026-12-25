<?php

declare(strict_types=1);

namespace App\Service;

use DateTimeImmutable;
use App\Entity\DataSubjectRequest;
use App\Entity\Tenant;
use App\Enum\DataSubjectRequestStatus;
use App\Exception\Tenant\TenantOrphanException;
use App\Exception\Workflow\InvalidStatusTransitionException;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Repository\DataSubjectRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing Data Subject Requests per GDPR Art. 15-22
 *
 * Handles the full lifecycle: receive, verify identity, process, complete/reject/extend.
 * Art. 12(3): one-month deadline, extendable by two further months for complex requests.
 */
final class DataSubjectRequestService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DataSubjectRequestRepository $repository,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly LoggerInterface $logger,
        private readonly LifecycleTransitionInterface $lifecycleService,
    ) {
    }

    /**
     * Create a new data subject request
     */
    public function create(DataSubjectRequest $request): DataSubjectRequest
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw new TenantOrphanException(null, 'No tenant context available');
        }

        $request->setTenant($tenant);

        $this->entityManager->persist($request);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'data_subject_request.created',
            DataSubjectRequest::class,
            $request->getId(),
            null,
            [
                'request_type' => $request->getRequestType(),
                'gdpr_article' => $request->getGdprArticle(),
                'data_subject_name' => $request->getDataSubjectName(),
                'deadline' => $request->getDeadlineAt()?->format('Y-m-d'),
            ]
        );

        $this->logger->info('Data subject request created', [
            'id' => $request->getId(),
            'type' => $request->getRequestType(),
            'gdpr_article' => $request->getGdprArticle(),
        ]);

        return $request;
    }

    /**
     * Update status with validation of allowed transitions.
     *
     * X.6: Delegates to LifecycleService::transition() using named transitions
     * from data_subject_request_lifecycle (extended with identity_verification +
     * extended places in X.6). The transition name is resolved from the
     * (currentStatus, newStatus) pair via a canonical map.
     */
    public function updateStatus(DataSubjectRequest $request, string $newStatus, ?string $reason = null): void
    {
        $currentStatus = $request->getStatus();

        // Transition map: [fromStatus][toStatus] => transitionName
        // Mirrors the data_subject_request_lifecycle YAML transitions (X.6 extended).
        $transitionMap = [
            'received' => [
                'identity_verification' => 'verify_identity',
                'in_progress' => 'process',
                'rejected' => 'reject',
            ],
            'identity_verification' => [
                'in_progress' => 'confirm_identity',
                'rejected' => 'reject',
            ],
            'in_progress' => [
                'completed' => 'complete',
                'rejected' => 'reject',
                'extended' => 'extend_deadline',
            ],
            'extended' => [
                'completed' => 'complete',
                'rejected' => 'reject',
                'in_progress' => 'resume_processing',
            ],
        ];

        $transitionName = $transitionMap[$currentStatus][$newStatus] ?? null;
        if ($transitionName === null) {
            $allowed = array_keys($transitionMap[$currentStatus] ?? []);
            throw new \App\Exception\BusinessRule\BusinessRuleException(sprintf(
                'Cannot transition from "%s" to "%s". Allowed targets: %s',
                $currentStatus,
                $newStatus,
                $allowed === [] ? '<none>' : implode(', ', $allowed),
            ), 'invalid_transition');
        }

        // Defense-in-depth: apply the same Art. 12(6) identity gate as complete()
        // so this generic transition path can never become a silent bypass for a
        // data-releasing completion. complete() stays the primary, richer path.
        if ($newStatus === DataSubjectRequestStatus::Completed->value
            && in_array($request->getRequestType(), DataSubjectRequest::IDENTITY_REQUIRED_TYPES, true)
            && !$request->isIdentityVerified()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException(
                'Identity must be verified before completing this request type (Art. 12(6) GDPR)',
                'identity_not_verified',
            );
        }

        $oldStatus = $currentStatus;
        // X.6: LifecycleService::transition() handles setStatus + flush + audit-log hook.
        $this->lifecycleService->transition(
            $request,
            'data_subject_request_lifecycle',
            $transitionName,
            null, // user not available at this call-site; callers with User context should pass it
            $reason,
        );

        $this->auditLogger->logCustom(
            'data_subject_request.status_changed',
            DataSubjectRequest::class,
            $request->getId(),
            ['status' => $oldStatus],
            ['status' => $newStatus]
        );

        $this->logger->info('Data subject request status changed', [
            'id' => $request->getId(),
            'from' => $oldStatus,
            'to' => $newStatus,
        ]);
    }

    /**
     * Complete a data subject request
     */
    public function complete(DataSubjectRequest $request, string $responseDescription): void
    {
        if (in_array($request->getStatus(), [DataSubjectRequestStatus::Completed->value, DataSubjectRequestStatus::Rejected->value], true)) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Request is already in a terminal state', 'terminal_state');
        }

        // GDPR Art. 12(6) / 5(1)(f): identity MUST be verified before a request
        // that discloses, alters or erases the subject's personal data is
        // completed. Releasing/destroying data for the wrong person is itself a
        // reportable personal-data breach. Hard gate — not a soft hint.
        if (in_array($request->getRequestType(), DataSubjectRequest::IDENTITY_REQUIRED_TYPES, true)
            && !$request->isIdentityVerified()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException(
                'Identity must be verified before completing this request type (Art. 12(6) GDPR)',
                'identity_not_verified',
            );
        }

        $request->setCompletedAt(new DateTimeImmutable());
        // S22: the response time (Art. 12(3) evidence) is written by this step, not typed in.
        $request->setResponseAt($request->getCompletedAt());
        $request->setResponseDescription($responseDescription);

        $this->entityManager->flush();
        $this->lifecycleService->transition($request, 'data_subject_request_lifecycle', 'complete');

        $this->auditLogger->logCustom(
            'data_subject_request.completed',
            DataSubjectRequest::class,
            $request->getId(),
            null,
            [
                'response_description' => $responseDescription,
                'completed_at' => $request->getCompletedAt()->format('Y-m-d H:i:s'),
                'days_to_complete' => $request->getReceivedAt()->diff($request->getCompletedAt())->days,
            ]
        );

        $this->logger->info('Data subject request completed', [
            'id' => $request->getId(),
            'type' => $request->getRequestType(),
        ]);
    }

    /**
     * Reject a data subject request (Art. 12(5): manifestly unfounded or excessive)
     */
    public function reject(DataSubjectRequest $request, string $reason): void
    {
        if (in_array($request->getStatus(), [DataSubjectRequestStatus::Completed->value, DataSubjectRequestStatus::Rejected->value], true)) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Request is already in a terminal state', 'terminal_state');
        }

        $request->setRejectionReason($reason);
        $request->setCompletedAt(new DateTimeImmutable());
        // S22: a rejection is the response (Art. 12(4)); its time comes from this step.
        $request->setResponseAt($request->getCompletedAt());

        $this->entityManager->flush();
        $this->lifecycleService->transition($request, 'data_subject_request_lifecycle', 'reject', null, $reason);

        $this->auditLogger->logCustom(
            'data_subject_request.rejected',
            DataSubjectRequest::class,
            $request->getId(),
            null,
            [
                'rejection_reason' => $reason,
            ]
        );

        $this->logger->info('Data subject request rejected', [
            'id' => $request->getId(),
            'reason' => $reason,
        ]);
    }

    /**
     * Extend deadline to three months from received date (Art. 12(3) GDPR)
     */
    public function extend(DataSubjectRequest $request, string $reason): void
    {
        if (in_array($request->getStatus(), [DataSubjectRequestStatus::Completed->value, DataSubjectRequestStatus::Rejected->value], true)) {
            throw new InvalidStatusTransitionException(
                (string) $request->getStatus(),
                'extended',
                DataSubjectRequest::class,
                'Cannot extend a completed or rejected request',
            );
        }

        if ($request->getExtendedDeadlineAt() !== null) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Deadline has already been extended', 'already_extended');
        }

        $extendedDeadline = \App\Util\LegalPeriod::addMonths($request->getReceivedAt(), 3);
        $request->setExtendedDeadlineAt($extendedDeadline);
        $request->setExtensionReason($reason);
        // S22: informing the data subject of the extension (Art. 12(3)) is this step.
        $request->setExtensionNotifiedAt(new DateTimeImmutable());
        // X.6: extend_deadline transition — data_subject_request_lifecycle extended with
        // 'extended' place in X.6 (config/workflows/data_subject_request.yaml).
        // Works from received / identity_verification / in_progress.
        $this->lifecycleService->transition(
            $request,
            'data_subject_request_lifecycle',
            'extend_deadline',
            null,
            $reason,
        );
        // Note: LifecycleService::transition() flushes internally.
        // setExtendedDeadlineAt() + setExtensionReason() mutations above are included.

        $this->auditLogger->logCustom(
            'data_subject_request.extended',
            DataSubjectRequest::class,
            $request->getId(),
            ['deadline' => $request->getDeadlineAt()?->format('Y-m-d')],
            [
                'extended_deadline' => $extendedDeadline->format('Y-m-d'),
                'extension_reason' => $reason,
            ]
        );

        $this->logger->info('Data subject request deadline extended', [
            'id' => $request->getId(),
            'new_deadline' => $extendedDeadline->format('Y-m-d'),
        ]);
    }

    /**
     * Save/update a data subject request
     */
    public function update(DataSubjectRequest $request): DataSubjectRequest
    {
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'data_subject_request.updated',
            DataSubjectRequest::class,
            $request->getId(),
            null,
            [
                'status' => $request->getStatus(),
                'request_type' => $request->getRequestType(),
            ]
        );

        return $request;
    }

    /**
     * What the audit trail keeps of a deleted request — the one snapshot the
     * single delete and the bulk delete (BulkDeleteService) both record: which
     * Art. 15–22 right was exercised and when it was received. No personal
     * data of the data subject (the request is being erased).
     *
     * @return array<string, mixed>
     */
    public function deletionAuditValues(DataSubjectRequest $request): array
    {
        return [
            'request_type' => $request->getRequestType(),
            'received_at' => $request->getReceivedAt()?->format('Y-m-d'),
        ];
    }

    /**
     * Delete a data subject request
     *
     * @param bool $flush false: only schedule the removal — the caller flushes and
     *                   audits (BulkDeleteService, one transaction for the batch)
     */
    public function delete(DataSubjectRequest $request, bool $flush = true): void
    {
        if (!$flush) {
            // Bulk path (BulkDeleteService): only schedule the removal. The caller
            // owns the one flush + commit of the batch and writes the per-entity
            // audit row (with deletionAuditValues()) inside its transaction; an
            // AuditLogger call here would flush the whole unit of work mid-batch.
            $this->entityManager->remove($request);

            return;
        }

        $id = $request->getId();

        $this->auditLogger->logCustom(
            'data_subject_request.deleted',
            DataSubjectRequest::class,
            $id,
            $this->deletionAuditValues($request),
            null
        );

        $this->auditLogger->withDeletesLoggedByCaller(function () use ($request): void {
            $this->entityManager->remove($request);
            $this->entityManager->flush();
        });

        $this->logger->info('Data subject request deleted', ['id' => $id]);
    }

    // =========================================================================
    // QUERY METHODS (tenant-filtered)
    // =========================================================================

    /**
     * Find all requests for the current tenant
     */
    public function findAll(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->repository->findByTenant($tenant);
    }

    /**
     * Find a single request by ID with tenant isolation
     */
    public function findById(int $id): ?DataSubjectRequest
    {
        $request = $this->repository->find($id);
        if ($request === null) {
            return null;
        }

        // Verify tenant isolation
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant instanceof Tenant && $request->getTenant() !== $tenant) {
            return null;
        }

        return $request;
    }

    /**
     * Find overdue requests for the current tenant
     */
    public function findOverdue(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->repository->findOverdue($tenant);
    }

    /**
     * Find requests by status for the current tenant
     */
    public function findByStatus(string $status): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [];
        }

        return $this->repository->findByStatus($tenant, $status);
    }

    // =========================================================================
    // STATISTICS
    // =========================================================================

    /**
     * Get comprehensive statistics for dashboard
     */
    public function getStatistics(): array
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            return [
                'total' => 0,
                'by_type' => [],
                'by_status' => [],
                'overdue_count' => 0,
                'avg_response_time' => null,
            ];
        }

        $all = $this->repository->findByTenant($tenant);
        $total = count($all);

        // Count by status
        $byStatus = [];
        foreach (DataSubjectRequest::STATUSES as $status) {
            $byStatus[$status] = 0;
        }
        foreach ($all as $request) {
            $byStatus[$request->getStatus()] = ($byStatus[$request->getStatus()] ?? 0) + 1;
        }

        $byType = $this->repository->countByType($tenant);
        $overdueCount = count($this->repository->findOverdue($tenant));
        $avgResponseTime = $this->repository->getAverageResponseTime($tenant);

        return [
            'total' => $total,
            'by_type' => $byType,
            'by_status' => $byStatus,
            'overdue_count' => $overdueCount,
            'avg_response_time' => $avgResponseTime,
        ];
    }
}
