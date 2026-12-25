<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/**
 * Permission Voter for granular access control
 *
 * Checks if users have specific permissions through their roles.
 * Integrates with Symfony's security system for fine-grained authorization.
 *
 * Usage in controllers:
 * $this->denyAccessUnlessGranted('TENANT_EDIT', $tenant);
 * $this->denyAccessUnlessGranted('USER_DELETE');
 *
 * Usage in templates:
 * {% if is_granted('TENANT_EDIT', tenant) %}
 *
 * ISO 27001:2022 A.5.18 (Access rights; 2013: A.9.2.2)
 * @extends Voter<string, mixed>
 */
final class PermissionVoter extends Voter
{
    public function __construct(
        private readonly RoleHierarchyInterface $roleHierarchy,
    ) {
    }

    // Admin permissions
    public const string ADMIN_ACCESS = 'ADMIN_ACCESS';
    public const string ADMIN_VIEW = 'ADMIN_VIEW';
    public const string ADMIN_EDIT = 'ADMIN_EDIT';
    public const string ADMIN_SETTINGS = 'ADMIN_SETTINGS';

    // User management permissions
    public const string USER_VIEW = 'USER_VIEW';
    public const string USER_CREATE = 'USER_CREATE';
    public const string USER_EDIT = 'USER_EDIT';
    public const string USER_DELETE = 'USER_DELETE';
    public const string USER_MANAGE_ROLES = 'USER_MANAGE_ROLES';

    // Tenant management permissions
    public const string TENANT_VIEW = 'TENANT_VIEW';
    public const string TENANT_CREATE = 'TENANT_CREATE';
    public const string TENANT_EDIT = 'TENANT_EDIT';
    public const string TENANT_DELETE = 'TENANT_DELETE';

    // Session management permissions
    public const string SESSION_VIEW = 'SESSION_VIEW';
    public const string SESSION_TERMINATE = 'SESSION_TERMINATE';

    // MFA management permissions
    public const string MFA_VIEW = 'MFA_VIEW';
    public const string MFA_MANAGE = 'MFA_MANAGE';
    public const string MFA_SETUP = 'MFA_SETUP';
    public const string MFA_DELETE = 'MFA_DELETE';

    // Module management permissions
    public const string MODULE_VIEW = 'MODULE_VIEW';
    public const string MODULE_MANAGE = 'MODULE_MANAGE';
    public const string MODULE_CONFIGURE = 'MODULE_CONFIGURE';

    // Role & Permission management
    public const string ROLE_VIEW = 'ROLE_VIEW';
    public const string ROLE_CREATE = 'ROLE_CREATE';
    public const string ROLE_EDIT = 'ROLE_EDIT';
    public const string ROLE_DELETE = 'ROLE_DELETE';

    // Compliance management permissions
    public const string COMPLIANCE_VIEW = 'COMPLIANCE_VIEW';
    public const string COMPLIANCE_MANAGE = 'COMPLIANCE_MANAGE';

    // Audit log permissions
    public const string AUDIT_VIEW = 'AUDIT_VIEW';
    public const string AUDIT_EXPORT = 'AUDIT_EXPORT';

    // System monitoring permissions
    public const string MONITORING_VIEW = 'MONITORING_VIEW';
    public const string MONITORING_MANAGE = 'MONITORING_MANAGE';
    public const string MONITORING_EXPORT = 'MONITORING_EXPORT';

    // Backup permissions
    public const string BACKUP_CREATE = 'BACKUP_CREATE';
    public const string BACKUP_RESTORE = 'BACKUP_RESTORE';

    /**
     * Permissions that act on the whole instance (shared database, code base, cache, logs
     * of every organisation, full restore). Only the super admin holds them: neither the
     * ROLE_ADMIN fallback nor a custom role an organisation admin builds can grant them,
     * because an organisation admin would otherwise act for every organisation (S13).
     */
    private const array INSTANCE_PERMISSIONS = [
        self::MONITORING_VIEW,
        self::MONITORING_MANAGE,
        self::MONITORING_EXPORT,
        self::BACKUP_RESTORE,
    ];

    /** @return list<string> the permissions only the super admin holds (tests, docs). */
    public static function instancePermissions(): array
    {
        return self::INSTANCE_PERMISSIONS;
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // Check if this voter supports the permission
        return in_array($attribute, [
            self::ADMIN_ACCESS,
            self::ADMIN_VIEW,
            self::ADMIN_EDIT,
            self::ADMIN_SETTINGS,
            self::USER_VIEW,
            self::USER_CREATE,
            self::USER_EDIT,
            self::USER_DELETE,
            self::USER_MANAGE_ROLES,
            self::TENANT_VIEW,
            self::TENANT_CREATE,
            self::TENANT_EDIT,
            self::TENANT_DELETE,
            self::SESSION_VIEW,
            self::SESSION_TERMINATE,
            self::MFA_VIEW,
            self::MFA_MANAGE,
            self::MFA_SETUP,
            self::MFA_DELETE,
            self::MODULE_VIEW,
            self::MODULE_MANAGE,
            self::MODULE_CONFIGURE,
            self::ROLE_VIEW,
            self::ROLE_CREATE,
            self::ROLE_EDIT,
            self::ROLE_DELETE,
            self::COMPLIANCE_VIEW,
            self::COMPLIANCE_MANAGE,
            self::AUDIT_VIEW,
            self::AUDIT_EXPORT,
            self::MONITORING_VIEW,
            self::MONITORING_MANAGE,
            self::MONITORING_EXPORT,
            self::BACKUP_CREATE,
            self::BACKUP_RESTORE,
        ]);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        // User must be logged in
        if (!$user instanceof User) {
            return false;
        }

        // Super admins have all permissions
        $reachableRoles = $this->roleHierarchy->getReachableRoleNames($user->getRoles());
        if (in_array('ROLE_SUPER_ADMIN', $reachableRoles, true)) {
            return true;
        }

        if (in_array($attribute, self::INSTANCE_PERMISSIONS, true)) {
            return false;
        }

        // Check if user has the permission through their roles
        return $this->hasPermission($user, $attribute);
    }

    private function hasPermission(User $user, string $permissionName): bool
    {
        // Get all custom roles for the user
        $customRoles = $user->getCustomRoles();

        foreach ($customRoles as $customRole) {
            $permissions = $customRole->getPermissions();

            foreach ($permissions as $permission) {
                if ($permission->getName() === $permissionName) {
                    return true;
                }
            }
        }

        // Fallback: ROLE_ADMIN has broad permissions for backward compatibility
        $reachableRoles = $this->roleHierarchy->getReachableRoleNames($user->getRoles());
        if (in_array('ROLE_ADMIN', $reachableRoles, true)) {
            // Instance permissions never reach this point (voteOnAttribute()).
            return true;
        }

        return false;
    }

    /**
     * Get all available permissions grouped by category
     */
    public static function getAllPermissions(): array
    {
        return [
            'admin' => [
                self::ADMIN_ACCESS => 'Access admin panel',
                self::ADMIN_VIEW => 'View admin dashboard and data',
                self::ADMIN_EDIT => 'Edit system settings',
                self::ADMIN_SETTINGS => 'Manage system settings',
            ],
            'user' => [
                self::USER_VIEW => 'View users',
                self::USER_CREATE => 'Create users',
                self::USER_EDIT => 'Edit users',
                self::USER_DELETE => 'Delete users',
                self::USER_MANAGE_ROLES => 'Manage user roles',
            ],
            'tenant' => [
                self::TENANT_VIEW => 'View tenants',
                self::TENANT_CREATE => 'Create tenants',
                self::TENANT_EDIT => 'Edit tenants',
                self::TENANT_DELETE => 'Delete tenants',
            ],
            'session' => [
                self::SESSION_VIEW => 'View active sessions',
                self::SESSION_TERMINATE => 'Terminate user sessions',
            ],
            'mfa' => [
                self::MFA_VIEW => 'View MFA tokens',
                self::MFA_MANAGE => 'Manage MFA tokens',
                self::MFA_SETUP => 'Setup MFA for users',
                self::MFA_DELETE => 'Delete MFA tokens',
            ],
            'module' => [
                self::MODULE_VIEW => 'View modules',
                self::MODULE_MANAGE => 'Manage modules (activate/deactivate)',
                self::MODULE_CONFIGURE => 'Configure modules',
            ],
            'role' => [
                self::ROLE_VIEW => 'View roles',
                self::ROLE_CREATE => 'Create roles',
                self::ROLE_EDIT => 'Edit roles',
                self::ROLE_DELETE => 'Delete roles',
            ],
            'compliance' => [
                self::COMPLIANCE_VIEW => 'View compliance frameworks',
                self::COMPLIANCE_MANAGE => 'Manage compliance frameworks',
            ],
            'audit' => [
                self::AUDIT_VIEW => 'View audit logs',
                self::AUDIT_EXPORT => 'Export audit logs',
            ],
            'monitoring' => [
                self::MONITORING_VIEW => 'View monitoring data',
                self::MONITORING_MANAGE => 'Manage monitoring (auto-fix)',
                self::MONITORING_EXPORT => 'Export monitoring data',
            ],
            'backup' => [
                self::BACKUP_CREATE => 'Create backups',
                self::BACKUP_RESTORE => 'Restore from backups',
            ],
        ];
    }
}
