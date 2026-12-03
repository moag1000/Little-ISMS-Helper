<?php

declare(strict_types=1);

namespace App\Service\Restore;

use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Exception;
use Psr\Log\LoggerInterface;

/**
 * Handles clearing existing data before a restore operation and tenant-scope filtering.
 *
 * Responsibilities:
 *  - clearExistingData — DQL DELETE per entity + AUTO_INCREMENT reset
 *  - clearPivotTables  — ManyToMany pivot-table cleanup
 *  - resolveTenantScopeIds — build int[] of IDs from Tenant tree
 *  - filterEntitiesByScope — remove rows outside the restore scope
 *  - entityHasTenantAssociation — helper for scoped vs. global DELETE
 */
class RestoreDataPurger
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly ?RestoreEvidencePolicy $evidencePolicy = null,
    ) {
    }

    /**
     * Resolve the list of tenant IDs that belong to the given scope.
     * Returns an empty array when $tenantScope is null (= global restore).
     *
     * @return int[]
     */
    public function resolveTenantScopeIds(?Tenant $tenantScope): array
    {
        if ($tenantScope === null) {
            return [];
        }

        $ids = [$tenantScope->getId()];
        foreach ($tenantScope->getAllSubsidiaries() as $subsidiary) {
            $ids[] = $subsidiary->getId();
        }

        return array_values(array_filter($ids, fn($id): bool => $id !== null));
    }

    /**
     * The scope an organisation backup claims for itself (metadata.tenant_scope), checked
     * against this instance (S11). The metadata is plain JSON — anyone can write
     * [1, 2, 3, …] there, and "clear before restore" would then empty every listed
     * organisation. A real organisation backup lists one organisation and its
     * subsidiaries, root first, so only ids inside that root's current tree are kept;
     * ids that do not exist here (restore into a fresh instance) have nothing to clear.
     *
     * @param list<int> $recorded
     *
     * @return list<int>
     */
    public function verifiedRecordedScope(array $recorded): array
    {
        $recorded = array_values(array_unique(array_map('intval', $recorded)));
        if ($recorded === []) {
            return [];
        }
        $root = $this->entityManager->find(Tenant::class, $recorded[0]);
        if ($root instanceof Tenant) {
            return array_values(array_intersect($recorded, $this->resolveTenantScopeIds($root)));
        }

        // Root not here: keep only ids no organisation of this instance carries.
        return array_values(array_filter(
            $recorded,
            fn (int $id): bool => $this->entityManager->find(Tenant::class, $id) === null,
        ));
    }

    /**
     * Filter an array of serialized entity data to only include entries
     * whose tenant_id is present in $scopeIds.
     *
     * When $scopeIds is empty (global restore) the original array is returned unchanged.
     *
     * Organisation records (`Tenant`) carry no tenant_id; they are kept when their
     * own id is in scope, so an organisation restore never touches a foreign one.
     *
     * @param array       $entities   Array of serialized entity arrays from the backup
     * @param int[]       $scopeIds   Tenant IDs that are allowed; empty = all
     * @param string|null $entityName Short entity name (e.g. 'Tenant')
     * @return array Filtered entities
     */
    public function filterEntitiesByScope(array $entities, array $scopeIds, ?string $entityName = null): array
    {
        if ($scopeIds === []) {
            return $entities;
        }

        if ($entityName === 'Tenant') {
            return array_values(array_filter(
                $entities,
                static fn(array $data): bool => isset($data['id']) && in_array((int) $data['id'], $scopeIds, true),
            ));
        }

        // Instance data (roles, permissions, system settings, MFA tokens, sessions, …) has
        // no tenant association and is never part of an organisation restore — the file
        // is untrusted, so a row is not restored just because it lacks a tenant_id.
        $entityClass = $entityName !== null ? 'App\\Entity\\' . $entityName : null;
        if ($entityClass !== null && class_exists($entityClass)
            && !(new RestoreTenantGuard($this->entityManager))->isRestorableInScope($entityName, $entityClass)
        ) {
            return [];
        }

        return array_values(array_filter($entities, function (array $data) use ($scopeIds): bool {
            $tenantIdData = $data['tenant_id'] ?? null;

            if ($tenantIdData === null) {
                // A tenant row without its organisation is not restored into one.
                return false;
            }

            // tenant_id is stored as ['id' => X] (association format from serializeEntities)
            $tenantId = is_array($tenantIdData) ? ($tenantIdData['id'] ?? null) : (int) $tenantIdData;

            return $tenantId !== null && in_array($tenantId, $scopeIds, true);
        }));
    }

    /**
     * Clear all existing data for the given entities.
     *
     * When $tenantScopeIds is non-empty (tenant-scoped restore), only rows belonging
     * to those tenant IDs are deleted, leaving all other tenants' data untouched.
     * The AUTO_INCREMENT reset is then skipped.
     *
     * @param array    $entityNames     Entities to clear (should be in reverse dependency order)
     * @param array    $skipEntities    Entities to skip
     * @param int[]    $tenantScopeIds  When non-empty, only delete rows for these tenant IDs
     * @param array    $statistics      Reference to the facade's statistics array (mutated in-place)
     * @param array    $warnings        Reference to the facade's warnings array (mutated in-place)
     */
    public function clearExistingData(
        array $entityNames,
        array $skipEntities,
        array $tenantScopeIds,
        array &$statistics,
        array &$warnings,
    ): void {
        $this->logger->info('Clearing existing data before restore', [
            'scope_ids' => $tenantScopeIds,
        ]);

        $connection = $this->entityManager->getConnection();

        // Step 1: Collect and DELETE all ManyToMany pivot tables first.
        $this->clearPivotTables($entityNames, $skipEntities, $connection, $tenantScopeIds, $warnings);

        foreach ($entityNames as $entityName) {
            if (in_array($entityName, $skipEntities)) {
                continue;
            }

            $entityClass = 'App\\Entity\\' . $entityName;
            if (!class_exists($entityClass)) {
                continue;
            }

            try {
                $classMetadata = $this->entityManager->getClassMetadata($entityClass);
                $tableName = $classMetadata->getTableName();

                // Evidence records (audit trail, management decisions, …): an organisation
                // restore does not restore them, so it must not clear them either (S26).
                if ($tenantScopeIds !== [] && RestoreTenantGuard::isEvidence($entityName)) {
                    continue;
                }

                // Tenant-scoped clear: use WHERE tenant_id IN (:scope) when possible
                if ($tenantScopeIds !== [] && $this->entityHasTenantAssociation($entityClass)) {
                    $qb = $this->entityManager->createQueryBuilder()
                        ->delete($entityClass, 'e')
                        ->where('e.tenant IN (:scope)')
                        ->setParameter('scope', $tenantScopeIds);
                    // S26: a record carrying evidence or a lifecycle status beyond the initial
                    // place stays; the restore then updates it in place and keeps that evidence.
                    $keptWithEvidence = $this->restrictToRecordsWithoutEvidence($qb, $classMetadata);
                    $deleted = $qb->getQuery()->execute();
                    if ($keptWithEvidence) {
                        $kept = (int) $this->entityManager->createQueryBuilder()
                            ->select('COUNT(e)')
                            ->from($entityClass, 'e')
                            ->where('e.tenant IN (:scope)')
                            ->setParameter('scope', $tenantScopeIds)
                            ->getQuery()->getSingleScalarResult();
                        if ($kept > 0) {
                            $warnings[] = sprintf(
                                '%s: %d Datensätze mit Nachweisen oder Status nicht gelöscht — ein Organisations-Restore ersetzt keine Nachweise.',
                                $entityName,
                                $kept,
                            );
                        }
                    }

                    $this->logger->info('Cleared tenant-scoped entity data', [
                        'entity'    => $entityName,
                        'deleted'   => $deleted,
                        'scope_ids' => $tenantScopeIds,
                    ]);
                    $statistics[$entityName . '_cleared'] = $deleted;
                    // Do NOT reset AUTO_INCREMENT for scoped deletes (other tenants still have rows)
                    continue;
                }

                // Tenant-scoped clear never empties a whole table: entities without a
                // tenant association (the organisation records themselves, global
                // catalogues) are updated in place by the restore instead.
                if ($tenantScopeIds !== []) {
                    $this->logger->info('Tenant-scoped clear: keeping entity without tenant association', [
                        'entity' => $entityName,
                    ]);
                    continue;
                }

                // Use DQL DELETE for efficiency
                $query = $this->entityManager->createQuery(
                    sprintf('DELETE FROM %s e', $entityClass)
                );
                $deleted = $query->execute();

                // Reset AUTO_INCREMENT to 1 after clearing table
                try {
                    $platform = $connection->getDatabasePlatform()::class;
                    $isMysql = stripos($platform, 'MySQL') !== false || stripos($platform, 'MariaDB') !== false;
                    if ($isMysql) {
                        $connection->executeStatement(
                            sprintf('ALTER TABLE %s AUTO_INCREMENT = 1', $tableName)
                        );
                        $this->logger->debug('Reset AUTO_INCREMENT for table', [
                            'entity' => $entityName,
                            'table' => $tableName,
                        ]);
                    } else {
                        $this->logger->debug('AUTO_INCREMENT reset skipped (non-MySQL platform)', [
                            'platform' => $platform,
                            'table' => $tableName,
                        ]);
                    }
                } catch (Exception $autoIncrementException) {
                    $this->logger->warning('Failed to reset AUTO_INCREMENT', [
                        'entity' => $entityName,
                        'table' => $tableName,
                        'error' => $autoIncrementException->getMessage(),
                    ]);
                }

                $this->logger->info('Cleared entity data', [
                    'entity' => $entityName,
                    'deleted' => $deleted,
                ]);

                $statistics[$entityName . '_cleared'] = $deleted;
            } catch (Exception $e) {
                $warnings[] = sprintf(
                    'Failed to clear %s: %s',
                    $entityName,
                    $e->getMessage()
                );
                $this->logger->error('Failed to clear entity', [
                    'entity' => $entityName,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Pin the identity fields of organisation records that already exist to their
     * current database values: code, SSO binding (azureTenantId), active flag, status,
     * holding flag and parent. The backup's SHA256 seal can be recomputed, so a
     * crafted organisation backup must not rebind SSO or move the organisation into
     * another group. Values are overwritten, not removed — the writer would set a
     * missing field to its default.
     *
     * @param array<int, array<string, mixed>> $rows Serialized Tenant rows from the backup
     * @return array<int, array<string, mixed>>
     */
    public function pinOrganisationIdentity(array $rows): array
    {
        foreach ($rows as $index => $row) {
            if (!isset($row['id'])) {
                continue;
            }
            $current = $this->entityManager->getRepository(Tenant::class)->find((int) $row['id']);
            if (!$current instanceof Tenant) {
                continue;
            }

            $row['code'] = $current->getCode();
            $row['azureTenantId'] = $current->getAzureTenantId();
            $row['isActive'] = $current->isActive();
            $row['status'] = $current->getStatus();
            $row['isCorporateParent'] = $current->isCorporateParent();
            unset($row['parent_id']); // absent association key = existing parent stays
            if ($current->getParent() instanceof Tenant) {
                $row['parent_id'] = ['id' => $current->getParent()->getId()];
            }

            $rows[$index] = $row;
        }

        return $rows;
    }

    /**
     * Narrows a scoped DELETE to records whose protected fields still hold the value a new
     * record gets (no evidence, initial lifecycle place). Returns whether anything was added.
     *
     * @param ClassMetadata<object> $meta
     */
    private function restrictToRecordsWithoutEvidence(QueryBuilder $qb, ClassMetadata $meta): bool
    {
        $fields = ($this->evidencePolicy ?? new RestoreEvidencePolicy())->protectedFields($meta);
        $n = 0;
        foreach ($fields as $field => $spec) {
            $fresh = $spec['fresh'];
            if ($fresh === null) {
                $qb->andWhere(sprintf('e.%s IS NULL', $field));
            } elseif (is_scalar($fresh) || $fresh instanceof \BackedEnum) {
                $qb->andWhere(sprintf('e.%s = :evidence_fresh_%d', $field, $n))
                    ->setParameter('evidence_fresh_' . $n, $fresh);
                ++$n;
            } else {
                // Not comparable in DQL (arrays): keep every row rather than lose evidence.
                $qb->andWhere('1 = 0');
            }
        }

        return $fields !== [];
    }

    /**
     * Delete all ManyToMany pivot table rows for the entities that are about to be cleared.
     *
     * Called as first step of clearExistingData() so that the subsequent DQL DELETE FROM Entity
     * does not leave orphan FK entries in pivot tables.
     *
     * Only owning-side associations are processed.
     *
     * When $tenantScopeIds is non-empty (tenant-scoped clear), we skip full-table DELETEs for pivot
     * tables and instead let the per-entity scoped DQL DELETE cascade naturally via FK.
     *
     * @param array                         $entityNames    List of entity short names
     * @param array                         $skipEntities   Entity names to skip
     * @param \Doctrine\DBAL\Connection     $connection     DBAL connection (FK_CHECKS already disabled)
     * @param int[]                         $tenantScopeIds When non-empty, skip global pivot deletes
     * @param array                         $warnings       Reference to warnings array (mutated in-place)
     */
    private function clearPivotTables(
        array $entityNames,
        array $skipEntities,
        \Doctrine\DBAL\Connection $connection,
        array $tenantScopeIds,
        array &$warnings,
    ): void {
        if ($tenantScopeIds !== []) {
            $this->logger->info('Skipping global pivot-table clear for tenant-scoped restore');
            return;
        }

        $clearedPivots = [];

        foreach ($entityNames as $entityName) {
            if (in_array($entityName, $skipEntities)) {
                continue;
            }

            $entityClass = 'App\\Entity\\' . $entityName;
            if (!class_exists($entityClass)) {
                continue;
            }

            try {
                $classMetadata = $this->entityManager->getClassMetadata($entityClass);
            } catch (Exception) {
                continue;
            }

            foreach ($classMetadata->getAssociationMappings() as $mapping) {
                // Doctrine 3.x → 4.0: AssociationMapping ArrayAccess deprecated.
                $type        = is_array($mapping) ? ($mapping['type'] ?? null)        : ($mapping->type        ?? null);
                $isOwning    = is_array($mapping) ? ($mapping['isOwningSide'] ?? false) : ($mapping->isOwningSide ?? false);
                $joinTable   = is_array($mapping) ? ($mapping['joinTable'] ?? null)   : ($mapping->joinTable   ?? null);

                if ($type !== \Doctrine\ORM\Mapping\ClassMetadata::MANY_TO_MANY) {
                    continue;
                }
                if (!$isOwning) {
                    continue;
                }

                $pivotTable = is_array($joinTable) ? ($joinTable['name'] ?? null) : ($joinTable->name ?? null);
                if ($pivotTable === null || in_array($pivotTable, $clearedPivots)) {
                    continue;
                }

                try {
                    $connection->executeStatement(sprintf(
                        $connection->getDatabasePlatform() instanceof \Doctrine\DBAL\Platforms\AbstractMySQLPlatform ? 'DELETE FROM `%s`' : 'DELETE FROM "%s"',
                        $pivotTable,
                    ));
                    $clearedPivots[] = $pivotTable;
                    $this->logger->info('Cleared ManyToMany pivot table', ['pivot' => $pivotTable, 'owner' => $entityName]);
                } catch (Exception $e) {
                    $warnings[] = sprintf('Failed to clear pivot table %s: %s', $pivotTable, $e->getMessage());
                    $this->logger->warning('Failed to clear pivot table', [
                        'pivot' => $pivotTable,
                        'owner' => $entityName,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $this->logger->info('Pivot table cleanup completed', ['cleared_pivot_count' => count($clearedPivots)]);
    }

    /**
     * Check whether a Doctrine entity class has a single-valued `tenant` association.
     * Used by clearExistingData() to decide between scoped and global DELETE.
     */
    private function entityHasTenantAssociation(string $entityClass): bool
    {
        try {
            $metadata = $this->entityManager->getClassMetadata($entityClass);
            foreach ($metadata->getAssociationNames() as $name) {
                if ($name === 'tenant' && $metadata->isSingleValuedAssociation($name)) {
                    return true;
                }
            }
        } catch (Exception) {
            // Entity not registered with Doctrine — treat as no tenant field
        }

        return false;
    }
}
