<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Tenant;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Lifecycle\Config\LifecycleConfigResolverInterface;
use App\Lifecycle\EntityTypeRegistry;
use App\Lifecycle\StatusValue;
use App\Lifecycle\FourEyes\LifecycleCountersign;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Lifecycle\Exception\ReasonRequiredException;
use App\Lifecycle\InvalidTransitionException;
use App\Lifecycle\LifecycleService;
use App\Repository\AuditLogRepository;
use App\Repository\UserRepository;
use App\Security\TenantOwnership;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\Registry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
class LifecycleController extends AbstractController
{
    private const string APPROVER_INVALID = 'four_eyes_approver_invalid';
    private const string APPROVER_INVALID_MESSAGE =
        'Approver ungültig: unbekannt oder nicht aus der Organisation des Datensatzes.';
    private const string CHAIN_STEP = 'approval_chain_step';
    private const string CHAIN_STEP_MESSAGE =
        'Freigabeketten werden Schritt für Schritt in der Freigabe entschieden, nicht über den Status.';
    private const string COUNTERSIGN_MESSAGE =
        'Gegenzeichnung angefragt. Die zweite Person bestätigt in ihrer Sitzung (Vier-Augen-Eingang, Mein Tag).';
    /** S27: a running approval chain is decided step by step (WorkflowService), never here. */
    private const string APPROVAL_CHAIN_WORKFLOW = 'workflow_instance_lifecycle';

    public function __construct(
        private readonly EntityTypeRegistry $entityRegistry,
        private readonly EntityManagerInterface $em,
        private readonly LifecycleService $lifecycle,
        private readonly LifecycleConfigResolverInterface $resolver,
        private readonly Registry $workflowRegistry,
        private readonly AuditLogRepository $auditLogRepository,
        private readonly UserRepository $userRepository,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly LifecycleCountersign $countersign,
        private readonly ModuleConfigurationService $moduleConfiguration,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/lifecycle/{entityType}/{id}/transition', name: 'app_lifecycle_transition', methods: ['POST'])]
    // fetch() callers (lifecycle_dropdown_controller.js) send the token as X-CSRF-Token header.
    #[IsCsrfTokenValid('lifecycle_transition', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function transition(string $entityType, int $id, Request $request): JsonResponse
    {
        $mapping = $this->entityRegistry->lookup($entityType);
        if ($mapping === null) {
            return $this->jsonError(404, 'unknown_entity_type', sprintf('Lifecycle für Typ "%s" nicht konfiguriert.', $entityType));
        }
        if (($refusal = $this->moduleRefusal($entityType)) !== null) {
            return $refusal;
        }

        if ($mapping['workflow'] === self::APPROVAL_CHAIN_WORKFLOW) {
            return $this->jsonError(422, self::CHAIN_STEP, self::CHAIN_STEP_MESSAGE);
        }

        $entity = $this->em->getRepository($mapping['class'])->find($id);
        if ($entity === null || !$this->isRecordInScope($entity)) {
            return $this->jsonError(404, 'not_found', 'Entity nicht gefunden.');
        }

        $payload = json_decode($request->getContent(), true) ?: [];
        $transitionName = (string) ($payload['transition'] ?? '');
        $reason = $payload['reason'] ?? null;
        $clientVersion = $payload['lock_version'] ?? null;
        $fourEyesApproverId = $payload['four_eyes_approver_id'] ?? null;

        if (method_exists($entity, 'getLockVersion') && $clientVersion !== null
            && (int) $entity->getLockVersion() !== (int) $clientVersion) {
            return $this->jsonError(409, 'version_conflict', 'Entity wurde geändert — neu laden.', [
                'current_version' => $entity->getLockVersion(),
                'client_version' => $clientVersion,
            ]);
        }

        if (!$this->isGranted(sprintf('lifecycle.%s.%s', $mapping['workflow'], $transitionName), $entity)) {
            return $this->jsonError(403, 'forbidden', sprintf('Berechtigung fehlt für Transition "%s".', $transitionName));
        }

        // S27: `four_eyes_approver_id` names whom to ask, it never confirms anything.
        $designated = null;
        if ($fourEyesApproverId !== null) {
            $designated = $this->userRepository->find((int) $fourEyesApproverId);
            // Unknown id and user of another organisation answer identically, so
            // the endpoint does not reveal which user ids exist elsewhere.
            if (!$designated instanceof User || $this->isApproverOutsideRecordTenant($designated, $entity)) {
                return $this->jsonError(422, self::APPROVER_INVALID, self::APPROVER_INVALID_MESSAGE);
            }
        }

        $actor = $this->getUser();
        try {
            if ($actor instanceof User && $this->countersign->needsCountersign($entity, $mapping['workflow'], $transitionName, $actor)) {
                $countersign = $this->countersign->request(
                    $entity,
                    $entityType,
                    $mapping['workflow'],
                    $transitionName,
                    $actor,
                    is_string($reason) ? $reason : null,
                    $designated,
                );

                return new JsonResponse([
                    'status' => (method_exists($entity, 'getStatus') ? $entity->getStatus() : null),
                    'countersign_requested' => true,
                    'request_id' => $countersign->getId(),
                    'message' => self::COUNTERSIGN_MESSAGE,
                ], 202);
            }

            $this->lifecycle->transition(
                $entity,
                $mapping['workflow'],
                $transitionName,
                $actor instanceof User ? $actor : null,
                is_string($reason) ? $reason : null,
            );
        } catch (BusinessRuleException $e) {
            return $this->jsonError(422, self::APPROVER_INVALID, $this->ruleMessage($e));
        } catch (ReasonRequiredException $e) {
            return $this->jsonError(422, 'reason_required', $e->getMessage());
        } catch (FourEyesRequiredException $e) {
            $known = in_array($e->reasonCode, ['same_user', 'missing_approver', 'approver_lacks_role'], true);

            return $this->jsonError(422, 'four_eyes_required', $known
                ? $this->translator->trans('approval.error.four_eyes.' . $e->reasonCode, [], 'workflows')
                : $e->getMessage(), [
                'reason_code' => $e->reasonCode,
            ]);
        } catch (InvalidTransitionException $e) {
            return $this->jsonError(422, 'invalid_transition', $e->getMessage(), ['allowed' => $e->allowedTransitions ?? []]);
        } catch (OptimisticLockException) {
            return $this->jsonError(409, 'version_conflict', 'Entity wurde gleichzeitig editiert — neu laden.');
        }

        $workflow = $this->workflowRegistry->get($entity, $mapping['workflow']);
        $allowedNext = array_map(static fn ($t) => $t->getName(), $workflow->getEnabledTransitions($entity));

        return new JsonResponse([
            'status' => (method_exists($entity, 'getStatus') ? $entity->getStatus() : null),
            'lock_version' => method_exists($entity, 'getLockVersion') ? $entity->getLockVersion() : null,
            'allowed_next' => $allowedNext,
        ]);
    }

    #[Route('/lifecycle/{entityType}/bulk-transition', name: 'app_lifecycle_bulk_transition', methods: ['POST'])]
    #[IsCsrfTokenValid('lifecycle_bulk_transition', tokenKey: 'X-CSRF-Token', tokenSource: IsCsrfTokenValid::SOURCE_HEADER)]
    public function bulkTransition(string $entityType, Request $request): JsonResponse
    {
        $mapping = $this->entityRegistry->lookup($entityType);
        if ($mapping === null) {
            return $this->jsonError(404, 'unknown_entity_type', sprintf('Lifecycle für Typ "%s" nicht konfiguriert.', $entityType));
        }
        if (($refusal = $this->moduleRefusal($entityType)) !== null) {
            return $refusal;
        }

        if ($mapping['workflow'] === self::APPROVAL_CHAIN_WORKFLOW) {
            return $this->jsonError(422, self::CHAIN_STEP, self::CHAIN_STEP_MESSAGE);
        }

        $payload = json_decode($request->getContent(), true) ?: [];
        $transitionName = (string) ($payload['transition'] ?? '');
        $ids = $payload['ids'] ?? [];
        $reason = $payload['reason'] ?? null;
        $fourEyesApproverId = $payload['four_eyes_approver_id'] ?? null;

        if (!is_array($ids) || $ids === []) {
            return $this->jsonError(422, 'no_ids', 'Mindestens eine ID erforderlich.');
        }

        // S27: the named person is asked to counter-sign, never taken as approver.
        $designated = null;
        $approverInvalid = false;
        if ($fourEyesApproverId !== null) {
            $designated = $this->userRepository->find((int) $fourEyesApproverId);
            // Reported per record like an approver of another organisation, so
            // an unknown id is indistinguishable from a foreign one.
            $approverInvalid = !$designated instanceof User;
        }
        $actor = $this->getUser();

        $succeeded = [];
        $countersignRequested = [];
        $failed = [];
        $perEntityData = [];
        $repo = $this->em->getRepository($mapping['class']);

        foreach ($ids as $id) {
            $entity = $repo->find((int) $id);
            // A record of another organisation answers like a missing one.
            if ($entity === null || !$this->isBulkTargetInScope($entity)) {
                $failed[(string) $id] = 'not_found';
                continue;
            }
            if (!$this->isGranted(sprintf('lifecycle.%s.%s', $mapping['workflow'], $transitionName), $entity)) {
                $failed[(string) $id] = 'forbidden';
                continue;
            }
            $foreignApprover = $designated instanceof User && $this->isApproverOutsideRecordTenant($designated, $entity);
            if ($approverInvalid || $foreignApprover) {
                $failed[(string) $id] = self::APPROVER_INVALID;
                continue;
            }
            try {
                if ($actor instanceof User && $this->countersign->needsCountersign($entity, $mapping['workflow'], $transitionName, $actor)) {
                    $countersignRequested[(string) $id] = $this->countersign->request(
                        $entity,
                        $entityType,
                        $mapping['workflow'],
                        $transitionName,
                        $actor,
                        is_string($reason) ? $reason : null,
                        $designated,
                    )->getId();
                    continue;
                }
                $this->lifecycle->transition(
                    $entity,
                    $mapping['workflow'],
                    $transitionName,
                    $actor instanceof User ? $actor : null,
                    is_string($reason) ? $reason : null,
                );
                $succeeded[] = (int) $id;
                $perEntityData[] = [
                    'action' => 'update',
                    'entity_id' => (int) $id,
                    'new_values' => ['status' => (method_exists($entity, 'getStatus') ? $entity->getStatus() : null), 'transition' => $transitionName],
                ];
            } catch (\Throwable $e) {
                $failed[(string) $id] = substr($e->getMessage(), 0, 200);
            }
        }

        // One batch entry + one row per changed record (ISO 27001 Cl. 7.5.3);
        // the returned id is the batch id of those rows.
        $batchId = null;
        if ($perEntityData !== []) {
            $shortName = (new \ReflectionClass($mapping['class']))->getShortName();
            $batchId = $this->auditLogger->logBulk(
                eventType: 'bulk_lifecycle_transition',
                entityType: $shortName,
                batchData: [
                    'workflow' => $mapping['workflow'],
                    'transition' => $transitionName,
                    'count' => count($perEntityData),
                    'failed' => count($failed),
                ],
                perEntityData: $perEntityData,
                description: sprintf(
                    'Bulk lifecycle transition "%s" of %d %s records',
                    $transitionName,
                    count($perEntityData),
                    $shortName,
                ),
            );
        }

        return new JsonResponse([
            'succeeded' => $succeeded,
            'countersign_requested' => $countersignRequested,
            'failed' => $failed,
            'audit_log_batch_id' => $batchId,
        ]);
    }

    #[Route('/lifecycle/{entityType}/{id}/allowed-transitions', name: 'app_lifecycle_allowed', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED_REMEMBERED')]
    public function allowedTransitions(string $entityType, int $id): JsonResponse
    {
        $mapping = $this->entityRegistry->lookup($entityType);
        if ($mapping === null) {
            return $this->jsonError(404, 'unknown_entity_type', sprintf('Lifecycle für Typ "%s" nicht konfiguriert.', $entityType));
        }
        if (($refusal = $this->moduleRefusal($entityType)) !== null) {
            return $refusal;
        }

        $entity = $this->em->getRepository($mapping['class'])->find($id);
        if ($entity === null || !$this->isRecordInScope($entity)) {
            return $this->jsonError(404, 'not_found', 'Entity nicht gefunden.');
        }

        $workflow = $this->workflowRegistry->get($entity, $mapping['workflow']);
        $current = StatusValue::of($entity);
        // A running approval chain offers no status buttons: its steps are decided in the approval (S27).
        $candidates = $mapping['workflow'] === self::APPROVAL_CHAIN_WORKFLOW ? [] : $workflow->getEnabledTransitions($entity);

        $allowed = [];
        $withheldRoles = [];
        foreach ($candidates as $t) {
            $attr = sprintf('lifecycle.%s.%s', $mapping['workflow'], $t->getName());
            $effective = $this->resolver->resolve($entity, $mapping['workflow'], $t->getName());
            if (!$this->isGranted($attr, $entity)) {
                foreach ((array) ($effective['roles'] ?? []) as $role) {
                    if (is_string($role)) {
                        $withheldRoles[$role] = $this->translator->trans('lifecycle.dropdown.role.' . $role, [], 'lifecycle');
                    }
                }
                continue;
            }
            $fourEyes = (bool) ($effective['four_eyes'] ?? false);
            // Nobody else could countersign here (one-person organisation): the actor signs alone and
            // names, in the reason, who countersigned outside the system — the dropdown has to ask for it.
            $actor = $this->getUser();
            $offline = $fourEyes && $actor instanceof User
                && !$this->countersign->needsCountersign($entity, $mapping['workflow'], $t->getName(), $actor);
            $allowed[] = [
                'name' => $t->getName(),
                'to' => $t->getTos()[0] ?? null,
                'label' => $this->label('lifecycle.transition.' . $t->getName()),
                'to_label' => isset($t->getTos()[0]) ? $this->label('lifecycle.' . $t->getTos()[0]) : null,
                'reason_required' => (bool) ($effective['reason_required'] ?? false) || $offline,
                'offline_signature' => $offline,
                'four_eyes_required' => $fourEyes,
                'roles' => $effective['roles'] ?? [],
            ];
        }

        return new JsonResponse([
            'current_status' => $current,
            'lock_version' => method_exists($entity, 'getLockVersion') ? $entity->getLockVersion() : null,
            'allowed_transitions' => $allowed,
            // An empty menu says who can do what is withheld from this person (#1662), not just "nothing".
            'withheld_hint' => $allowed === [] && $withheldRoles !== []
                ? $this->translator->trans('lifecycle.dropdown.withheld', ['%roles%' => implode(', ', array_map(static fn (string $r, string $label): string => str_starts_with($label, 'lifecycle.dropdown.role.') ? $r : $label, array_keys($withheldRoles), $withheldRoles))], 'lifecycle')
                : null,
        ]);
    }

    /** A refused rule is told in the person's language where its code has a text; otherwise as thrown. */
    private function ruleMessage(BusinessRuleException $e): string
    {
        $code = $e->getRuleCode();
        if ($code !== null) {
            $key = 'business_rule.' . $code;
            $text = $this->translator->trans($key, $e->getMessageParams(), 'workflows');
            if ($text !== $key) {
                return $text;
            }
        }

        return $e->getMessage();
    }

    /** The menu's words in the person's language; null (the menu spells the key out) where no text exists. */
    private function label(string $key): ?string
    {
        $text = $this->translator->trans($key, [], 'lifecycle');

        return $text === $key ? null : $text;
    }

    /**
     * GET /lifecycle/{entityType}/{id}/history
     * Returns a Turbo-Frame fragment with status-change audit log rows.
     */
    #[Route('/lifecycle/{entityType}/{id}/history', name: 'app_lifecycle_history', methods: ['GET'])]
    public function history(string $entityType, int $id): Response
    {
        // Auth must precede entity lookup — otherwise unknown/missing entities
        // leak as 404 to anonymous callers instead of being refused with 403.
        // IS_AUTHENTICATED_REMEMBERED covers both fresh-login + remember-me cookie,
        // matching the parent show-page's auth tier.
        if (!$this->isGranted('IS_AUTHENTICATED_REMEMBERED')) {
            return $this->jsonError(403, 'forbidden', 'Authentifizierung erforderlich.');
        }

        $mapping = $this->entityRegistry->lookup($entityType);
        if ($mapping === null) {
            return $this->jsonError(404, 'unknown_entity_type', sprintf('Lifecycle für Typ "%s" nicht konfiguriert.', $entityType));
        }
        if (($refusal = $this->moduleRefusal($entityType)) !== null) {
            return $refusal;
        }

        $entity = $this->em->getRepository($mapping['class'])->find($id);
        if ($entity === null || !$this->isRecordInScope($entity)) {
            return $this->jsonError(404, 'not_found', 'Entity nicht gefunden.');
        }
        // The history of a record about a person is read like the record itself (S46, AL-20).
        if (!$this->isGranted(\App\Security\Voter\PersonalDataRecordVoter::VIEW, $entity)) {
            return $this->jsonError(403, 'forbidden', 'Keine Berechtigung für diesen Datensatz.');
        }

        // Derive audit log entity type from FQCN short name (e.g. "Document", "ProcessingActivity")
        $shortName = (new \ReflectionClass($mapping['class']))->getShortName();
        $entries = $this->auditLogRepository->findByEntity($shortName, $id);

        // Filter to status-change events only
        $statusEntries = array_filter($entries, static function ($entry): bool {
            $action = $entry->getAction() ?? '';
            if (str_contains($action, 'lifecycle') || str_contains($action, 'status')) {
                return true;
            }
            $new = $entry->getNewValues() ?? '';
            return str_contains($new, '"status"') || str_contains($new, "'status'");
        });

        return $this->render('_components/_lifecycle_history_rows.html.twig', [
            'entity_type' => $entityType,
            'entity_id'   => $id,
            'entries'     => array_values($statusEntries),
        ]);
    }

    /**
     * The four-eyes approver comes from the request body (user id), and `User`
     * is not covered by the Doctrine TenantFilter: an approver of another
     * organisation than the record's must be refused.
     */
    private function isApproverOutsideRecordTenant(User $approver, object $entity): bool
    {
        if (!method_exists($entity, 'getTenant')) {
            return false;
        }

        return !TenantOwnership::isSameTenant($approver->getTenant(), $entity->getTenant());
    }

    /**
     * Bulk writes follow the own-organisation record scope of every other bulk
     * endpoint ({@see TenantOwnership::isInContextScope()}). An organisation
     * record is checked like its administration page; global catalogue rows
     * (no tenant column) are left to the transition voter.
     */
    private function isBulkTargetInScope(object $entity): bool
    {
        if ($this->isGranted('ROLE_SUPER_ADMIN')) {
            return true;
        }
        if ($entity instanceof Tenant) {
            return $this->tenantContext->canAccessTenant($entity);
        }
        if (!method_exists($entity, 'getTenant')) {
            return true;
        }

        return TenantOwnership::isInContextScope($entity, $this->tenantContext, false);
    }

    /**
     * S35: the module of the record type decides for every lifecycle path (transition, bulk, allowed, history) —
     * with the module off the type answers like an unknown one (403, no hint of existing records).
     */
    private function moduleRefusal(string $entityType): ?JsonResponse
    {
        $module = $this->entityRegistry->moduleOf($entityType);
        if ($module === null || $this->moduleConfiguration->isModuleActive($module)) {
            return null;
        }

        return $this->jsonError(403, 'module_not_active', sprintf('Modul "%s" ist nicht aktiviert.', $module));
    }

    private function jsonError(int $code, string $errorCode, string $message, array $details = []): JsonResponse
    {
        return new JsonResponse([
            'error' => $errorCode,
            'message' => $message,
            'details' => $details,
        ], $code);
    }

    /**
     * The tenant filter does not cover every lifecycle type (Tenant itself is
     * exempt), so the history checks the owning organisation explicitly: own
     * organisation or below, like the record's show page. Global catalogue
     * rows (role, permission) have no owner and stay readable.
     */
    private function isRecordInScope(object $entity): bool
    {
        if ($this->isGranted('ROLE_SUPER_ADMIN')) {
            return true;
        }

        $owner = match (true) {
            $entity instanceof Tenant => $entity,
            method_exists($entity, 'getTenant') => $entity->getTenant(),
            default => null,
        };
        if ($owner === null) {
            return !method_exists($entity, 'getTenant') && !$entity instanceof Tenant;
        }

        return $owner instanceof Tenant && $this->tenantContext->canAccessTenant($owner);
    }
}
