<?php

declare(strict_types=1);

namespace App\Lifecycle\EventListener;

use App\Entity\User;
use App\Lifecycle\Config\LifecycleConfigResolverInterface;
use App\Lifecycle\EligibleApprovers;
use App\Lifecycle\Exception\FourEyesRequiredException;
use App\Repository\UserRepository;
use App\Security\Authority\ExplicitRole;
use App\Security\RoleNames;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Workflow\Event\TransitionEvent;

/**
 * Pre-apply validator: when transition metadata declares
 * `four_eyes: true` (YAML or DB-overlay), the context-array passed to
 * `Workflow::apply()` MUST contain a `four_eyes_approver` (App\Entity\User)
 * that:
 *   1. is non-null
 *   2. differs from the `user` (initiator) — UNLESS nobody else in the
 *      tenant could approve (single-user-tenant escape, see below)
 *   3. carries at least one of the `roles` listed in the transition metadata,
 *      resolved through the Symfony role hierarchy (ROLE_DPO / ROLE_ADMIN
 *      reach ROLE_MANAGER) — UNLESS the caller sets
 *      `four_eyes_approver_authorized: true`, meaning it has already
 *      verified the approver's authority against a more specific rule
 *      (WorkflowService: the step's approver_role / approver_users).
 *      The distinct-user rule (2) is never waived by that flag.
 *
 * Otherwise throws FourEyesRequiredException (caught by LifecycleService
 * + translated to 422 in LifecycleController).
 *
 * ── Automatic actors ────────────────────────────────────────────────────
 * When the caller is automatic (`four_eyes_automatic: true` — the
 * time-based cron, the field-completion listener, the deprecated
 * auto-progression service) a four-eyes transition is always refused
 * (reason code `automatic_actor`), before any approver or escape logic.
 * Automatic progression never satisfies the two-person rule; the step
 * stays pending for a human approval. This is the single place that
 * decides it — callers only declare that they are automatic.
 *
 * ── Single-user-tenant escape (KMU pragma) ──────────────────────────────
 * Many KMU run their ISMS as a one-person operation (ISB == Geschäftsführer).
 * Hard-blocking 4-eyes would make the tool unusable for them. So if nobody
 * else in the tenant could act as the second approver, self-approval is
 * permitted. "Nobody else" means: when the caller passes
 * `four_eyes_eligible_approvers` ({@see EligibleApprovers} — WorkflowService:
 * users eligible for the authorising step), no OTHER active tenant user
 * matches it; otherwise at most one active user carries any of the
 * transition's required roles. Both are counted with one query over the
 * roles reaching the required ones through the role hierarchy. Conditions:
 *   - the caller has not disabled the escape
 *     (`four_eyes_self_approval_escape: false` — used when the only reason
 *     available is system-generated, e.g. the policy-section host release)
 *   - a reason is in fact supplied (the offline counter-signature)
 *   - the audit-log records both `user` and `four_eyes_approver` as the
 *     SAME id, which makes the offline-sign-off auditable
 *
 * The expectation is that the user obtains an offline counter-signature
 * (paper, email, signed PDF) and documents it in the reason field —
 * "Offline-Gegenzeichnung durch Hr. Müller (Bürgermeister), Mail v. 12.05."
 *
 * ISO 27001:2022 Cl. 5.3 (Segregation of Duties) — required on destructive
 * / irreversible transitions: dispose, publish, close, approve, accept.
 *
 * Priority 40 = runs AFTER ReasonValidator (50). Reason gets validated first
 * so a UI can show "missing reason" + "missing approver" in the same
 * round-trip if both are absent.
 */
#[AsEventListener(event: 'workflow.transition', method: 'onTransition', priority: 40)]
final class FourEyesValidator
{
    public function __construct(
        private readonly LifecycleConfigResolverInterface $resolver,
        private readonly UserRepository $userRepository,
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    public function onTransition(TransitionEvent $event): void
    {
        $this->assertSatisfied(
            $event->getSubject(),
            $event->getWorkflowName(),
            $event->getTransition()->getName(),
            $event->getContext(),
        );
    }

    /**
     * Runs the four-eyes check without applying the transition. Callers
     * that must not leave partial writes behind when the transition is
     * refused (e.g. a section sign-off that releases a host workflow)
     * call this BEFORE mutating anything; the listener runs the very same
     * check again when the transition is applied.
     *
     * @param array<string, mixed> $context same keys LifecycleService passes
     *                                      to Workflow::apply()
     *
     * @throws FourEyesRequiredException
     */
    public function assertSatisfied(object $subject, string $workflowName, string $transitionName, array $context): void
    {
        $effective = $this->resolver->resolve($subject, $workflowName, $transitionName);

        if (($effective['four_eyes'] ?? false) !== true) {
            return;
        }

        if (($context['four_eyes_automatic'] ?? false) === true) {
            throw FourEyesRequiredException::automaticActor($workflowName, $transitionName);
        }

        $initiator = $context['user'] ?? null;
        $approver = $context['four_eyes_approver'] ?? null;
        $requiredRoles = $effective['roles'] ?? [];

        // ── Single-user-tenant escape ──────────────────────────────────────
        // If the tenant has exactly one active user holding any of the
        // required roles, allow self-approval (initiator == approver, or
        // approver omitted) on the condition that a reason is supplied.
        // The audit-log will reflect the same user as initiator + approver,
        // making the offline counter-signature traceable.
        //
        // The escape ONLY kicks in when the caller did NOT supply a distinct
        // approver. If a different valid approver is present, fall through to
        // the standard checks (approver-role + initiator≠approver) — those
        // succeed exactly when 4-eyes is genuinely satisfied. Without this
        // guard, two-step workflows where the controller already paired
        // (reporter → approver) would be falsely treated as single-user
        // setups and demand a reason they have no place to provide.
        $approverIsInitiator = $approver instanceof User
            && $initiator instanceof User
            && $initiator->getId() === $approver->getId();
        $approverOmitted = !($approver instanceof User);
        $escapeAllowed = ($context['four_eyes_self_approval_escape'] ?? true) !== false;
        $eligible = $context['four_eyes_eligible_approvers'] ?? null;
        if (($approverOmitted || $approverIsInitiator)
            && $escapeAllowed
            && $this->isSingleApproverTenant($initiator, $requiredRoles, $eligible instanceof EligibleApprovers ? $eligible : null)) {
            $reason = $context['reason'] ?? null;
            if (!is_string($reason) || trim($reason) === '') {
                // Force the user to document the offline-sign-off in the reason.
                // ReasonValidator at prio 50 already enforces this for transitions
                // with reason_required: true — this branch only triggers when the
                // YAML omitted reason_required but the single-approver-escape
                // still demands it for audit-trail integrity.
                throw FourEyesRequiredException::missing(
                    $workflowName,
                    $transitionName,
                );
            }
            // Self-approval permitted. Record the initiator as approver too
            // (audit-trail will surface "self-approved (single-user tenant)").
            return;
        }

        if (!$approver instanceof User) {
            throw FourEyesRequiredException::missing(
                $workflowName,
                $transitionName,
            );
        }

        if ($initiator instanceof User && $initiator->getId() === $approver->getId()) {
            throw FourEyesRequiredException::sameUser(
                $workflowName,
                $transitionName,
            );
        }

        // Approver authority already verified by the caller against a more
        // specific rule (workflow step approver_role / approver_users).
        if (($context['four_eyes_approver_authorized'] ?? false) === true) {
            return;
        }

        // Approver MUST carry one of the YAML `roles` for this transition.
        // Otherwise a regular USER could rubber-stamp a CISO-only transition
        // by submitting their own ID as approver. Defence-in-depth —
        // TransitionAccess (S21) already gates the acting person through the
        // LifecycleVoter; this keeps the rule for the approver on its own.
        if ($requiredRoles !== [] && !$this->approverHasAnyRole($approver, $requiredRoles)) {
            throw FourEyesRequiredException::approverLacksRole(
                $workflowName,
                $transitionName,
                $requiredRoles,
            );
        }
    }

    /**
     * True when somebody besides $initiator could confirm the four-eyes
     * transition — the counter-sign request then waits for that person
     * (S27). False in the single-approver organisation: the initiator signs
     * alone with a documented reason (escape above).
     */
    public function hasOtherApprover(object $subject, string $workflowName, string $transitionName, User $initiator): bool
    {
        $effective = $this->resolver->resolve($subject, $workflowName, $transitionName);
        /** @var array<int, string> $roles */
        $roles = array_values(array_filter((array) ($effective['roles'] ?? []), 'is_string'));

        return !$this->isSingleApproverTenant($initiator, $roles);
    }

    /**
     * True when nobody in the initiator's tenant besides the initiator could
     * act as the second approver. KMU-pragma documented in class doc-block.
     *
     * With $eligible (the caller's own approver rule, e.g. the workflow
     * step's approver_role / approver_users) the OTHER active tenant users
     * matching it are counted; otherwise the holders of the transition's
     * required roles. Both are single COUNT queries over the roles that
     * REACH the required ones through the role hierarchy — no user is
     * loaded, however large the organisation.
     *
     * @param array<int, string> $requiredRoles
     */
    private function isSingleApproverTenant(mixed $initiator, array $requiredRoles, ?EligibleApprovers $eligible = null): bool
    {
        if (!$initiator instanceof User) {
            return false;
        }
        $tenant = $initiator->getTenant();
        if ($tenant === null) {
            return false;
        }
        if ($eligible !== null) {
            return $this->userRepository->countActiveInTenantHoldingAny(
                $tenant,
                $this->rolesReaching($eligible->roles),
                $eligible->userIds,
                $initiator->getId(),
            ) === 0;
        }
        if ($requiredRoles === []) {
            // No role-gating on the transition — fall back to counting any
            // active tenant-user. If only one exists, escape applies.
            return $this->userRepository->countActiveByTenant($tenant) <= 1;
        }

        // Count with the same predicate the approver check uses (role
        // hierarchy + SUPER_ADMIN), so a DPO who inherits ROLE_MANAGER
        // counts as a second eligible approver.
        return $this->userRepository->countActiveInTenantHoldingAny(
            $tenant,
            $this->rolesReaching([...array_values($requiredRoles), 'ROLE_SUPER_ADMIN']),
        ) <= 1;
    }

    /**
     * Every role name whose reachable roles (security.yaml role_hierarchy)
     * include one of $targets — the targets themselves included. Only the
     * known Symfony roles ({@see RoleNames::RESERVED}, kept in sync with the
     * hierarchy by RoleNamesTest) can reach other roles; any other name
     * reaches only itself.
     *
     * @param list<string> $targets
     *
     * @return list<string>
     */
    private function rolesReaching(array $targets): array
    {
        $holders = $targets;
        foreach (RoleNames::RESERVED as $role) {
            if (array_intersect($targets, $this->roleHierarchy->getReachableRoleNames([$role])) !== []) {
                $holders[] = $role;
            }
        }

        return array_values(array_unique($holders));
    }

    /**
     * @param array<int, string> $requiredRoles
     */
    private function approverHasAnyRole(User $approver, array $requiredRoles): bool
    {
        // Resolve through the Symfony role hierarchy (security.yaml), the
        // same way isGranted() does: ROLE_ADMIN / ROLE_DPO / ROLE_CISO …
        // reach ROLE_MANAGER.
        $roots = $approver->getRoles();
        // S28 (F-10): for a step of the DPO or top management, the roles ROLE_ADMIN
        // inherits do not count — the second person holds a named role themselves.
        if (ExplicitRole::isReservedStep($requiredRoles)) {
            $roots = array_values(array_diff($roots, ExplicitRole::ADMIN));
        }
        $approverRoles = $this->roleHierarchy->getReachableRoleNames($roots);
        foreach ($requiredRoles as $required) {
            if (in_array($required, $approverRoles, true)) {
                return true;
            }
        }
        // ROLE_SUPER_ADMIN bypass — matches Symfony's role-hierarchy ergonomics
        // for the highest-tier admin. Aligns with TenantScopedAdminVoter which
        // also treats SUPER_ADMIN as a wildcard approver.
        return in_array('ROLE_SUPER_ADMIN', $approverRoles, true);
    }
}
