<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\ApiToken;
use App\Entity\MfaToken;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Deactivating a user revokes all of the user's API tokens, in the same flush,
 * on every path that deactivates (user list toggle, user form, import, SSO
 * sync). The {@see \App\Security\UserChecker} already refuses a deactivated
 * user's token; revoking makes it stay dead when the account is switched back
 * on — the person then creates a new token (S1, wave 5).
 *
 * A role change (stored roles or custom roles, on every path: user form, bulk
 * role assignment, SSO login) revokes them too (S14): a token created for a
 * reading purpose must not silently gain the new rights. The browser session
 * re-authenticates on its own (Symfony compares the roles on refresh).
 *
 * A new password (on every path: profile, reset link, administrator, import) ends every API token
 * of the account, hand-made and OAuth alike: whoever held the old password or a stolen token must not keep
 * access. A changed second factor (S41) ends the OAuth grants of the person; hand-made tokens stay for
 * that (their lifetime is capped at 365 days). A login re-hash of the same password changes nothing
 * ({@see User::upgradePasswordHash()}).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class RevokeApiTokensOnDeactivationListener
{
    /** MfaToken columns that make it another factor (not counters, stamps or the use of a backup code). */
    private const array MFA_FACTOR_FIELDS = ['secret', 'credentialId', 'publicKey', 'tokenType', 'phoneNumber', 'backupCodes'];

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();

        /** @var array<int, User> $affected */
        $affected = [];
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof User || $entity->getId() === null) {
                continue;
            }
            $changeSet = array_filter($uow->getEntityChangeSet($entity), 'is_array');
            $deactivated = ($changeSet['isActive'][1] ?? null) === false;
            if ($deactivated || self::rolesChanged($changeSet['roles'] ?? null)) {
                $affected[$entity->getId()] = $entity;
            }
        }
        foreach ([...$uow->getScheduledCollectionUpdates(), ...$uow->getScheduledCollectionDeletions()] as $collection) {
            $owner = $collection->getOwner();
            if ($owner instanceof User && $owner->getId() !== null
                && $collection->getMapping()->fieldName === 'customRoles') {
                $affected[$owner->getId()] = $owner;
            }
        }

        /** @var array<int, User> $credentialChanged */
        $credentialChanged = [];
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof User || $entity->getId() === null || !array_key_exists('password', $uow->getEntityChangeSet($entity))) {
                continue;
            }
            // A login re-hash is the same password: it ends nothing. Every other new password (profile,
            // administrator, reset link, import) puts the account in $affected: every token of it ends.
            if (!$entity->consumePasswordHashUpgradeMark()) {
                $affected[$entity->getId()] = $entity;
            }
        }
        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityDeletions()] as $entity) {
            // an unconfirmed draft (the GET set-up page makes and discards them) is no factor yet
            $owner = $entity instanceof MfaToken && $entity->isActive() ? $entity->getUser() : null;
            if ($owner !== null && $owner->getId() !== null) {
                $credentialChanged[$owner->getId()] = $owner;
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            // counters, last-used stamps and backup-code use change on every login; the factor itself does not
            if (!$entity instanceof MfaToken || $entity->getUser()?->getId() === null) {
                continue;
            }
            $changed = array_keys($uow->getEntityChangeSet($entity));
            if (in_array('isActive', $changed, true) || ($entity->isActive() && array_intersect($changed, self::MFA_FACTOR_FIELDS) !== [])) {
                $credentialChanged[$entity->getUser()->getId()] = $entity->getUser();
            }
        }

        $tokenMeta = null;
        foreach ($credentialChanged as $id => $user) {
            foreach ($em->getRepository(ApiToken::class)->findBy(['user' => $user, 'revoked' => false]) as $token) {
                if ($token->getOauthClient() === null || isset($affected[$id])) {
                    continue;
                }
                $token->setRevoked(true);
                $tokenMeta ??= $em->getClassMetadata(ApiToken::class);
                $uow->recomputeSingleEntityChangeSet($tokenMeta, $token);
            }
        }
        foreach ($affected as $user) {
            $tokens = $em->getRepository(ApiToken::class)->findBy(['user' => $user, 'revoked' => false]);
            foreach ($tokens as $token) {
                $token->setRevoked(true);
                $tokenMeta ??= $em->getClassMetadata(ApiToken::class);
                $uow->recomputeSingleEntityChangeSet($tokenMeta, $token);
            }
        }
    }

    /**
     * @param array{0: mixed, 1: mixed}|null $change
     */
    private static function rolesChanged(?array $change): bool
    {
        if ($change === null) {
            return false;
        }
        $old = is_array($change[0]) ? $change[0] : [];
        $new = is_array($change[1]) ? $change[1] : [];
        sort($old);
        sort($new);

        return $old !== $new;
    }
}
