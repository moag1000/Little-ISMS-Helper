<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\FourEyesApprovalRequest;
use App\Entity\User;
use App\Enum\FourEyesApprovalRequestStatus;
use App\Exception\Tenant\TenantOrphanException;
use App\Exception\Workflow\InvalidStatusTransitionException;
use App\Repository\FourEyesApprovalRequestRepository;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Generic four-eyes approval workflow for inheritance-implement, mapping-override,
 * bulk-tag-removal and import-large-commit. See docs/archive/DATA_REUSE_IMPROVEMENT_PLAN.md Anhang A.
 */
class FourEyesApprovalService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FourEyesApprovalRequestRepository $repository,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly CompliancePolicyService $policy,
        private readonly ?EventDispatcherInterface $dispatcher = null,
    ) {
    }

    private function expiryDays(): int
    {
        return $this->policy->getInt(CompliancePolicyService::KEY_FOUR_EYES_EXPIRY_DAYS, 7);
    }

    private function rejectionMinLength(): int
    {
        return $this->policy->getInt(CompliancePolicyService::KEY_MIN_COMMENT_LENGTH, 20);
    }

    public function requestApproval(
        string $actionType,
        array $payload,
        User $requester,
        ?User $specificApprover = null,
    ): FourEyesApprovalRequest {
        if ($specificApprover !== null && $specificApprover->getId() === $requester->getId()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Approver must differ from requester (segregation of duties).', 'self_approval');
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw new TenantOrphanException(null, 'No tenant context when requesting four-eyes approval.');
        }
        // `User` is not covered by the Doctrine TenantFilter — a designated
        // approver of another organisation must never be accepted.
        if ($specificApprover !== null && $specificApprover->getTenant()?->getId() !== $tenant->getId()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Approver must belong to the same organisation.', 'approver_other_tenant');
        }

        $request = (new FourEyesApprovalRequest())
            ->setTenant($tenant)
            ->setActionType($actionType)
            ->setPayload($payload)
            ->setRequestedBy($requester)
            ->setRequestedApprover($specificApprover)
            ->setExpiresAt((new \DateTimeImmutable())->modify(sprintf('+%d days', max(1, $this->expiryDays()))))
            ->setStatus(FourEyesApprovalRequestStatus::Pending);

        $this->entityManager->persist($request);
        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'four_eyes.requested',
            'FourEyesApprovalRequest',
            $request->getId(),
            null,
            [
                'action_type' => $actionType,
                'requester_id' => $requester->getId(),
                'approver_id' => $specificApprover?->getId(),
            ],
            sprintf('4-eyes approval requested for %s', $actionType),
        );

        return $request;
    }

    public function approve(FourEyesApprovalRequest $request, User $approver): void
    {
        if (!$request->isPending()) {
            throw new InvalidStatusTransitionException(
                (string) $request->getStatus(),
                'approved',
                FourEyesApprovalRequest::class,
                'Approval request is not pending (status: ' . $request->getStatus() . ').',
            );
        }
        if ($request->getRequestedBy()?->getId() === $approver->getId()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Approver must differ from requester.', 'self_approval');
        }
        if ($request->getRequestedApprover() !== null
            && $request->getRequestedApprover()->getId() !== $approver->getId()) {
            throw new \App\Exception\BusinessRule\BusinessRuleException('Only the designated approver can approve this request.', 'wrong_approver');
        }

        $request->setStatus(FourEyesApprovalRequestStatus::Approved)
            ->setApprovedBy($approver)
            ->setApprovedAt(new DateTimeImmutable());

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'four_eyes.approved',
            'FourEyesApprovalRequest',
            $request->getId(),
            null,
            [
                'action_type' => $request->getActionType(),
                'approver_id' => $approver->getId(),
            ],
            '4-eyes approval granted',
        );

        // S34: changes that wait for the approval (mapping override) are applied here.
        $this->dispatcher?->dispatch(new \App\Event\FourEyesApprovedEvent($request, $approver));
    }

    public function reject(FourEyesApprovalRequest $request, User $approver, string $reason): void
    {
        if (!$request->isPending()) {
            throw new InvalidStatusTransitionException(
                (string) $request->getStatus(),
                'rejected',
                FourEyesApprovalRequest::class,
                'Approval request is not pending.',
            );
        }
        $minLen = $this->rejectionMinLength();
        if (mb_strlen(trim($reason)) < $minLen) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException(sprintf('Rejection reason requires at least %d characters.', $minLen), 'reason');
        }

        $request->setStatus(FourEyesApprovalRequestStatus::Rejected)
            ->setApprovedBy($approver)
            ->setApprovedAt(new DateTimeImmutable())
            ->setRejectionReason($reason);

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            'four_eyes.rejected',
            'FourEyesApprovalRequest',
            $request->getId(),
            null,
            [
                'action_type' => $request->getActionType(),
                'approver_id' => $approver->getId(),
            ],
            '4-eyes approval rejected',
        );
    }

    /**
     * Expire pending requests past their deadline — one audit batch per
     * organisation (cron has no TenantContext; a single instance-wide row
     * would be invisible to every organisation's audit view).
     */
    public function cleanupExpired(): int
    {
        $byTenant = [];
        foreach ($this->repository->findExpiredPending() as $request) {
            $request->setStatus(FourEyesApprovalRequestStatus::Expired);
            $byTenant[(int) $request->getTenant()?->getId()][] = $request;
        }
        if ($byTenant === []) {
            return 0;
        }
        $this->entityManager->flush();

        $count = 0;
        foreach ($byTenant as $requests) {
            $count += count($requests);
            $this->auditLogger->withTenant($requests[0]->getTenant(), fn () => $this->auditLogger->logBulk(
                'four_eyes.expired',
                'FourEyesApprovalRequest',
                ['count' => count($requests)],
                array_map(static fn (FourEyesApprovalRequest $r): array => [
                    'action' => 'four_eyes.expired',
                    'entity_id' => $r->getId(),
                    'new_values' => ['status' => FourEyesApprovalRequestStatus::Expired->value],
                ], $requests),
                sprintf('Marked %d expired 4-eyes approval requests', count($requests)),
            ));
        }

        return $count;
    }
}
