<?php

declare(strict_types=1);

namespace App\Security\Voter\Authority;

use App\Entity\Authority\DoraRegisterOfInformation;
use App\Entity\User;
use App\Security\Voter\HoldingTreeAccessTrait;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Voter for DORA Register of Information (RoI).
 *
 * Permissions:
 *  - VIEW          ROLE_MANAGER (read submission list + index page)
 *  - EXPORT        ROLE_MANAGER (generate + download XBRL)
 *  - MARK_SUBMITTED ROLE_MANAGER (record authority confirmation number: the role the export-due hint
 *                   reaches, so whoever is reminded may also settle it; #1598 pattern)
 *
 * Tenant isolation is enforced via TenantContext — the controller resolves
 * the record from the current tenant before calling this voter.
 * @extends Voter<string, mixed>
 */
final class DoraRoiVoter extends Voter
{
    use HoldingTreeAccessTrait;

    public function __construct(
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    protected function getRoleHierarchy(): RoleHierarchyInterface
    {
        return $this->roleHierarchy;
    }

    public const string VIEW           = 'view';
    public const string EXPORT         = 'export';
    public const string MARK_SUBMITTED = 'mark_submitted';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::VIEW, self::EXPORT, self::MARK_SUBMITTED], true)
            && $subject instanceof DoraRegisterOfInformation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User) {
            return false;
        }

        // Tenant scope: SUPER_ADMIN everywhere; everyone else only inside the
        // own tenant (holding roles may read descendants); role rules below.
        /** @var DoraRegisterOfInformation $register */
        $register = $subject;
        $isRead = in_array($attribute, [self::VIEW, self::EXPORT], true);
        if (!$this->hasReachableRole($user, 'ROLE_SUPER_ADMIN')
            && !$this->isInTenantScope($user, $register->getTenant(), $isRead)) {
            return false;
        }

        return match ($attribute) {
            self::VIEW, self::EXPORT, self::MARK_SUBMITTED => $this->hasReachableRole($user, 'ROLE_MANAGER'),
            default                   => false,
        };
    }
}
