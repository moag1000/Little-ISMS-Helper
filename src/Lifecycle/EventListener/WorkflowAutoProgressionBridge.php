<?php

declare(strict_types=1);

namespace App\Lifecycle\EventListener;

use App\Entity\WorkflowInstance;
use App\Enum\WorkflowInstanceStatus;
use App\Entity\User;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Lifecycle\Exception\TransitionAccessDeniedException;
use App\Lifecycle\InvalidTransitionException;
use App\Lifecycle\LifecycleTransitionInterface;
use App\Security\TenantOwnership;
use App\Service\Workflow\WorkflowSubjectResolver;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * When a WorkflowInstance reaches status 'approved', applies the record's lifecycle
 * transitions through LifecycleService (the one status writer). Bridges the
 * multi-step approval-chain system (WorkflowInstance/WorkflowStep) with the
 * Symfony-Workflow-backed state machine.
 *
 * Mapping from record type → lifecycle workflow + transitions is configured
 * in `config/packages/lifecycle.yaml` under the `lifecycle.approval_bridges`
 * parameter. Keys are the ONE spelling a chain stores as its entity type
 * ({@see WorkflowSubjectResolver::recordClass()}: `Document`, never a class name — an unknown
 * key throws when the listener is built, so a bridge cannot silently never fire);
 * each value supplies:
 *   - workflow:     Symfony Workflow name (registered in config/workflows/*.yaml)
 *   - transitions:  transition names applied in order; one the record's current place does not
 *                   allow (a document already in review skips `submit_for_review`) is passed over
 *
 * The acting person is the approver of the chain's last step, so the facade checks THEIR
 * roles with the record's own rules (a policy document is approved by CISO or top management,
 * S28) and the evidence names them (S12). A chain whose last approver may not take the step
 * leaves the record where it is for a person; nothing runs as an automatic actor.
 *
 * The transitions run in postFlush, after the flush that approved the chain (the facade flushes; a flush
 * inside postUpdate would re-enter the running commit, pitfall 1b).
 *
 * Strictly best-effort like FieldCompletionAutoTransition: exceptions are logged and suppressed so
 * the original WorkflowInstance update is never rolled back.
 *
 * @see config/packages/lifecycle.yaml  lifecycle.approval_bridges parameter
 */
#[AsDoctrineListener(event: Events::postUpdate)]
#[AsDoctrineListener(event: Events::postFlush)]
final class WorkflowAutoProgressionBridge
{
    /** @var list<array{WorkflowInstance, EntityManagerInterface}> chains approved by the running flush */
    private array $pending = [];

    /**
     * @param array<string, array{workflow: string, transitions: list<string>}> $bridges
     */
    public function __construct(
        private readonly LifecycleTransitionInterface $lifecycleService,
        private readonly array $bridges = [],
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
        foreach (array_keys($this->bridges) as $type) {
            if (WorkflowSubjectResolver::recordClass((string) $type) === null) {
                // @intentional-assertion: config-time guard, a bridge keyed by an unknown type could never fire
                throw new \InvalidArgumentException(sprintf(
                    'lifecycle.approval_bridges key "%s" is no stored approval-chain entity type (use the short type such as "Document", see WorkflowSubjectResolver).',
                    $type,
                ));
            }
        }
    }

    public function postUpdate(PostUpdateEventArgs $event): void
    {
        $entity = $event->getObject();

        if (!$entity instanceof WorkflowInstance) {
            return;
        }

        if ($entity->getStatus() !== WorkflowInstanceStatus::Approved->value) {
            return;
        }

        // Only the flush that approves it: a later save of the finished chain must not re-approve a record a person reopened.
        $em = $event->getObjectManager();
        $changes = $em->getUnitOfWork()->getEntityChangeSet($entity);
        if (isset($changes['status']) && isset($this->bridges[(string) $entity->getEntityType()])) {
            $this->pending[] = [$entity, $em];
        }
    }

    public function postFlush(PostFlushEventArgs $event): void
    {
        if ($this->pending === []) {
            return;
        }
        $pending = $this->pending;
        $this->pending = []; // first: the facade's own flush comes back through here
        foreach ($pending as [$instance, $em]) {
            $this->bridge($instance, $em);
        }
    }

    private function bridge(WorkflowInstance $entity, EntityManagerInterface $em): void
    {
        $type = (string) $entity->getEntityType();
        $bridge = $this->bridges[$type];

        // S38: only the chain's own organisation's record, never one a chain points at elsewhere.
        $parent = (new WorkflowSubjectResolver($em))->ofInstance($entity);
        if ($parent === null) {
            return;
        }

        $approver = $this->lastApprover($entity, $em);
        if (!$approver instanceof User) {
            $this->logger->notice('[WorkflowAutoProgressionBridge] No approver of the last step found, record left for a person', [
                'entity' => $type,
                'instance' => $entity->getId(),
            ]);

            return;
        }

        foreach ($bridge['transitions'] as $transition) {
            try {
                $this->lifecycleService->transition(
                    $parent,
                    $bridge['workflow'],
                    $transition,
                    $approver,
                    'Bridged from approval-chain (WorkflowInstance#' . $entity->getId() . ')',
                );
            } catch (InvalidTransitionException $e) {
                // The record is already past this step (or not at it): nothing to do for it.
                $this->logger->info('[WorkflowAutoProgressionBridge] Bridged transition not applicable', [
                    'entity' => $type,
                    'transition' => $transition,
                    'error' => $e->getMessage(),
                ]);
            } catch (TransitionAccessDeniedException|FourEyesRequiredException $e) {
                // The approver may not take this step on this record: it waits for a person who may.
                $this->logger->notice('[WorkflowAutoProgressionBridge] Bridged transition left for a person with the right', [
                    'entity' => $type,
                    'workflow' => $bridge['workflow'],
                    'transition' => $transition,
                ]);

                return;
            } catch (\Throwable $e) {
                // Best-effort: never abort the WorkflowInstance update
                $this->logger->warning('[WorkflowAutoProgressionBridge] Bridged transition failed', [
                    'entity' => $type,
                    'workflow' => $bridge['workflow'],
                    'transition' => $transition,
                    'error' => $e->getMessage(),
                ]);

                return;
            }
        }
    }

    /** The person who approved the chain's last step (organisation of the chain only). */
    private function lastApprover(WorkflowInstance $instance, EntityManagerInterface $em): ?User
    {
        foreach (array_reverse($instance->getApprovalHistory() ?? []) as $entry) {
            if (($entry['action'] ?? null) !== 'approved' || !isset($entry['approver_id'])) {
                continue;
            }
            $user = $em->find(User::class, (int) $entry['approver_id']);

            return $user instanceof User && TenantOwnership::isSameTenant($user->getTenant(), $instance->getTenant()) ? $user : null;
        }

        return null;
    }
}
