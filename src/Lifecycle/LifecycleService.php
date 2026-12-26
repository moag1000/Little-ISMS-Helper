<?php

declare(strict_types=1);

namespace App\Lifecycle;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\Exception\TransitionException;
use Symfony\Component\Workflow\Registry;

/**
 * Facade over Symfony Workflow component. Keeps the public API
 * stable while internally delegating state-machine logic to
 * `symfony/workflow`.
 *
 * Callers must pass a `$workflowName` registered in
 * `config/workflows/*.yaml`. The marking_store is `method`, so the
 * entity must expose `getStatus()/setStatus()`.
 *
 * Every non-automatic call checks the acting person against the transition's
 * effective roles first ({@see TransitionAccess}, S21) — callers need no own
 * `lifecycle.*` check, and a missing one cannot open a step.
 */
final class LifecycleService implements LifecycleTransitionInterface
{
    public function __construct(
        private readonly Registry $workflowRegistry,
        private readonly EntityManagerInterface $entityManager,
        private readonly TransitionAccess $access,
    ) {
    }

    /**
     * @throws InvalidTransitionException
     * @throws \App\Lifecycle\Exception\TransitionAccessDeniedException
     * @throws \App\Lifecycle\Exception\ReasonRequiredException
     * @throws \App\Lifecycle\Exception\FourEyesRequiredException
     */
    public function transition(
        object $entity,
        string $workflowName,
        string $transitionName,
        ?User $user = null,
        ?string $reason = null,
        ?User $fourEyesApprover = null,
        bool $approverAuthorityVerified = false,
        ?EligibleApprovers $eligibleApprovers = null,
        bool $allowSelfApprovalEscape = true,
        bool $automatic = false,
    ): void {
        if (!method_exists($entity, 'getStatus') || !method_exists($entity, 'setStatus')) {
            // @intentional-assertion: programmer-error guard — entity wired into a workflow without getStatus()/setStatus() is a config-time mistake, not a runtime domain failure.
            throw new \LogicException(sprintf(
                'Entity %s lacks getStatus()/setStatus() and cannot be lifecycle-managed.',
                $entity::class,
            ));
        }

        $workflow = $this->workflowRegistry->get($entity, $workflowName);

        // S21: the role check lives here, not in each caller.
        $this->access->assertAllowed(
            $entity,
            $workflowName,
            $transitionName,
            $user,
            $fourEyesApprover,
            $approverAuthorityVerified,
            $automatic,
        );

        $current = (string) $entity->getStatus();

        try {
            $workflow->apply($entity, $transitionName, [
                'user' => $user,
                'reason' => $reason,
                'four_eyes_approver' => $fourEyesApprover,
                // S27: evidence names the second person only when they confirmed in this session.
                'four_eyes_confirmed' => $this->access->isSessionApprover($fourEyesApprover),
                'four_eyes_approver_authorized' => $approverAuthorityVerified,
                'four_eyes_eligible_approvers' => $eligibleApprovers,
                'four_eyes_self_approval_escape' => $allowSelfApprovalEscape,
                'four_eyes_automatic' => $automatic,
            ]);
        } catch (NotEnabledTransitionException $e) {
            $allowed = array_map(
                static fn ($t) => $t->getName(),
                $workflow->getEnabledTransitions($entity),
            );
            throw new InvalidTransitionException(
                message: sprintf(
                    'Transition "%s" not enabled for %s in state "%s". Allowed: %s.',
                    $transitionName,
                    $entity::class,
                    $current,
                    $allowed === [] ? '<none>' : implode(', ', $allowed),
                ),
                entityClass: $entity::class,
                fromStatus: $current,
                toStatus: '<unknown>',
                allowedTransitions: array_values($allowed),
                previous: $e,
            );
        } catch (TransitionException $e) {
            throw new InvalidTransitionException(
                message: $e->getMessage(),
                entityClass: $entity::class,
                fromStatus: $current,
                toStatus: '<unknown>',
                allowedTransitions: [],
                previous: $e,
            );
        }

        $this->entityManager->flush();
    }
}
