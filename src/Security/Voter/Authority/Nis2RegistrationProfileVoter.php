<?php

declare(strict_types=1);

namespace App\Security\Voter\Authority;

use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\User;
use App\Security\Voter\HoldingTreeAccessTrait;
use App\Service\Responsibility\ResponsibilityResolver;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Voter for NIS-2 BSI Registration Profile.
 *
 * Permissions:
 *  - VIEW          ROLE_MANAGER (read profile + export page)
 *  - EDIT          ROLE_MANAGER (fill mandatory fields)
 *  - EXPORT        ROLE_MANAGER (download JSON)
 *  - MARK_REPORTED same as EDIT: whoever the deadline reaches may close it (the
 *                  registration deadline goes to the named contacts, ISB and CISO;
 *                  the confirmation of the BSI portal submission is their act)
 *
 * Tenant isolation is enforced via TenantContext — the controller
 * resolves the profile from the current tenant before calling this voter.
 * @extends Voter<string, mixed>
 */
final class Nis2RegistrationProfileVoter extends Voter
{
    use HoldingTreeAccessTrait;

    public function __construct(
        private readonly RoleHierarchyInterface $roleHierarchy,
        // The named security / reporting contacts (and their deputy) are reminded
        // to keep the registration current, so they may view and edit it.
        #[Autowire(lazy: true)]
        private readonly ?ResponsibilityResolver $responsibility = null,
    ) {
    }

    protected function getRoleHierarchy(): RoleHierarchyInterface
    {
        return $this->roleHierarchy;
    }

    public const string VIEW          = 'view';
    public const string EDIT          = 'edit';
    public const string EXPORT        = 'export';
    public const string MARK_REPORTED = 'mark_reported';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EDIT, self::EXPORT, self::MARK_REPORTED], true)
            && $subject instanceof Nis2RegistrationProfile;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        // Tenant scope: SUPER_ADMIN everywhere; everyone else only inside the
        // own tenant (holding roles may read descendants); role rules below.
        /** @var Nis2RegistrationProfile $profile */
        $profile = $subject;
        $isRead = in_array($attribute, [self::VIEW, self::EXPORT], true);
        if (!$this->hasReachableRole($user, 'ROLE_SUPER_ADMIN')
            && !$this->isInTenantScope($user, $profile->getTenant(), $isRead)) {
            return false;
        }

        return match ($attribute) {
            self::VIEW, self::EDIT, self::EXPORT, self::MARK_REPORTED => $this->hasReachableRole($user, 'ROLE_MANAGER')
                || ($this->responsibility?->isResponsibleFor($user, $profile) ?? false),
            default                              => false,
        };
    }
}
