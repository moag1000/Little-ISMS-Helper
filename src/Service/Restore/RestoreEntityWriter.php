<?php

declare(strict_types=1);

namespace App\Service\Restore;

use App\Doctrine\EntityManagerRecovery;
use App\Entity\Control;
use App\Entity\Risk;
use App\Service\Owner\LegacyOwnerColumns;
use App\Service\Owner\OwnerTextResolver;
use App\Service\Supplier\SubcontractorChainRows;
use App\Service\WriteRule\CorrectionReason;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Id\AssignedGenerator;
use Doctrine\ORM\Id\AbstractIdGenerator;
use ReflectionClass;
use DateTimeImmutable;
use DateTime;
use Psr\Log\LoggerInterface;
use Symfony\Component\PropertyAccess\PropertyAccess;
use Symfony\Component\PropertyAccess\PropertyAccessor;

/**
 * Handles writing entity rows back during a restore operation.
 *
 * Responsibilities:
 *  - restoreEntity        — per-entity-type loop with create/update/skip/best-effort
 *  - restoreManyToManyAssociations — second-pass pivot-table inserts
 *  - getUniqueConstraintFields     — entity-specific unique-field map
 *  - orderEntitiesByDependency     — FK-order sort
 */
class RestoreEntityWriter
{
    /**
     * Fields added after older backups were taken: a row without the key gets
     * the value the upgrade migration gave existing rows (not the property
     * default meant for newly created records).
     */
    private const array LEGACY_FIELD_DEFAULTS = [
        // Version20261021143100_sso_allow_email_linking: existing providers keep linking.
        'IdentityProvider' => ['allowEmailLinking' => true],
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        private readonly ?OwnerTextResolver $ownerTexts = null,
        private readonly ?RestoreEvidencePolicy $evidencePolicy = null,
        // S28: a restore puts back stored values; for #[CreateOnly] fields (incident/breach detectedAt)
        // the backup is the reason the WriteRuleGuard asks a manager for — it lands in the audit log.
        private readonly ?CorrectionReason $correctionReason = null,
    ) {
    }

    private ?RestoreTenantGuard $tenantGuard = null;

    private ?RestoreEvidencePolicy $fallbackEvidencePolicy = null;

    private function evidencePolicy(): RestoreEvidencePolicy
    {
        return $this->evidencePolicy ?? ($this->fallbackEvidencePolicy ??= new RestoreEvidencePolicy());
    }

    private function tenantGuard(): RestoreTenantGuard
    {
        return $this->tenantGuard ??= new RestoreTenantGuard($this->entityManager);
    }

    /**
     * Get unique constraint fields for an entity.
     */
    public function getUniqueConstraintFields(string $entityName): array
    {
        $uniqueFieldsMap = [
            'Role' => ['name'],
            'User' => ['email'],
            'Tenant' => ['code'],
            'Permission' => ['name'],
            'ComplianceFramework' => ['code'],
            'Control' => ['controlId'],
            'ComplianceRequirement' => ['requirementId'],
        ];

        return $uniqueFieldsMap[$entityName] ?? [];
    }

    /**
     * Order entities by dependency (FK order — lower priority number restored first).
     */
    public function orderEntitiesByDependency(array $entityNames): array
    {
        $priorityOrder = [
            'Tenant' => 1,
            'Role' => 2,
            'Permission' => 3,
            'User' => 4,
            'Person' => 5,
            'Location' => 6,
            'Supplier' => 7,
            'SystemSettings' => 8,
            'RiskApprovalConfig' => 9,
            'IncidentSlaConfig' => 9,
            'SupplierCriticalityLevel' => 9,
            'KpiThresholdConfig' => 9,
            'Tag' => 9,
            'EntityTag' => 9,
            'ComplianceFramework' => 10,
            'Control' => 11,
            'Asset' => 15,
            'InterestedParty' => 16,
            'ComplianceRequirement' => 20,
            'ComplianceRequirementFulfillment' => 21,
            'Risk' => 25,
            'RiskAppetite' => 26,
            'RiskTreatmentPlan' => 27,
            'Incident' => 28,
            'Vulnerability' => 29,
            'Patch' => 30,
            'ThreatIntelligence' => 31,
            'RiskIncidentLink' => 30,
            'BusinessProcess' => 35,
            'BusinessContinuityPlan' => 36,
            'BCExercise' => 37,
            'CrisisTeam' => 38,
            'Bsi2004ExerciseLog' => 38,
            'ProcessingActivity' => 40,
            'DataProtectionImpactAssessment' => 41,
            'DataBreach' => 42,
            'Consent' => 43,
            'DataSubjectRequest' => 44,
            'PrototypeProtectionAssessment' => 40,
            'Document' => 45,
            'Training' => 46,
            'DocumentVersion' => 46,
            'DocumentSection' => 46,
            'DocumentControlLink' => 46,
            'PolicyAcknowledgement' => 46,
            'TrainingParticipation' => 47,
            'InternalAudit' => 50,
            'AuditChecklist' => 51,
            'AuditFinding' => 52,
            'CorrectiveAction' => 53,
            'AuditFreeze' => 54,
            'ManagementReview' => 55,
            'ManagementDecision' => 57,
            'ThreatLedPenetrationTest' => 56,
            'ISMSContext' => 58,
            'ISMSObjective' => 59,
            'CorporateGovernance' => 60,
            'IsmsRegisterEntry' => 61,
            'IsmsRegisterLink' => 61,
            'ChangeRequest' => 62,
            'CryptographicOperation' => 63,
            'PhysicalAccessLog' => 64,
            'FourEyesApprovalRequest' => 65,
            'EvidenceReverificationTask' => 65,
            'ComplianceMapping' => 67,
            'MappingGapItem' => 68,
            'FulfillmentInheritanceLog' => 69,
            'Workflow' => 70,
            'WorkflowStep' => 71,
            'WorkflowInstance' => 72,
            'ScheduledReport' => 75,
            'CustomReport' => 76,
            'AppliedBaseline' => 77,
            'KpiSnapshot' => 78,
            'SoaSnapshot' => 79,
            'DashboardLayout' => 80,
            'MfaToken' => 81,
            'ScheduledTask' => 82,
            'PushSubscription' => 82,
            // Tenant overrides (after Tenant + User)
            'TenantBranding' => 8,
            'TenantPolicySetting' => 8,
            'TenantPolicySettingChangeAttempt' => 8,
            'LifecycleConfig' => 8,
            // SSO
            'IdentityProvider' => 9,
            'IdentityProviderRoleMapping' => 10,
            'IdentityProviderUserMapping' => 10,
            'SsoUserApproval' => 10,
            // Policies
            'PolicyTemplate' => 9,
            'AuthorityTemplate' => 9,
            // Late / cross-cutting
            'Comment' => 85,
            // S29: items point at their campaign (RESTRICT): restored after it, cleared before it.
            'AccessReviewCampaign' => 86,
            'AccessReviewItem' => 87,
            'WizardRun' => 85,
            'WizardSession' => 85,
            'BulkImportBatch' => 85,
            'BulkImportRow' => 86,
            'ImportSession' => 85,
            'ImportRowEvent' => 86,
            'SampleDataImport' => 85,
            'AlvaHintDismissal' => 85,
            'AlvaHintRenderCount' => 85,
            'GuidedTourStepOverride' => 85,
            'AuditLog' => 90,
            'UserSession' => 91,
        ];

        usort($entityNames, static function ($a, $b) use ($priorityOrder): int {
            return ($priorityOrder[$a] ?? 50) <=> ($priorityOrder[$b] ?? 50);
        });

        return $entityNames;
    }

    /**
     * Restore a single entity type.
     *
     * When $options['best_effort'] is true, per-row failures are caught, recorded
     * in $failures, and the loop continues with the next row.
     * Batch savepoints (per 100 rows) protect already-flushed rows from being
     * rolled back by a single bad row.
     *
     * @param array                       $failures        Reference to the facade's failures array (mutated)
     * @param array                       $statistics      Reference to the facade's statistics array (mutated)
     * @param array                       $warnings        Reference to the facade's warnings array (mutated)
     * @param EntityManagerRecovery|null $entityManagerRecovery Optional recovery for a closed EntityManager
     * @param RestoreSecretsHandler|null  $secretsHandler  When set, handles admin_password for User rows
     */
    public function restoreEntity(
        string $entityClass,
        string $entityName,
        array $entities,
        array $options,
        array &$failures,
        array &$statistics,
        array &$warnings,
        ?EntityManagerRecovery $entityManagerRecovery = null,
        ?RestoreSecretsHandler $secretsHandler = null,
    ): void {
        $this->logger->info('Restoring entity', [
            'entity' => $entityName,
            'count' => count($entities),
        ]);

        if ($this->correctionReason !== null && $this->correctionReason->current() === null) {
            $this->correctionReason->provide('Restore from backup');
        }
        $bestEffort  = (bool) ($options['best_effort'] ?? false);
        $connection  = $this->entityManager->getConnection();

        $classMetadata    = $this->entityManager->getClassMetadata($entityClass);
        $entityRepository = $this->entityManager->getRepository(\App\Util\Param::classString($entityClass));
        $propertyAccessor = PropertyAccess::createPropertyAccessor();

        // Swap ID generator to ASSIGNED so backup IDs are preserved on full-clear restores
        [$originalIdGenerator, $originalGeneratorType] = $this->applyIdGeneratorSwap($classMetadata, $options, $entityName);

        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];

        $uniqueFields = $this->getUniqueConstraintFields($entityName);
        $scopeIds     = RestoreTenantGuard::scopeFromOptions($options);

        // S26: an organisation restore keeps evidence fields and the lifecycle status at
        // their live value; a record it creates starts without evidence in the initial place.
        $keepsEvidence     = $scopeIds !== [] && $this->evidencePolicy()->protectedFields($classMetadata) !== [];
        $discardedEvidence = [];

        $batchSize    = 100;
        $batchSpName  = null;
        $batchStart   = 0;
        $batchErrored = false;

        foreach ($entities as $index => $data) {
            if ($entityName === 'User') {
                $data = $this->tenantGuard()->sanitizeUserRow($data, $scopeIds);
            }
            if (is_array($data)) {
                $rejectedPaths = $this->tenantGuard()->rejectedPathFields($entityClass, $data, $scopeIds);
                if ($rejectedPaths !== []) {
                    $data[RestoreTenantGuard::REJECTED_PATHS_KEY] = $rejectedPaths;
                    $warnings[] = sprintf(
                        '%s #%s: Dateipfad (%s) nicht übernommen — unzulässiger Pfad oder Datei einer anderen Organisation.',
                        $entityName,
                        (string) ($data['id'] ?? '?'),
                        implode(', ', $rejectedPaths),
                    );
                }
            }

            // Decrypt SystemSettings value on the fly when best_effort deferred decryption
            if ($bestEffort && $entityName === 'SystemSettings' && isset($data['__needs_decrypt__'])) {
                if ($secretsHandler !== null) {
                    try {
                        $data = $secretsHandler->decryptSystemSettingRow($data);
                    } catch (\Throwable $decryptError) {
                        $this->logger->warning('Best-effort: decryption failed for SystemSetting row', [
                            'row_id' => $data['id'] ?? null,
                            'error'  => $decryptError->getMessage(),
                        ]);
                        $failures[] = [
                            'entity'        => $entityName,
                            'row_index'     => $index,
                            'row_id'        => $data['id'] ?? null,
                            'error_class'   => $decryptError::class,
                            'error_message' => $decryptError->getMessage(),
                            'original_data' => $data,
                        ];
                        $stats['errors']++;
                        continue;
                    }
                }
            }

            // --- Batch savepoint management (best_effort only) ---
            if ($bestEffort && !$batchErrored) {
                $posInBatch = $index - $batchStart;
                if ($posInBatch === 0) {
                    $batchSpName = 'sp_batch_' . preg_replace('/[^a-zA-Z0-9]/', '_', $entityName) . '_' . $index;
                    try {
                        $this->entityManager->flush();
                        $connection->createSavepoint($batchSpName);
                    } catch (\Throwable) {
                        $batchSpName = null;
                    }
                }
            }

            try {
                if (!$this->entityManager->isOpen()) {
                    $warnings[] = sprintf(
                        'EntityManager closed, skipping remaining %s entities from index %d',
                        $entityName,
                        $index
                    );
                    break;
                }

                // Resolve existing entity + conflict check
                [$existingEntity, $foundById, $conflictingEntity] = $this->resolveExistingEntity(
                    $entityRepository,
                    $entityName,
                    $uniqueFields,
                    $data
                );

                $this->logger->debug('Processing entity', [
                    'entity' => $entityName,
                    'index' => $index,
                    'has_id' => isset($data['id']),
                    'id' => $data['id'] ?? null,
                    'existing_found' => $existingEntity !== null,
                    'found_by_id' => $foundById,
                    'has_conflict' => $conflictingEntity !== null,
                    'strategy' => $options['existing_data_strategy'],
                ]);

                if ($conflictingEntity !== null) {
                    $warnings[] = sprintf(
                        'Skipping %s at index %d: unique field conflict (backup ID %s wants value that belongs to existing ID %s)',
                        $entityName,
                        $index,
                        $data['id'] ?? 'none',
                        \App\Util\EntityId::of($conflictingEntity)
                    );
                    $stats['skipped']++;
                    continue;
                }

                // An organisation restore never writes a record of another organisation,
                // an existing audit-log row or a super admin (ids in an upload are untrusted).
                if ($existingEntity !== null
                    && !$this->tenantGuard()->mayOverwrite($entityName, $existingEntity, $scopeIds)
                ) {
                    $warnings[] = sprintf(
                        'Skipping %s at index %d: the existing record (ID %s) lies outside the organisations of this restore',
                        $entityName,
                        $index,
                        (string) \App\Util\EntityId::of($existingEntity),
                    );
                    $stats['skipped']++;
                    continue;
                }

                // Handle existing data
                if ($existingEntity !== null) {
                    if ($options['existing_data_strategy'] === RestoreOptions::EXISTING_SKIP) {
                        $stats['skipped']++;
                        continue;
                    }
                    // The organisation record is always updated in place: replacing it
                    // would give it a new id and orphan every row that references it.
                    // Evidence is kept on the live record, so it is updated in place as well.
                    if ($options['existing_data_strategy'] === RestoreOptions::EXISTING_UPDATE
                        || $entityName === 'Tenant'
                        || $keepsEvidence
                    ) {
                        $entity = $existingEntity;
                    } else {
                        $this->entityManager->remove($existingEntity);
                        $entity = new $entityClass();
                    }
                } else {
                    $entity = new $entityClass();
                }

                $liveEvidence = $keepsEvidence && $existingEntity !== null
                    ? $this->evidencePolicy()->capture($existingEntity, $classMetadata)
                    : null;

                // Hydrate scalar fields
                $this->hydrateScalarFields(
                    $entity,
                    $data,
                    $classMetadata,
                    $propertyAccessor,
                    $entityName,
                    $existingEntity,
                    $options,
                    $warnings
                );

                // Special handling for User entities: newly created users (backups carry no
                // password hashes) get the setup password; existing users keep their own.
                $isNewUser = $entityName === 'User' && $existingEntity === null;
                if ($isNewUser && !empty($options['admin_password']) && $secretsHandler !== null) {
                    $secretsHandler->applyAdminPasswordToUser($entity, $data, $options['admin_password'], $warnings);
                } elseif ($isNewUser && !empty($options['admin_password']) && $secretsHandler === null) {
                    $this->logger->warning('admin_password provided but no RestoreSecretsHandler injected — password not set', [
                        'user_email' => $data['email'] ?? 'unknown',
                    ]);
                }

                // Restore ManyToOne / OneToOne associations
                $this->resolveAssociations(
                    $entity,
                    $data,
                    $classMetadata,
                    $propertyAccessor,
                    $entityName,
                    $scopeIds,
                    $warnings
                );

                $this->restoreLegacyOwnerText($entity, $entityName, $data);

                if ($keepsEvidence) {
                    $discarded = $this->evidencePolicy()->keep($entity, $classMetadata, $liveEvidence);
                    if ($discarded !== []) {
                        $discardedEvidence[] = sprintf('#%s (%s)', (string) ($data['id'] ?? '?'), implode(', ', $discarded));
                    }
                }

                $this->entityManager->persist($entity);

                if ($existingEntity !== null) {
                    $stats['updated']++;
                } else {
                    $stats['created']++;
                }
            } catch (\Throwable $e) {
                $stats['errors']++;

                if ($bestEffort) {
                    $failures[] = [
                        'entity'        => $entityName,
                        'row_index'     => $index,
                        'row_id'        => $data['id'] ?? null,
                        'error_class'   => $e::class,
                        'error_message' => $e->getMessage(),
                        'original_data' => $data,
                    ];
                    $this->logger->warning('Best-effort: row restore failed, skipping', [
                        'entity' => $entityName, 'index' => $index,
                        'row_id' => $data['id'] ?? null, 'error' => $e->getMessage(),
                    ]);

                    if ($batchSpName !== null) {
                        $this->restoreSavepoint($batchSpName, $connection, $entityName);
                        $batchSpName  = null;
                        $batchErrored = true;
                    }

                    if (!$this->entityManager->isOpen()) {
                        $shouldBreak = $this->safeResetManager($entityManagerRecovery, $entityName, $index, $warnings);
                        if ($shouldBreak) {
                            break;
                        }
                    }

                    continue;
                }

                $warnings[] = sprintf(
                    'Error restoring %s entity at index %d: %s',
                    $entityName,
                    $index,
                    $e->getMessage()
                );
                $this->logger->error('Error restoring entity', [
                    'entity' => $entityName, 'index' => $index, 'error' => $e->getMessage(),
                ]);

                if (!$this->entityManager->isOpen()) {
                    $warnings[] = 'EntityManager closed due to database error. Restore aborted.';
                    break;
                }
            }

            // Release batch savepoint every $batchSize rows (best_effort)
            if ($bestEffort && !$batchErrored && $batchSpName !== null) {
                $posInBatch = ($index - $batchStart) + 1;
                if ($posInBatch >= $batchSize) {
                    try {
                        $this->entityManager->flush();
                        $connection->releaseSavepoint($batchSpName);
                    } catch (\Throwable $cleanupError) {
                        $this->logger->warning('Best-effort: batch savepoint release failed', [
                            'entity' => $entityName,
                            'error' => $cleanupError->getMessage(),
                        ]);
                    }
                    $batchSpName  = null;
                    $batchStart   = $index + 1;
                    $batchErrored = false;
                }
            }
        }

        if ($discardedEvidence !== []) {
            $warnings[] = sprintf(
                '%s: Nachweise und Status von %d Datensätzen nicht aus der Datei übernommen — bestehende behalten ihren Wert, '
                . 'neue beginnen ohne Nachweis im Anfangsstatus (nur ein Instanz-Restore stellt sie wieder her): %s',
                $entityName,
                count($discardedEvidence),
                implode('; ', array_slice($discardedEvidence, 0, 10)) . (count($discardedEvidence) > 10 ? ' …' : ''),
            );
        }

        // Final flush for this entity type
        if ($this->entityManager->isOpen()) {
            try {
                $this->logger->debug('Flushing entities to database', [
                    'entity' => $entityName, 'count' => $stats['created'] + $stats['updated'],
                ]);
                $this->entityManager->flush();

                if ($bestEffort && $batchSpName !== null) {
                    try {
                        $connection->releaseSavepoint($batchSpName);
                    } catch (\Throwable $cleanupError) {
                        $this->logger->warning('Best-effort: final savepoint release failed', [
                            'entity' => $entityName,
                            'error' => $cleanupError->getMessage(),
                        ]);
                    }
                }

                $this->logger->info('Successfully flushed entities', [
                    'entity' => $entityName, 'created' => $stats['created'], 'updated' => $stats['updated'],
                ]);
            } catch (\Throwable $e) {
                $stats['errors']++;

                if ($bestEffort) {
                    $failures[] = [
                        'entity'        => $entityName,
                        'row_index'     => null,
                        'row_id'        => null,
                        'error_class'   => $e::class,
                        'error_message' => 'Flush error: ' . $e->getMessage(),
                        'original_data' => [],
                    ];
                    $this->logger->warning('Best-effort: flush error for entity-type', [
                        'entity' => $entityName, 'error' => $e->getMessage(),
                    ]);

                    if ($batchSpName !== null) {
                        try {
                            $connection->rollbackSavepoint($batchSpName);
                        } catch (\Throwable $cleanupError) {
                            $this->logger->warning('Best-effort: savepoint rollback after flush error failed', [
                                'entity' => $entityName,
                                'error' => $cleanupError->getMessage(),
                            ]);
                        }
                    }

                    if (!$this->entityManager->isOpen() && $entityManagerRecovery !== null) {
                        try {
                            // Restores the tenant-filter state that existed
                            // before verbatim (a tenant ADMIN's restore stays
                            // scoped, a SUPER_ADMIN's stays unscoped).
                            $entityManagerRecovery->recover();
                        } catch (\Throwable $cleanupError) {
                            $this->logger->warning('Best-effort: entity manager recovery after flush error failed', [
                                'entity' => $entityName,
                                'error' => $cleanupError->getMessage(),
                            ]);
                        }
                    }
                } else {
                    $warnings[] = sprintf(
                        'Error flushing %s entities (database constraint error): %s',
                        $entityName,
                        $e->getMessage()
                    );
                    $this->logger->error('Error flushing entities', [
                        'entity' => $entityName, 'error' => $e->getMessage(),
                        'error_class' => $e::class, 'trace' => $e->getTraceAsString(),
                        'created_count' => $stats['created'], 'updated_count' => $stats['updated'],
                    ]);

                    if (!$this->entityManager->isOpen()) {
                        $warnings[] = sprintf(
                            'EntityManager closed after %s flush error. Remaining entities will be skipped.',
                            $entityName
                        );
                        $this->logger->critical('EntityManager closed after flush error', [
                            'entity' => $entityName, 'error' => $e->getMessage(),
                        ]);
                    }
                }
            }
        } else {
            $this->logger->warning('EntityManager already closed, cannot flush', ['entity' => $entityName]);
        }

        // Restore original ID generator if changed
        if ($originalIdGenerator instanceof AbstractIdGenerator && $originalGeneratorType !== null) {
            $classMetadata->setIdGeneratorType($originalGeneratorType);
            $classMetadata->setIdGenerator($originalIdGenerator);
            $this->logger->debug('Restored original ID generator for entity', ['entity' => $entityName]);
        }

        $statistics[$entityName] = $stats;

        $this->logger->info('Entity restore completed', [
            'entity' => $entityName, 'statistics' => $stats,
        ]);
    }

    /**
     * Backups made before P5 carry two lists that are now one (see
     * Version20261107230000): Incident.realizedRisks → risk-incident links
     * (materialized), RiskTreatmentPlan.controls → the risk's control list.
     *
     * Written by plain SQL like the pivot rows, so both ends must lie in the restore scope.
     *
     * @param array<int, array<string, mixed>> $entities
     * @param array<string, mixed>             $m2mStats
     * @param string[]                         $warnings
     * @param int[]                            $scopeIds
     */
    private function restoreMergedLists(
        string $entityName,
        string $entityClass,
        array $entities,
        array &$m2mStats,
        array &$warnings,
        array $scopeIds,
    ): void {
        $guard = $this->tenantGuard();
        $entities = array_values(array_filter(
            $entities,
            static fn (array $data): bool => isset($data['id'])
                && (is_int($data['id']) || is_string($data['id']))
                && $guard->mayReference($entityClass, $data['id'], $scopeIds),
        ));
        if ($entityName === 'Supplier') {
            $this->restoreSubcontractorChains($entities, $m2mStats);
            return;
        }
        $sql = match ($entityName) {
            'Incident' => ['realizedRisks_ids', "INSERT IGNORE INTO risk_incident_link (tenant_id, risk_id, incident_id, link_type, linked_at)
                SELECT COALESCE(i.tenant_id, r.tenant_id), r.id, i.id, 'materialized', :linkedAt
                FROM incident i JOIN risk r ON r.id = :target WHERE i.id = :owner AND COALESCE(i.tenant_id, r.tenant_id) IS NOT NULL"],
            'RiskTreatmentPlan' => ['controls_ids', 'INSERT IGNORE INTO control_risk (control_id, risk_id)
                SELECT c.id, p.risk_id FROM risk_treatment_plan p JOIN control c ON c.id = :target WHERE p.id = :owner AND p.risk_id IS NOT NULL'],
            default => null,
        };
        if ($sql === null) {
            return;
        }
        $targetClass = $entityName === 'Incident' ? Risk::class : Control::class;
        $dropped = 0;
        [$idsKey, $statement] = $sql;
        $connection = $this->entityManager->getConnection();
        $statement = $this->ignoringDuplicates($connection, $statement);
        $params = $entityName === 'Incident' ? ['linkedAt' => (new \DateTimeImmutable())->format('Y-m-d H:i:s')] : [];
        $count = 0;
        $tuples = 0;
        foreach ($entities as $data) {
            $ownerId = $data['id'];
            if (!is_array($data[$idsKey] ?? null)) {
                continue;
            }
            foreach ($data[$idsKey] as $target) {
                $targetId = is_array($target) ? ($target['id'] ?? null) : $target;
                if ($targetId !== null && (is_int($targetId) || is_string($targetId))
                    && !$guard->mayReference($targetClass, $targetId, $scopeIds)) {
                    ++$dropped;
                    continue;
                }
                if ($targetId !== null) {
                    ++$tuples;
                    $count += (int) $connection->executeStatement($statement, [...$params, 'owner' => $ownerId, 'target' => $targetId]);
                }
            }
        }
        if ($dropped > 0) {
            $warnings[] = sprintf('%d %s.%s link(s) dropped: they point to records of another organisation', $dropped, $entityName, $idsKey);
        }
        if ($tuples > 0) {
            $m2mStats[$idsKey] = ['pivot' => 'merged (P5)', 'tuples' => $tuples, 'inserted' => $count];
        }
    }

    /** Identifier quoting by platform: backticks on MySQL/MariaDB, double quotes elsewhere (names come from mapping metadata). */
    private function quoted(Connection $connection, string $identifier): string
    {
        return $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform
            ? '`' . $identifier . '`'
            : '"' . $identifier . '"';
    }

    /**
     * `INSERT IGNORE INTO …` is MySQL/MariaDB only; PostgreSQL and SQLite take `INSERT INTO … ON CONFLICT DO NOTHING`
     * (same effect: an existing link row stays, nothing else is swallowed).
     */
    private function ignoringDuplicates(Connection $connection, string $insertIgnoreSql): string
    {
        if ($connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return $insertIgnoreSql;
        }

        return preg_replace('/^INSERT IGNORE INTO/', 'INSERT INTO', $insertIgnoreSql) . ' ON CONFLICT DO NOTHING';
    }

    /**
     * Pre-P5 backups carry Supplier.subcontractorChain (JSON), which becomes dora_subcontractor rows,
     * and a second AVV flag (gdprAvContract*), which folds into has_dpa / dpa_signed_date.
     *
     * @param array<int, array<string, mixed>> $entities
     * @param array<string, mixed>             $m2mStats
     */
    private function restoreSubcontractorChains(array $entities, array &$m2mStats): void
    {
        $connection = $this->entityManager->getConnection();
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $inserted = 0;
        foreach ($entities as $data) {
            if (isset($data['id']) && !empty($data['gdprAvContractSigned'])) {
                // The second AVV flag of old backups folds into has_dpa (one flag).
                $date = is_string($data['gdprAvContractDate'] ?? null) ? substr($data['gdprAvContractDate'], 0, 10) : null;
                $connection->executeStatement(
                    'UPDATE supplier SET has_dpa = ?, dpa_signed_date = COALESCE(dpa_signed_date, ?) WHERE id = ?',
                    [true, $date, (int) $data['id']],
                    [\Doctrine\DBAL\ParameterType::BOOLEAN, \Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ParameterType::INTEGER],
                );
            }
            $chain = $data['subcontractorChain'] ?? null;
            if (!isset($data['id']) || !is_array($chain) || $chain === []) {
                continue;
            }
            $tenantId = $connection->fetchOne('SELECT tenant_id FROM supplier WHERE id = ?', [(int) $data['id']]);
            $inserted += SubcontractorChainRows::insert(
                $connection,
                (int) $data['id'],
                $tenantId !== false && $tenantId !== null ? (int) $tenantId : null,
                $chain,
                $now,
            );
        }
        if ($inserted > 0) {
            $m2mStats['subcontractorChain'] = ['pivot' => 'dora_subcontractor (P5)', 'tuples' => $inserted, 'inserted' => $inserted];
        }
    }

    /**
     * A backup written before the free-text owner columns were dropped still
     * carries the owner as text ("owner": "Max Muster"). It becomes the User or
     * Person it names in the record's organisation, else a new Person — the same
     * rule the column-drop migration applied. A record whose User or Person slot
     * is already set keeps it.
     *
     * @param array<string, mixed> $data
     */
    private function restoreLegacyOwnerText(object $entity, string $entityName, array $data): void
    {
        $slot = LegacyOwnerColumns::FIELDS[$entityName] ?? null;
        if ($slot === null || $this->ownerTexts === null || !method_exists($entity, 'getTenant')) {
            return;
        }
        [$key, $userProperty, $personProperty] = $slot;
        $text = $data[$key] ?? null;
        if (!is_string($text) || trim($text) === '') {
            return;
        }
        $this->ownerTexts->assign($entity, $userProperty, $personProperty, $entity->getTenant(), $text);
    }

    /**
     * Restore ManyToMany associations via direct DBAL pivot-table inserts.
     * Called in second pass after all entity rows have been flushed.
     *
     * @param array $statistics Reference to the facade's statistics array (mutated in-place)
     * @param array $warnings   Reference to the facade's warnings array (mutated in-place)
     */
    public function restoreManyToManyAssociations(
        string $entityClass,
        string $entityName,
        array $entities,
        array &$statistics,
        array &$warnings,
        array $scopeIds = [],
    ): void {
        try {
            $classMetadata = $this->entityManager->getClassMetadata($entityClass);
        } catch (\Throwable $e) {
            $this->logger->warning('Could not load metadata for ManyToMany restore', [
                'entity' => $entityName, 'error' => $e->getMessage(),
            ]);
            return;
        }

        $connection = $this->entityManager->getConnection();
        $m2mStats = [];
        $this->restoreMergedLists($entityName, $entityClass, $entities, $m2mStats, $warnings, $scopeIds);

        foreach ($classMetadata->getAssociationMappings() as $field => $mapping) {
            $type      = is_array($mapping) ? ($mapping['type'] ?? null) : ($mapping->type          ?? null);
            $isOwning  = is_array($mapping) ? ($mapping['isOwningSide'] ?? false) : ($mapping->isOwningSide  ?? false);
            $joinTable = is_array($mapping) ? ($mapping['joinTable'] ?? null) : ($mapping->joinTable     ?? null);

            if ($type !== ClassMetadata::MANY_TO_MANY || !$isOwning) {
                continue;
            }

            $pivotTable  = is_array($joinTable) ? ($joinTable['name'] ?? null) : ($joinTable->name          ?? null);
            $joinCols    = is_array($joinTable) ? ($joinTable['joinColumns'] ?? []) : ($joinTable->joinColumns    ?? []);
            $invJoinCols = is_array($joinTable) ? ($joinTable['inverseJoinColumns'] ?? []) : ($joinTable->inverseJoinColumns ?? []);

            if ($pivotTable === null || $joinCols === [] || $invJoinCols === []) {
                continue;
            }

            $ownerCol  = $joinCols[0]['name'];
            $targetCol = $invJoinCols[0]['name'];
            $idsKey    = $field . '_ids';

            $targetClass = $classMetadata->getAssociationTargetClass($field);
            $guard       = $this->tenantGuard();
            $tuples      = [];
            $dropped     = 0;
            foreach ($entities as $data) {
                $ownerId = $data['id'] ?? null;
                if ($ownerId === null || !isset($data[$idsKey]) || !is_array($data[$idsKey])) {
                    continue;
                }
                // Pivot rows are written by plain SQL: both ends must lie in the scope.
                if (!$guard->mayReference($entityClass, $ownerId, $scopeIds)) {
                    $dropped += count($data[$idsKey]);
                    continue;
                }
                foreach ($data[$idsKey] as $targetIdData) {
                    $targetId = is_array($targetIdData) ? ($targetIdData['id'] ?? null) : $targetIdData;
                    if ($targetId === null) {
                        continue;
                    }
                    if (!(is_int($targetId) || is_string($targetId))
                        || !$guard->mayLink($entityName, $field, $targetClass, $targetId, $scopeIds)
                    ) {
                        $dropped++;
                        continue;
                    }
                    $tuples[] = [$ownerId, $targetId];
                }
            }
            if ($dropped > 0) {
                $warnings[] = sprintf(
                    '%d %s.%s link(s) dropped: they point to records of another organisation or grant a privileged role',
                    $dropped,
                    $entityName,
                    $field,
                );
            }

            if ($tuples === []) {
                continue;
            }

            $batchSize   = 500;
            $inserted    = 0;
            $totalTuples = count($tuples);

            for ($offset = 0; $offset < $totalTuples; $offset += $batchSize) {
                $batch      = array_slice($tuples, $offset, $batchSize);
                $valueParts = [];
                $params     = [];

                foreach ($batch as [$ownerId, $targetId]) {
                    $valueParts[] = '(?, ?)';
                    $params[]     = $ownerId;
                    $params[]     = $targetId;
                }

                $sql = $this->ignoringDuplicates($connection, sprintf(
                    'INSERT IGNORE INTO %s (%s, %s) VALUES %s',
                    $this->quoted($connection, $pivotTable),
                    $this->quoted($connection, $ownerCol),
                    $this->quoted($connection, $targetCol),
                    implode(', ', $valueParts)
                ));

                try {
                    $inserted += $connection->executeStatement($sql, $params);
                } catch (\Throwable $e) {
                    $warnings[] = sprintf(
                        'ManyToMany restore failed for %s.%s (pivot=%s): %s',
                        $entityName,
                        $field,
                        $pivotTable,
                        $e->getMessage()
                    );
                    $this->logger->warning('ManyToMany pivot insert failed', [
                        'entity' => $entityName, 'field' => $field,
                        'pivot' => $pivotTable, 'error' => $e->getMessage(),
                    ]);
                }
            }

            $m2mStats[$field] = ['pivot' => $pivotTable, 'tuples' => $totalTuples, 'inserted' => $inserted];

            $this->logger->info('Restored ManyToMany association', [
                'entity' => $entityName, 'field' => $field, 'pivot' => $pivotTable,
                'tuples' => $totalTuples, 'inserted' => $inserted,
            ]);
        }

        if ($m2mStats !== [] && isset($statistics[$entityName]) && is_array($statistics[$entityName])) {
            $statistics[$entityName]['m2m'] = $m2mStats;
        }
    }

    // =========================================================================
    // Private helpers — extracted from restoreEntity() for readability
    // =========================================================================

    /**
     * Swap ClassMetadata ID generator to AssignedGenerator for clear-before-restore runs.
     *
     * Returns [$originalIdGenerator, $originalGeneratorType] so the caller can
     * restore them after the loop. Both values are null when no swap was performed.
     *
     * @return array{0: AbstractIdGenerator|null, 1: ClassMetadata::GENERATOR_TYPE_*|null}
     * @param ClassMetadata<object> $meta
     */
    private function applyIdGeneratorSwap(
        ClassMetadata $meta,
        array $options,
        string $entityName,
    ): array {
        if (!$options['clear_before_restore']) {
            return [null, null];
        }

        $originalIdGenerator   = $meta->idGenerator;
        $originalGeneratorType = $meta->generatorType;
        $meta->setIdGeneratorType(ClassMetadata::GENERATOR_TYPE_NONE);
        $meta->setIdGenerator(new AssignedGenerator());
        $this->logger->debug('Changed ID generator to ASSIGNED for entity', ['entity' => $entityName]);

        return [$originalIdGenerator, $originalGeneratorType];
    }

    /**
     * Resolve which DB entity (if any) the incoming backup row maps to.
     *
     * Returns [$existingEntity, $foundById, $conflictingEntity].
     * $conflictingEntity is non-null when a unique-field conflict was detected.
     *
     * @param \Doctrine\Persistence\ObjectRepository<object> $entityRepository
     * @return array{0: object|null, 1: bool, 2: object|null}
     */
    private function resolveExistingEntity(
        \Doctrine\Persistence\ObjectRepository $entityRepository,
        string $entityName,
        array $uniqueFields,
        array $data,
    ): array {
        $existingEntity = null;
        $foundById = false;

        if (isset($data['id'])) {
            $existingEntity = $entityRepository->find($data['id']);
            $foundById = ($existingEntity !== null);
        }

        // If not found by ID, check by unique constraint fields
        if ($existingEntity === null && $uniqueFields !== []) {
            $criteria = [];
            foreach ($uniqueFields as $uniqueField) {
                if (isset($data[$uniqueField])) {
                    $criteria[$uniqueField] = $data[$uniqueField];
                }
            }
            if ($criteria !== []) {
                $existingEntity = $entityRepository->findOneBy($criteria);
                $this->logger->debug('Unique field lookup', [
                    'entity' => $entityName,
                    'criteria' => $criteria,
                    'found' => $existingEntity !== null,
                ]);
            }
        }

        // Check for unique constraint conflicts when found by ID
        $conflictingEntity = null;
        if ($existingEntity !== null && $foundById && $uniqueFields !== []) {
            $criteria = [];
            foreach ($uniqueFields as $uniqueField) {
                if (isset($data[$uniqueField])) {
                    $criteria[$uniqueField] = $data[$uniqueField];
                }
            }
            if ($criteria !== []) {
                $potentialConflict = $entityRepository->findOneBy($criteria);
                if ($potentialConflict !== null && \App\Util\EntityId::of($potentialConflict) !== \App\Util\EntityId::of($existingEntity)) {
                    $conflictingEntity = $potentialConflict;
                    $this->logger->warning('Unique field conflict detected', [
                        'entity' => $entityName,
                        'backup_id' => $data['id'],
                        'target_id' => \App\Util\EntityId::of($existingEntity),
                        'conflicting_id' => \App\Util\EntityId::of($conflictingEntity),
                        'criteria' => $criteria,
                    ]);
                }
            }
        }

        return [$existingEntity, $foundById, $conflictingEntity];
    }

    /**
     * Set all scalar (non-association) field values on an entity from backup data.
     *
     * Handles: ID injection for clear-before-restore, FK _id field skipping,
     * missing-field strategies, Risk backward-compat defaults, JSON null-protection,
     * and DateTime string coercion.
     * @param ClassMetadata<object> $meta
     */
    private function hydrateScalarFields(
        object $entity,
        array $data,
        ClassMetadata $meta,
        PropertyAccessor $propertyAccessor,
        string $entityName,
        ?object $existingEntity,
        array $options,
        array &$warnings,
    ): void {
        $scopeIds = RestoreTenantGuard::scopeFromOptions($options);
        if ($scopeIds !== [] && $entityName === 'Tenant' && array_key_exists('settings', $data)) {
            $live = $existingEntity instanceof \App\Entity\Tenant ? $existingEntity->getSettings() : null;
            // Switches (ai, mcp, location_map) stay live, unknown keys are dropped (S42, N10-03).
            $data['settings'] = \App\Tenant\TenantSettingKeys::forRestore(
                is_array($data['settings']) ? $data['settings'] : [],
                $live,
            );
        }
        foreach ($meta->getFieldNames() as $fieldName) {
            if ($fieldName === 'id' && $existingEntity !== null) {
                continue;
            }

            // Credentials, identity links and the organisation's place in the instance
            // are never taken from the file of an organisation restore.
            if (RestoreTenantGuard::isProtectedField($entityName, $fieldName, $scopeIds)) {
                // A questionnaire created by the restore gets a link that works for nobody (S48, Z-10).
                if ($existingEntity === null && $entity instanceof \App\Entity\SupplierQuestionnaire) {
                    $entity->revokePublicToken();
                }
                continue;
            }
            // A refused file path: an existing record keeps its file, a new one gets none.
            if (in_array($fieldName, $data[RestoreTenantGuard::REJECTED_PATHS_KEY] ?? [], true)) {
                if ($existingEntity === null && !$meta->isNullable($fieldName)) {
                    $propertyAccessor->setValue($entity, $fieldName, '');
                }
                continue;
            }

            // Keep the live optimistic-lock version of an existing row: Doctrine puts
            // it into the UPDATE's WHERE clause, so an older version from the backup
            // makes the update hit zero rows (OptimisticLockException).
            if ($existingEntity !== null && $meta->isVersioned && $fieldName === $meta->versionField) {
                continue;
            }

            if ($fieldName === 'id' && $existingEntity === null && isset($data['id']) && $options['clear_before_restore']) {
                try {
                    $reflection = new ReflectionClass($entity);
                    if ($reflection->hasProperty('id')) {
                        $reflection->getProperty('id')->setValue($entity, $data['id']);
                        $this->logger->debug('Set entity ID from backup', ['entity' => $entityName, 'id' => $data['id']]);
                    }
                } catch (\Throwable $e) {
                    $this->logger->warning('Failed to set entity ID from backup', [
                        'entity' => $entityName, 'id' => $data['id'], 'error' => $e->getMessage(),
                    ]);
                }
                continue;
            }

            // Skip FK _id fields managed via associations
            if (str_ends_with($fieldName, '_id') && $fieldName !== 'id') {
                $assocName = substr($fieldName, 0, -3);
                if ($meta->hasAssociation($assocName)) {
                    continue;
                }
            }

            if (!array_key_exists($fieldName, $data)) {
                if ($options['missing_field_strategy'] === RestoreOptions::STRATEGY_FAIL) {
                    throw new \App\Exception\Io\IoException(sprintf('Missing field: %s', $fieldName));
                }
                if ($options['missing_field_strategy'] === RestoreOptions::STRATEGY_SKIP_FIELD) {
                    continue;
                }
            }

            $value = $data[$fieldName] ?? null;

            // Default values for Risk entity backward compatibility
            if ($entityName === 'Risk' && $value === null) {
                $value = match ($fieldName) {
                    'category' => 'operational',
                    'involvesPersonalData', 'involvesSpecialCategoryData', 'requiresDPIA' => false,
                    default => null,
                };
                if ($value !== null) {
                    $this->logger->debug("Using default value for Risk.{$fieldName}", [
                        'entity_index' => null, 'default' => $value,
                    ]);
                }
            }

            if ($value === null && !array_key_exists($fieldName, $data)) {
                $value = self::LEGACY_FIELD_DEFAULTS[$entityName][$fieldName] ?? null;
            }

            $type = $meta->getTypeOfField($fieldName);

            // Null protection for non-nullable JSON/array fields
            if ($value === null && in_array($type, ['json', 'simple_array', 'array'], true)) {
                try {
                    $mapping = $meta->getFieldMapping($fieldName);
                    $isNullable = is_array($mapping) ? ($mapping['nullable'] ?? false) : ($mapping->nullable ?? false);
                    if (!$isNullable) {
                        $value = [];
                    }
                } catch (\Throwable) {
                    $value = [];
                }
            }

            // Null protection for non-nullable SCALAR fields (string/int/bool/etc.).
            // A backup may carry null for a column that maps to a typed, non-nullable
            // PHP property — e.g. Tenant::$status (string, default 'draft') or the
            // @ORM\Version Tenant::$lockVersion (int, default 0). Assigning null to
            // those throws a TypeError that aborts the whole row, and because Tenant
            // is restored first, losing it cascades into "Tenant id(N) not found" for
            // every dependent entity. Leave the property's declared default instead.
            if ($value === null && !in_array($type, ['json', 'simple_array', 'array'], true)) {
                try {
                    $mapping = $meta->getFieldMapping($fieldName);
                    $isNullable = is_array($mapping) ? ($mapping['nullable'] ?? false) : ($mapping->nullable ?? false);
                } catch (\Throwable) {
                    $isNullable = false;
                }
                if (!$isNullable) {
                    continue; // keep the entity's PHP default; do not assign null
                }
            }

            // Coerce a backing scalar back into its BackedEnum.
            // Doctrine `enumType:` columns hydrate the entity property as an enum
            // instance, so BackupService serialises the enum object — but once the
            // backup is written to disk as JSON the enum collapses to its backing
            // scalar ("identified", 1, …). On restore that scalar must be turned
            // back into the enum, otherwise PropertyAccessor::setValue() throws a
            // TypeError (which is an \Error, NOT an \Exception, so the catch below
            // would miss it and the whole row would be dropped / the restore rolled
            // back). In-memory round-trips never hit this — only file restores do.
            if ($value !== null && (is_string($value) || is_int($value))) {
                $enumClass = $this->resolveEnumType($meta, $fieldName);
                if ($enumClass !== null) {
                    $coerced = $enumClass::tryFrom($value);
                    if ($coerced === null) {
                        // Unknown legacy enum value (enum case removed since backup) —
                        // keep the property's PHP default rather than crash the row.
                        $warnings[] = sprintf(
                            'Warning: %s.%s had unknown enum value "%s"; kept default.',
                            $entityName,
                            $fieldName,
                            (string) $value,
                        );
                        continue;
                    }
                    $value = $coerced;
                }
            }

            // Convert ISO 8601 strings back to DateTime/DateTimeImmutable
            if (in_array($type, ['datetime', 'datetime_immutable', 'date', 'date_immutable', 'time', 'time_immutable'])) {
                try {
                    $expectsImmutable = str_contains((string) $type, 'immutable');
                    if (is_string($value)) {
                        $value = $expectsImmutable ? new DateTimeImmutable($value) : new DateTime($value);
                    } elseif ($value instanceof DateTimeImmutable && !$expectsImmutable) {
                        $value = DateTime::createFromImmutable($value);
                    } elseif ($value instanceof DateTime && $expectsImmutable) {
                        $value = DateTimeImmutable::createFromMutable($value);
                    }
                } catch (\Throwable $dateException) {
                    $this->logger->warning('Failed to parse date/time value', [
                        'entity' => $entityName, 'field' => $fieldName,
                        'value' => is_object($value) ? $value::class : $value,
                        'error' => $dateException->getMessage(),
                    ]);
                }
            }

            try {
                if ($propertyAccessor->isWritable($entity, $fieldName)) {
                    $propertyAccessor->setValue($entity, $fieldName, $value);
                } else {
                    $reflection = new ReflectionClass($entity);
                    if ($reflection->hasProperty($fieldName)) {
                        $reflection->getProperty($fieldName)->setValue($entity, $value);
                    }
                }
            } catch (\Throwable $e) {
                // \Throwable (not just \Exception) so a TypeError from a property
                // type-mismatch degrades to a skipped field + warning instead of
                // aborting the entire row / restore.
                $this->logger->warning('Failed to set property', [
                    'entity' => $entityName, 'field' => $fieldName,
                    'value_type' => get_debug_type($value), 'error' => $e->getMessage(),
                ]);
                $warnings[] = sprintf('Warning: Could not set %s.%s: %s', $entityName, $fieldName, $e->getMessage());
            }
        }
    }

    /**
     * Return the BackedEnum class declared via `enumType:` for a field, or null.
     *
     * Handles both the ORM 3.x FieldMapping object and the legacy array shape.
     *
     * @return class-string<\BackedEnum>|null
     * @param ClassMetadata<object> $meta
     */
    private function resolveEnumType(ClassMetadata $meta, string $fieldName): ?string
    {
        try {
            // Doctrine ORM 3.x: getFieldMapping() returns a FieldMapping whose
            // ->enumType is class-string<\BackedEnum>|null (null for non-enum fields).
            return $meta->getFieldMapping($fieldName)->enumType;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Restore ManyToOne and OneToOne associations from backup data.
     *
     * ManyToMany is handled in the second-pass via restoreManyToManyAssociations().
     * @param ClassMetadata<object> $meta
     */
    private function resolveAssociations(
        object $entity,
        array $data,
        ClassMetadata $meta,
        PropertyAccessor $propertyAccessor,
        string $entityName,
        array $scopeIds = [],
        array &$warnings = [],
    ): void {
        foreach ($meta->getAssociationNames() as $assocName) {
            if (!$meta->isSingleValuedAssociation($assocName)) {
                // ManyToMany: handled in second pass via restoreManyToManyAssociations()
                continue;
            }

            $assocIdKey = $assocName . '_id';
            if (!isset($data[$assocIdKey])) {
                continue;
            }

            $targetClass = $meta->getAssociationTargetClass($assocName);
            $assocId = $data[$assocIdKey];

            if (is_array($assocId) && isset($assocId['id'])) {
                $assocId = $assocId['id'];
            }

            if ($assocId === null) {
                continue;
            }

            if (RestoreTenantGuard::isProtectedAssociation($entityName, $assocName, $scopeIds)) {
                continue;
            }
            if (!(is_int($assocId) || is_string($assocId))
                || !$this->tenantGuard()->mayLink($entityName, $assocName, $targetClass, $assocId, $scopeIds)
            ) {
                $warnings[] = sprintf(
                    'Reference %s.%s → ID %s dropped: the target belongs to another organisation or is set by the instance operator only',
                    $entityName,
                    $assocName,
                    is_scalar($assocId) ? (string) $assocId : '?',
                );
                continue;
            }

            try {
                $relatedEntity = $this->entityManager->getReference($targetClass, $assocId);

                if ($propertyAccessor->isWritable($entity, $assocName)) {
                    $propertyAccessor->setValue($entity, $assocName, $relatedEntity);
                } else {
                    $reflection = new ReflectionClass($entity);
                    $setterCandidates = [
                        'set' . ucfirst($assocName),
                        'set' . ucfirst(preg_replace('/^.*([A-Z][a-z]+)$/', '$1', $assocName)),
                    ];
                    $setterFound = false;
                    foreach ($setterCandidates as $setterName) {
                        if ($reflection->hasMethod($setterName)) {
                            $reflection->getMethod($setterName)->invoke($entity, $relatedEntity);
                            $setterFound = true;
                            break;
                        }
                    }
                    if (!$setterFound) {
                        throw new \App\Exception\Io\IoException(sprintf(
                            'No setter found for association "%s". Tried: %s',
                            $assocName,
                            implode(', ', $setterCandidates)
                        ));
                    }
                }
            } catch (\Throwable $e) {
                $this->logger->warning('Failed to restore association', [
                    'entity' => $entityName, 'association' => $assocName,
                    'target_id' => $assocId, 'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Roll back a batch savepoint after a row error (best-effort mode).
     */
    private function restoreSavepoint(
        string $savepoint,
        \Doctrine\DBAL\Connection $connection,
        string $entityName,
    ): void {
        try {
            $this->entityManager->clear();
            $connection->rollbackSavepoint($savepoint);
            $this->logger->info('Best-effort: rolled back batch savepoint', [
                'savepoint' => $savepoint, 'entity' => $entityName,
            ]);
        } catch (\Throwable $cleanupError) {
            $this->logger->warning('Best-effort: batch savepoint rollback failed', [
                'savepoint' => $savepoint,
                'entity' => $entityName,
                'error' => $cleanupError->getMessage(),
            ]);
        }
    }

    /**
     * Attempt to reset the EntityManager after a fatal row / entity-type failure.
     *
     * Returns true when the caller should abort (no recovery available, or the reset failed).
     * Returns false when the reset succeeded and processing may continue.
     *
     * Called from:
     *  - restoreEntity() — per-row best-effort error path (private call-site)
     *  - RestoreService::restoreFromBackup() — entity-type error path (public call-site)
     */
    public function safeResetManager(
        ?EntityManagerRecovery $entityManagerRecovery,
        string $context,
        int|string|null $index,
        array &$warnings,
    ): bool {
        if ($entityManagerRecovery === null) {
            $warnings[] = 'EntityManager closed due to database error. Restore aborted.';
            return true;
        }

        try {
            // EntityManagerRecovery restores the tenant-filter / context state
            // that existed before the reset verbatim — a tenant ADMIN's restore
            // stays scoped, a SUPER_ADMIN's stays unscoped; nothing is forced.
            $entityManagerRecovery->recover();
            $this->logger->info('Best-effort: EntityManager reset after row failure', [
                'entity' => $context, 'index' => $index,
            ]);
            return false;
        } catch (\Throwable $resetError) {
            $this->logger->warning('Best-effort: could not reset EntityManager, aborting entity-type', [
                'entity' => $context, 'error' => $resetError->getMessage(),
            ]);
            return true;
        }
    }
}
