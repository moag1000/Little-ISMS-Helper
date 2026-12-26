<?php

declare(strict_types=1);

namespace App\Service\Workflow;

use App\Entity\Tenant;
use App\Entity\WorkflowInstance;
use App\Security\TenantOwnership;
use App\Service\TenantContext;
use App\Service\WorkflowService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping as ORM;

/**
 * S38: the one answer to "which record does an approval chain run on". Every
 * path that turns an (entity type, entity id) pair into a record for a
 * {@see WorkflowInstance} goes through here: starting a chain
 * ({@see WorkflowService::startWorkflow()}, `/workflow/start/{entityType}/{entityId}`),
 * the instance voter, the deadline source, the lifecycle bridge and the lookup
 * of a running chain.
 *
 * Fails closed, nothing unknown counts as fine:
 *  - the type must be the one spelling of a tenant-owned record class
 *    (`Risk`, `DPIA`, …), never a class name, an alias spelled out, or a
 *    class without an organisation;
 *  - a new chain needs a record that exists, has an organisation, and, when an
 *    organisation is acting (web request, job under `TenantContext::runAs()`),
 *    belongs to exactly that organisation (a holding never starts chains on a
 *    subsidiary's records);
 *  - the record of an existing chain counts only while it belongs to the
 *    chain's organisation, so a chain left over from before S38 never reaches
 *    another organisation's record or its responsible people.
 *
 * There is no fallback to the caller's organisation.
 */
final class WorkflowSubjectResolver
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ?TenantContext $tenantContext = null,
    ) {
    }

    /**
     * The canonical spelling of $type, or null when it names no tenant-owned record.
     *
     * @return class-string|null the record class behind the type
     */
    public static function recordClass(string $type): ?string
    {
        if ($type === '' || str_contains($type, '\\')) {
            return null;
        }
        $class = WorkflowService::subjectClass($type);
        if ($class === null || WorkflowService::subjectType($class) !== $type) {
            return null;
        }
        $reflection = new \ReflectionClass($class);
        // class_exists() ignores case: 'risk' must not pass for 'Risk'.
        if ($reflection->getName() !== $class || $reflection->isAbstract() || $reflection->getAttributes(ORM\Entity::class) === []
            || !$reflection->hasMethod('getTenant')) {
            return null;
        }
        $returns = $reflection->getMethod('getTenant')->getReturnType();
        if (!$returns instanceof \ReflectionNamedType || $returns->getName() !== Tenant::class) {
            return null;
        }

        return $class;
    }

    /**
     * The record a new approval chain may run on, or null (unknown type, no
     * such record, no organisation, or another organisation than the acting one).
     */
    public function forNewChain(string $type, int $id): ?object
    {
        $record = $this->record($type, $id);
        if ($record === null) {
            return null;
        }
        $owner = $this->ownerOf($record);
        if (!$owner instanceof Tenant) {
            return null;
        }
        $acting = $this->tenantContext?->getCurrentTenant();

        return $acting instanceof Tenant && !TenantOwnership::isSameTenant($acting, $owner) ? null : $record;
    }

    /**
     * The record an existing chain runs on, or null when it is gone or belongs
     * to another organisation than the chain.
     */
    public function ofInstance(WorkflowInstance $instance): ?object
    {
        $type = (string) $instance->getEntityType();
        $id = $instance->getEntityId();
        if ($id === null) {
            return null;
        }
        $record = $this->record($type, $id);
        if ($record === null) {
            return null;
        }

        return TenantOwnership::isSameTenant($this->ownerOf($record), $instance->getTenant()) ? $record : null;
    }

    /**
     * The record behind a canonical type and id as the current tenant filter shows it, without
     * the acting-organisation check of {@see forNewChain()}; null for an unknown type.
     */
    public function record(string $type, int $id): ?object
    {
        $class = self::recordClass($type);
        if ($class === null || $id <= 0) {
            return null;
        }

        return $this->entityManager->find($class, $id);
    }

    /** The organisation a record belongs to (its `tenant` association), null for none. */
    public function ownerOf(object $record): ?Tenant
    {
        // Walk up from a Doctrine proxy (or test double) to the mapped record class.
        for ($class = $record::class; $class !== false; $class = get_parent_class($class)) {
            if (self::recordClass(WorkflowService::subjectType($class)) === $class) {
                $tenant = method_exists($record, 'getTenant') ? $record->getTenant() : null;

                return $tenant instanceof Tenant ? $tenant : null;
            }
        }

        return null;
    }
}
