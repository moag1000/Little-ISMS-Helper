<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\Role;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * One role choice (#1745): the permission set of a system role follows the role
 * stored on the account, whichever way the account is written — form, SSO
 * sign-in, CSV import, bulk action, setup, console. Placed at the one place every
 * write passes, so no path can leave a role without its set.
 *
 * Only when an account is new or its stored roles change; an account that is
 * saved otherwise keeps the sets it has. An account that stores no role (created by SAML or Azure sign-in)
 * counts as ROLE_USER, so it gets that set too. Holding roles (ROLE_GROUP_CISO …) are
 * not stored roles and are never touched here.
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class SystemRoleSetListener
{
    /** The stored roles whose permission set follows them (the roles of the upper list in the user form). */
    public const array FOLLOWED_ROLES = [
        'ROLE_USER', 'ROLE_AUDITOR', 'ROLE_MANAGER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN',
        'ROLE_CISO', 'ROLE_RISK_MANAGER', 'ROLE_DPO', 'ROLE_COMPLIANCE_MANAGER',
        'ROLE_ISB', 'ROLE_BCM_OFFICER', 'ROLE_TOP_MGMT',
    ];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $meta = $em->getClassMetadata(User::class);

        $work = [];
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($entity instanceof User) {
                $work[] = [$entity, true];
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($entity instanceof User && array_key_exists('roles', $uow->getEntityChangeSet($entity))) {
                $work[] = [$entity, false];
            }
        }
        if ($work === []) {
            return;
        }

        /** @var array<string, Role> $sets */
        $sets = [];
        foreach ($em->getRepository(Role::class)->findBy(['isSystemRole' => true]) as $role) {
            if (in_array($role->getName(), self::FOLLOWED_ROLES, true)) {
                $sets[(string) $role->getName()] = $role;
            }
        }

        foreach ($work as [$user, $isNew]) {
            $chosen = $user->getRoleChoice();
            $changed = false;
            foreach ($sets as $name => $set) {
                $has = $user->getCustomRoles()->contains($set);
                if (in_array($name, $chosen, true) && !$has) {
                    $user->addCustomRole($set);
                    $changed = true;
                } elseif (!in_array($name, $chosen, true) && $has) {
                    $user->removeCustomRole($set);
                    $changed = true;
                }
            }
            if ($changed) {
                $isNew ? $uow->computeChangeSet($meta, $user) : $uow->recomputeSingleEntityChangeSet($meta, $user);
            }
        }
    }
}
