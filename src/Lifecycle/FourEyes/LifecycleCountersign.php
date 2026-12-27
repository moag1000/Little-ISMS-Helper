<?php

declare(strict_types=1);

namespace App\Lifecycle\FourEyes;

use App\Entity\FourEyesApprovalRequest;
use App\Entity\Tenant;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Lifecycle\Config\LifecycleConfigResolverInterface;
use App\Lifecycle\EntityTypeRegistry;
use App\Lifecycle\StatusValue;
use App\Lifecycle\EventListener\FourEyesValidator;
use App\Lifecycle\Exception\ReasonRequiredException;
use App\Lifecycle\InvalidTransitionException;
use App\Lifecycle\LifecycleService;
use App\Repository\FourEyesApprovalRequestRepository;
use App\Security\TenantOwnership;
use App\Service\FourEyesApprovalService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\Registry;

/**
 * S27: a four-eyes lifecycle transition is confirmed by the second person in
 * their own session — never by naming them.
 *
 * The person who starts the transition files a counter-sign request
 * ({@see FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION}, optionally for a
 * designated colleague). It waits in the four-eyes inbox and on My Day; when
 * the second person confirms there, {@see confirm()} applies the transition
 * with the requester as initiator and the confirming person as approver, so
 * TransitionAccess checks that person's roles and the evidence stamper names
 * them. In an organisation where nobody else could confirm, the transition is
 * applied at once with the documented reason (single-approver escape of
 * {@see FourEyesValidator}).
 */
final class LifecycleCountersign implements CountersignDecisions
{
    public function __construct(
        private readonly EntityTypeRegistry $entityTypes,
        private readonly EntityManagerInterface $entityManager,
        private readonly LifecycleService $lifecycle,
        private readonly LifecycleConfigResolverInterface $resolver,
        private readonly FourEyesValidator $fourEyesValidator,
        private readonly FourEyesApprovalService $fourEyesApprovals,
        private readonly FourEyesApprovalRequestRepository $requests,
        private readonly Registry $workflowRegistry,
        private readonly TenantContext $tenantContext,
        private readonly \App\Lifecycle\TransitionAccess $access,
        private readonly \Symfony\Component\Routing\Generator\UrlGeneratorInterface $urls,
        private readonly \Symfony\Contracts\Translation\TranslatorInterface $translator,
    ) {
    }

    /**
     * True when the transition is four-eyes and somebody else could confirm
     * it: the caller files a request instead of applying the transition.
     */
    public function needsCountersign(object $entity, string $workflowName, string $transitionName, User $actor): bool
    {
        $effective = $this->resolver->resolve($entity, $workflowName, $transitionName);

        return ($effective['four_eyes'] ?? false) === true
            && $this->fourEyesValidator->hasOtherApprover($entity, $workflowName, $transitionName, $actor);
    }

    /**
     * For a specialist button (breach, DPIA, data subject request, …) that applies a
     * lifecycle step by itself: when the step needs a second person, files the
     * counter-sign request — the same one the status menu files — and returns it;
     * returns null when the caller may apply the step now (not four-eyes, or nobody
     * else could confirm). The entity slug is found from the workflow name.
     *
     * @throws InvalidTransitionException
     * @throws ReasonRequiredException
     */
    public function requestIfNeeded(
        object $entity,
        string $workflowName,
        string $transitionName,
        User $actor,
        ?string $reason,
    ): ?FourEyesApprovalRequest {
        if (!$this->needsCountersign($entity, $workflowName, $transitionName, $actor)) {
            return null;
        }
        foreach ($this->entityTypes->knownSlugs() as $slug) {
            if (($this->entityTypes->lookup($slug)['workflow'] ?? null) === $workflowName) {
                return $this->request($entity, $slug, $workflowName, $transitionName, $actor, $reason);
            }
        }

        // @intentional-assertion: a four-eyes workflow without registry entry cannot be confirmed in the inbox
        throw new \LogicException(sprintf('No entity type is registered for workflow "%s".', $workflowName));
    }

    /**
     * Files (or returns the already pending) counter-sign request. The
     * transition must be possible now and carry its reason when one is needed.
     *
     * @throws InvalidTransitionException
     * @throws ReasonRequiredException
     */
    public function request(
        object $entity,
        string $entitySlug,
        string $workflowName,
        string $transitionName,
        User $requester,
        ?string $reason,
        ?User $designatedApprover = null,
    ): FourEyesApprovalRequest {
        $workflow = $this->workflowRegistry->get($entity, $workflowName);
        $current = StatusValue::of($entity);
        if (!$workflow->can($entity, $transitionName)) {
            throw new InvalidTransitionException(
                message: sprintf('Transition "%s" is not possible in state "%s".', $transitionName, $current),
                entityClass: $entity::class,
                fromStatus: $current,
                toStatus: '<unknown>',
                allowedTransitions: array_values(array_map(static fn ($t) => $t->getName(), $workflow->getEnabledTransitions($entity))),
            );
        }
        $effective = $this->resolver->resolve($entity, $workflowName, $transitionName);
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        if (($effective['reason_required'] ?? false) === true && $reason === null) {
            throw new ReasonRequiredException($workflowName, $transitionName);
        }

        $entityId = method_exists($entity, 'getId') ? (int) $entity->getId() : 0;
        $pending = $this->pendingFor($entitySlug, $entityId, $transitionName);
        if ($pending instanceof FourEyesApprovalRequest) {
            return $pending;
        }

        return $this->fourEyesApprovals->requestApproval(
            FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION,
            [
                'entity_type' => $entitySlug,
                'entity_id' => $entityId,
                'record' => $this->label($entity, $entitySlug),
                'workflow' => $workflowName,
                'transition' => $transitionName,
                'from_status' => $current,
                'reason' => $reason,
            ],
            $requester,
            $designatedApprover,
        );
    }

    /**
     * May this person confirm the request now? One answer for the inbox, Mein Tag and the button: pending, not the
     * requester, the named approver if one is named, and for a status change the role the step asks (#1656).
     */
    public function mayConfirm(FourEyesApprovalRequest $request, User $user): bool
    {
        if (!$request->isPending() || $request->getExpiresAt() <= new \DateTimeImmutable()) {
            return false;
        }
        $requester = $request->getRequestedBy();
        if ($requester instanceof User && $requester->getId() === $user->getId()) {
            return false;
        }
        $designated = $request->getRequestedApprover();
        if ($designated instanceof User && $designated->getId() !== $user->getId()) {
            return false;
        }
        if ($request->getActionType() !== FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION) {
            return true;
        }
        $record = $this->recordOf($request);
        if ($record === null) {
            return false;
        }

        return $this->access->mayApply($record['entity'], $record['workflow'], (string) ($request->getPayload()['transition'] ?? ''), $user);
    }

    /**
     * What a person needs to decide, in words: the process, the record with a link, from and to status, the reason.
     *
     * @return array{process: string, record: string, link: ?string, from: ?string, to: ?string, reason: ?string}
     */
    public function describe(FourEyesApprovalRequest $request): array
    {
        $payload = $request->getPayload();
        $record = $this->recordOf($request);
        $to = null;
        if ($record !== null) {
            foreach ($this->workflowRegistry->get($record['entity'], $record['workflow'])->getDefinition()->getTransitions() as $t) {
                if ($t->getName() === ($payload['transition'] ?? null)) {
                    $to = (string) ($t->getTos()[0] ?? '');
                    break;
                }
            }
        }
        $link = null;
        $slug = (string) ($payload['entity_type'] ?? '');
        foreach (['app_' . $slug . '_show', 'app_' . str_replace('-', '_', $slug) . '_show'] as $route) {
            try {
                $link = $this->urls->generate($route, ['id' => (int) ($payload['entity_id'] ?? 0)]);
                break;
            } catch (\Throwable) {
            }
        }

        return [
            'process' => $slug,
            'record' => is_string($payload['record'] ?? null) ? $payload['record'] : '',
            'link' => $link,
            'from' => is_string($payload['from_status'] ?? null) ? $payload['from_status'] : null,
            'to' => $to !== '' ? $to : null,
            'reason' => is_string($payload['reason'] ?? null) && $payload['reason'] !== '' ? $payload['reason'] : null,
        ];
    }

    /** @return array{entity: object, workflow: string}|null */
    private function recordOf(FourEyesApprovalRequest $request): ?array
    {
        $payload = $request->getPayload();
        $mapping = $this->entityTypes->lookup((string) ($payload['entity_type'] ?? ''));
        $entity = $mapping !== null ? $this->entityManager->find($mapping['class'], (int) ($payload['entity_id'] ?? 0)) : null;
        if ($mapping === null || $entity === null || $mapping['workflow'] !== ($payload['workflow'] ?? null)) {
            return null;
        }

        return ['entity' => $entity, 'workflow' => $mapping['workflow']];
    }

    /**
     * The second person confirms: applies the transition (requester =
     * initiator, $approver = the four-eyes approver of this session) and
     * closes the request. Nothing is changed when the transition is refused.
     */
    public function confirm(FourEyesApprovalRequest $request, User $approver): void
    {
        if ($request->getActionType() !== FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION) {
            // @intentional-assertion: FourEyesController routes only lifecycle requests here
            throw new \LogicException('Not a lifecycle counter-sign request.');
        }
        if (!$request->isPending()) {
            throw new BusinessRuleException('Approval request is not pending.', 'not_pending');
        }
        $requester = $request->getRequestedBy();
        if (!$requester instanceof User || $requester->getId() === $approver->getId()) {
            throw new BusinessRuleException('Approver must differ from requester (segregation of duties).', 'self_approval');
        }
        $designated = $request->getRequestedApprover();
        if ($designated instanceof User && $designated->getId() !== $approver->getId()) {
            throw new BusinessRuleException('Only the designated approver can approve this request.', 'wrong_approver');
        }

        $payload = $request->getPayload();
        $mapping = $this->entityTypes->lookup((string) ($payload['entity_type'] ?? ''));
        $entity = $mapping !== null ? $this->entityManager->find($mapping['class'], (int) ($payload['entity_id'] ?? 0)) : null;
        if ($mapping === null || $entity === null || $mapping['workflow'] !== ($payload['workflow'] ?? null)) {
            throw new BusinessRuleException('The record of this request no longer exists.', 'record_missing');
        }
        if (method_exists($entity, 'getTenant') && !TenantOwnership::isSameTenant($entity->getTenant(), $request->getTenant())) {
            throw new BusinessRuleException('The record belongs to another organisation.', 'record_other_tenant');
        }

        $reason = $payload['reason'] ?? null;
        $this->lifecycle->transition(
            $entity,
            $mapping['workflow'],
            (string) ($payload['transition'] ?? ''),
            $requester,
            is_string($reason) ? $reason : null,
            $approver,
        );

        $this->fourEyesApprovals->approve($request, $approver);
    }

    private function pendingFor(string $entitySlug, int $entityId, string $transitionName): ?FourEyesApprovalRequest
    {
        $tenant = $this->tenantOfRequests();
        if ($tenant === null) {
            return null;
        }
        foreach ($this->requests->findByActionType($tenant, FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION) as $request) {
            $payload = $request->getPayload();
            if ($request->isPending()
                && ($payload['entity_type'] ?? null) === $entitySlug
                && (int) ($payload['entity_id'] ?? 0) === $entityId
                && ($payload['transition'] ?? null) === $transitionName) {
                return $request;
            }
        }

        return null;
    }

    private function tenantOfRequests(): ?Tenant
    {
        return $this->tenantContext->getCurrentTenant();
    }

    private function label(object $entity, string $entitySlug): string
    {
        foreach (['getTitle', 'getName', 'getReferenceNumber'] as $getter) {
            if (method_exists($entity, $getter)) {
                $value = $entity->$getter();
                if (is_string($value) && $value !== '') {
                    return mb_substr($value, 0, 200);
                }
            }
        }

        // No title of its own: the record type in the words of the person, never the class name (#1706).
        $key = 'lifecycle.record_type.' . $entitySlug;
        $word = $this->translator->trans($key, [], 'lifecycle');

        return sprintf('%s #%d', $word !== $key ? $word : (new \ReflectionClass($entity))->getShortName(), method_exists($entity, 'getId') ? (int) $entity->getId() : 0);
    }
}
