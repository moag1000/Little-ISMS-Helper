<?php

declare(strict_types=1);

namespace App\Service;

use DateTime;
use App\Doctrine\TenantFilterState;
use App\Service\Backup\BackupVersionInfo;
use App\Entity\Tenant;
use App\Service\Upload\ProtectedUploads;
use App\Service\Upload\StoredFilePath;
use App\Entity\UserSession;
use DateTimeInterface;
use App\Entity\AuditLog;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use ZipArchive;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

class BackupService
{
    /** Current backup format version (2.0 adds ZIP+files support). */
    public const string BACKUP_FORMAT_VERSION = '2.0';

    /** Minimum format version that can still be restored (legacy JSON-only). */
    public const string MIN_COMPATIBLE_VERSION = '1.0';

    /**
     * File-reference fields per entity: [entityName => fieldName].
     * Documents carry '/uploads/documents/<file>' (resolved below var/uploads), logos and
     * profile pictures 'uploads/<folder>/<file>' below public/uploads ({@see PUBLIC_UPLOAD_FOLDERS}).
     */
    private const array FILE_REFERENCE_FIELDS = [
        'Document'        => 'filePath',   // stored as '/uploads/documents/foo.pdf'
        'DocumentVersion' => 'filePath',   // version-specific upload (history)
        'Tenant'          => 'logoPath',   // stored as 'uploads/tenants/logo.png'
        'TenantBranding'  => 'logoPath',   // separate branding overrides (subsidiaries)
        'User'            => 'profilePicture', // stored as 'uploads/users/avatar_7_x.png'
    ];

    /** Public upload folder (StoredFilePath) and archive folder per entity with a public file. */
    private const array PUBLIC_UPLOAD_FOLDERS = [
        'Tenant'         => [StoredFilePath::TENANT_LOGOS, 'tenant_logos'],
        'TenantBranding' => [StoredFilePath::TENANT_LOGOS, 'tenant_logos'],
        'User'           => [StoredFilePath::USER_AVATARS, 'user_avatars'],
    ];

    /**
     * File lists per entity: [entityName => [jsonField, filenameKey, ProtectedUploads area]].
     * Training materials (ISO 27001 7.2/7.3 evidence) are a JSON list on the training.
     * tests/Service/BackupFileReferencesTest fails on a ProtectedUploads area no entry carries.
     */
    public const array FILE_LIST_FIELDS = [
        'Training' => ['materialFiles', 'filename', ProtectedUploads::TRAINING_MATERIALS],
    ];
    // Entities that contain productive user data
    // Order matters: entities with foreign keys must come after their dependencies.
    //
    // EVERY entity class in `src/Entity/` MUST be either listed here OR in
    // EXCLUDED_FROM_BACKUP below — enforced by Gate 43
    // (`scripts/quality/check_backup_entity_coverage.py`).
    private const array PRODUCTIVE_ENTITIES = [
        // Core entities (no dependencies)
        'Tenant',
        'Role',
        'Permission',
        'OrganizationSecurityProfile',
        'User',
        'Person',
        'Location',
        'Supplier',
        'SystemSettings',
        'Department', // Tenant-scoped Abteilung, FK target for responsibleDepartmentEntity

        // Tenant-level overrides / branding
        'TenantBranding',           // FK: Tenant, User (has logoPath upload)
        'TenantPolicySetting',      // FK: Tenant, User
        'TenantPolicySettingChangeAttempt', // FK: Tenant, User (audit-trail)
        'LifecycleConfig',          // FK: Tenant, User — per-tenant lifecycle override

        // SSO / Identity (after User + Role + Tenant)
        'IdentityProvider',                  // FK: Tenant
        'IdentityProviderRoleMapping',       // FK: Tenant, IdentityProvider, Role
        'IdentityProviderUserMapping',       // FK: Tenant, IdentityProvider, User
        'SsoUserApproval',                   // FK: Tenant, IdentityProvider, User

        // Configuration entities (
        'RiskApprovalConfig',       // FK: Tenant, User
        'IncidentSlaConfig',        // FK: Tenant, User
        'SupplierCriticalityLevel', // FK: Tenant
        'KpiThresholdConfig',       // FK: Tenant
        'Tag',                      // FK: Tenant
        'EntityTag',                // FK: Tag, User
        'AssetSubType',             // FK: Tenant — tenant-konfigurierbare Asset-Sub-Types

        // ISMS Core
        'Asset',
        'Control',
        'Risk',
        'RiskAppetite',
        'RiskTreatmentPlan',
        'Incident',
        'RiskIncidentLink',         // FK: Tenant, Risk, Incident, User
        'Vulnerability',
        'Patch',
        'ThreatIntelligence',

        // BCM
        'BusinessProcess',
        'BusinessContinuityPlan',
        'BCExercise',
        'Bsi2004ExerciseLog',       // FK: Tenant, BCExercise, User — BSI-200-4 evidence
        'CrisisTeam',

        // Compliance
        'ComplianceFramework',
        'ComplianceRequirement',
        'ComplianceMapping',
        'ComplianceRequirementFulfillment',
        'FulfillmentInheritanceLog', // FK: Tenant, ComplianceRequirementFulfillment, ComplianceMapping, User — audit-trail
        'Suggestion', // FK: Tenant, User — suggestion queue decisions (accept/reject audit trail, rejected pairs stay remembered)
        'MappingGapItem',

        // GDPR/Privacy (CRITICAL - was missing!)
        'ProcessingActivity',
        'DataProtectionImpactAssessment',
        'TransferImpactAssessment', // FK: Tenant, ProcessingActivity, User
        'DataBreach',
        'Consent',
        'DataSubjectRequest',       // DSGVO Art. 15-22 — FK: Tenant, User, ProcessingActivity

        // Policies & templates (global PolicyTemplate, tenant-scoped acknowledgements)
        'PolicyTemplate',           // GLOBAL (no tenant_id) — productive catalogue with custom edits
        'AuthorityTemplate',        // FK: Tenant — TISAX / authority template
        'PolicyAcknowledgement',    // FK: Tenant, Document, User — sign-offs

        // Documents & Training
        'Document',
        'DocumentVersion',          // FK: Tenant, Document, User (has filePath upload)
        'DocumentSection',          // FK: Tenant, Document, User — review/approve flow
        'DocumentControlLink',      // FK: Document, Control — link table
        'Training',
        'TrainingParticipation',    // FK: Tenant, Training, User — sign-offs
        'AccessReviewCampaign',     // FK: Tenant, User
        'AccessReviewItem',         // FK: Tenant, AccessReviewCampaign, User
        'RecurringDuty',            // FK: Tenant, User, Document — duty calendar (last completion + evidence)

        // Comments (polymorphic, after all target entities)
        'Comment',                  // FK: Tenant, User — polymorphic threads

        // Audit & Reviews
        'InternalAudit',
        'AuditChecklist',
        'AuditFinding',             // FK: Tenant, InternalAudit, Control, User
        'CorrectiveAction',         // FK: Tenant, AuditFinding, User
        'AuditFreeze',              // H-01 tamper-evident — FK: Tenant, User
        'ManagementReview',
        'ManagementDecision',       // FK: Tenant, ManagementReview, User, self (basis)

        // DORA / Penetration Testing
        'ThreatLedPenetrationTest', // DORA Art. 26 — FK: Tenant; ManyToMany: AuditFinding

        // Context & Objectives
        'ISMSContext',
        'ISMSObjective',
        'InterestedParty',
        'CorporateGovernance',
        'IsmsRegisterEntry',        // FK: Tenant, User, Person — norm registers (Paket 9)
        'IsmsRegisterLink',         // FK: IsmsRegisterEntry — polymorphic link (field + ref_id)

        // Inbound Security-Questionnaire Answer Library
        'AnswerLibraryEntry',            // FK: Tenant, User (createdBy)

        // TISAX / Prototype Protection
        'PrototypeProtectionAssessment', // FK: Tenant, Supplier, Location, User, Person
        'SupplierQuestionnaire',         // FK: Tenant, Supplier — outbound questionnaire + answers

        // Operations
        'ChangeRequest',
        'CryptographicOperation',
        'PhysicalAccessLog',
        'FourEyesApprovalRequest',  // FK: Tenant, User (requester/approver/reviewer)
        'EvidenceReverificationTask', // FK: Tenant, DocumentVersion, Control, ComplianceRequirementFulfillment, User
        'ComplianceCertificate',      // FK: Tenant, Document (certificateDocument), User (verifiedBy) — external cert held by tenant

        // Workflows
        'Workflow',
        'WorkflowStep',
        'WorkflowInstance',

        // Reports & Snapshots
        'ScheduledReport',          // FK: User (tenantId as raw int)
        'CustomReport',             // FK: User (tenantId as raw int)
        'AppliedBaseline',          // FK: Tenant, User
        'KpiSnapshot',              // FK: Tenant
        'SoaSnapshot',              // FK: Tenant, User — productive ISO 27001 SoA snapshot

        // Import audit-trail (after target entities + Document)
        'BulkImportBatch',          // FK: Tenant, Document, User — bulk-import receipts
        'BulkImportRow',            // FK: BulkImportBatch
        'ImportSession',            // FK: Tenant, User — OSCAL/CSV session
        'ImportRowEvent',           // FK: ImportSession
        'SampleDataImport',         // FK: Tenant, User — sample-data origin marker (kept for re-run idempotency)

        // Wizards
        'WizardRun',                // FK: Tenant, User — productive wizard run
        'WizardSession',            // FK: Tenant, User — wizard checkpoint state
        'WizardManualConfirmation', // FK: Tenant, User — manual compliance-check sign-off (audit evidence)

        // User Preferences (optional but useful)
        'DashboardLayout',
        'MfaToken',
        'ScheduledTask',
        'PushSubscription',         // FK: Tenant, User — Web-Push endpoints (auth-token)

        // Alva-Hint user state + telemetry
        'AlvaHintDismissal',        // FK: Tenant, User — per-user dismiss state
        'AlvaHintRenderCount',      // FK: Tenant — telemetry (kept for trend continuity)

        // Misc tenant customizations
        'GuidedTourStepOverride',   // FK: Tenant — tour customizations
        'AssetDependency',
        'DoraDataFlow',
        'DoraExitPlan',
        'DoraSubcontractor',
        'SupplierDoraContract',     // FK: Tenant, Supplier — DORA register contracts of a provider

        // Audit-Program (ISO 19011 §5.4 Jahresplan)
        'AuditProgram',             // FK: Tenant, User — links to InternalAudit children

        // TISAX BYO-Import disclaimer-trail (legal evidence)
        'TisaxLicenseConfirmation', // FK: Tenant, User — ISO 27001 Cl. 7.5.3 audit trail
        'TisaxCrosswalkEntry', // FK: Tenant — per-tenant confirmed legacy-id → VDA-ISA crosswalk

        // Resource-Planning (ISO 27001 Cl. 6.2/7.1/9.3) — restore in FK order:
        // Team (FK: Tenant, User, Person) → RoadmapGroup (FK: Team) → RoadmapTask (FK: RoadmapGroup, Team)
        'Team',                     // FK: Tenant, User, Person — JOINED-inheritance base
        'RoadmapGroup',             // FK: Tenant, Team
        'RoadmapTask',              // FK: Tenant, RoadmapGroup, Team
        'ActionItem',               // FK: Tenant, User, Person, RoadmapTask, Document, self
        'ActionItemReference',      // FK: ActionItem, Tenant — polymorphic provenance link
        'SourceConversionConfig',   // FK: Tenant — per-source auto-conversion settings
        'UnavailabilityCalendar',   // FK: Tenant — one capacity calendar per tenant
        'UnavailabilityPeriod',     // FK: UnavailabilityCalendar — holidays + shutdowns
        'RoadmapAllocation',        // FK: Tenant, RoadmapTask — planned PT per task/week
        'PlanningSettings',         // FK: Tenant — per-tenant planning configuration
    ];

    // Entities deliberately NOT backed up — enforced by Gate 43
    // (scripts/quality/check_backup_entity_coverage.py) and BackupServiceTest.
    private const array EXCLUDED_FROM_BACKUP = [
        // Global seeded catalogues (re-loadable via App\Command\Load*Command)
        'UserTenantAssignment' => 'stub for multi-tenant spec (Option A), schema migration deferred',
        'IndustryBaseline'      => 'global seeded catalogue, re-loadable via LoadIndustryBaseline commands',
        'IndustryPresetBundle'  => 'global seeded catalogue (no tenant_id) — wizard W4-B preset bundles',
        'ElementaryThreat'      => 'global BSI threat catalogue, re-loadable via LoadElementaryThreats command',
        'IctProviderLibrary'    => 'global seeded catalogue (no tenant_id), re-loadable via app:load-ict-provider-library',
        'CertificateCoverageRule' => 'global seeded catalogue (no tenant_id) — certificate→requirement coverage rules, re-loadable via fixtures',
        'ObligationNotice'      => 'reminder log (sent digests / urgent notices, purged after 90 days) — rebuilt by the next reminder run',

        // Derived / re-computable snapshots
        'PortfolioSnapshot'     => 'derived trend-cache, re-computable from primary entities',
        'ReuseTrendSnapshot'    => 'derived trend-cache, re-computable from primary entities',

        // Security credentials — read-only API tokens hold SHA-256 hashes;
        // regeneratable via app:api-token:create, deliberately kept out of
        // backup files (same hygiene as the password/salt EXCLUDED_FIELDS).
        'ApiToken'              => 'security credential (token hashes), regeneratable via app:api-token:create',
        'OAuthClient'           => 'self-registered app of the assistant connection (OAuth); apps connect again after a restore',
        'OAuthAuthorizationCode' => 'single-use code of 60 seconds, never worth a backup',
    ];

    // Fields to exclude from backup (sensitive or regeneratable)
    private const array EXCLUDED_FIELDS = [
        'password',
        'salt',
        'mfaSecret',
        'resetToken',
        'resetTokenExpiresAt',
        'passwordLinkHash',
        'passwordLinkExpiresAt',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly ?BackupEncryptionService $backupEncryption = null
    ) {
    }

    /**
     * Create a backup of all productive data.
     *
     * When $tenantScope is provided, only entities belonging to that tenant (and its
     * subsidiaries for holding tenants) are included.  Entities without a `tenant`
     * association (e.g. Role, Permission, SystemSettings) are silently skipped and
     * their names are recorded in metadata.skipped_global_entities.
     *
     * @param bool        $includeAuditLog    Include audit log in backup
     * @param bool        $includeUserSessions Include user sessions in backup
     * @param bool        $includeFiles       When true, collect file-path references for ZIP packaging
     * @param Tenant|null $tenantScope        When set, restricts backup to this tenant's data
     * @return array Backup data with metadata
     * @throws \Exception If an error occurs during backup creation (rethrown after logging)
     */
    public function createBackup(
        bool $includeAuditLog = true,
        bool $includeUserSessions = false,
        bool $includeFiles = true,
        ?Tenant $tenantScope = null
    ): array {
        // Explicit scope, never the tenant filter: a worker pin made the instance backup one org's (S23).
        return TenantFilterState::suspended(
            $this->entityManager,
            fn (): array => $this->collectBackup($includeAuditLog, $includeUserSessions, $includeFiles, $tenantScope),
        );
    }

    private function collectBackup(
        bool $includeAuditLog,
        bool $includeUserSessions,
        bool $includeFiles,
        ?Tenant $tenantScope,
    ): array {
        // Determine scope tree (self + all subsidiaries for holding tenants)
        $scopeIds = $this->resolveScopeIds($tenantScope);
        $scopeType = $this->resolveScopeType($tenantScope);

        $this->logger->info('Starting backup creation', [
            'include_audit_log'   => $includeAuditLog,
            'include_user_sessions' => $includeUserSessions,
            'include_files'       => $includeFiles,
            'tenant_scope'        => $tenantScope?->getId(),
            'scope_type'          => $scopeType,
            'scope_ids'           => $scopeIds,
        ]);

        /** @var array{metadata: array<string, mixed>, data: array<string, mixed>, statistics: array<string, int>} $backup */
        $backup = [
            'metadata' => [
                'version'            => self::BACKUP_FORMAT_VERSION,
                'app_version'        => BackupVersionInfo::application($this->projectDir),
                'schema_version'     => BackupVersionInfo::schema($this->entityManager),
                'php_version'        => PHP_VERSION,
                'symfony_version'    => \Symfony\Component\HttpKernel\Kernel::VERSION,
                'doctrine_version'   => BackupVersionInfo::doctrine(),
                'files_included'     => false, // updated below if files are packaged
                'file_count'         => 0,
                'created_at'         => (new DateTime())->format('c'),
                'scope_type'         => $scopeType,
                'tenant_scope'       => $scopeIds,
            ],
            'data'                       => [],
            'statistics'                 => [],
        ];

        $skippedGlobalEntities = [];

        // Backup productive entities
        foreach (self::PRODUCTIVE_ENTITIES as $entityName) {
            $entityClass = 'App\\Entity\\' . $entityName;
            if (!class_exists($entityClass)) {
                $this->logger->warning('Entity class not found, skipping', ['entity' => $entityName]);
                continue;
            }

            // When a tenant scope is active, skip entities without a tenant association —
            // except the organisation records of the scope themselves: they carry all
            // organisation settings (branding, TLP, authorities, on-call, DPO, map, …)
            // and an organisation backup without them restores an unconfigured tenant.
            if ($tenantScope !== null && $entityClass === Tenant::class) {
                $tenants = $this->entityManager->getRepository(Tenant::class)->findBy(['id' => $scopeIds]);
                $backup['data'][$entityName] = $this->serializeEntities($tenants);
                $backup['statistics'][$entityName] = count($tenants);
                continue;
            }

            if ($tenantScope !== null && !$this->entityHasTenantField($entityClass)) {
                $skippedGlobalEntities[] = $entityName;
                $this->logger->debug('Skipping global entity (no tenant field) in tenant-scoped backup', [
                    'entity' => $entityName,
                ]);
                continue;
            }

            try {
                $entities = $this->fetchEntities($entityClass, $scopeIds);
                $backup['data'][$entityName] = $this->serializeEntities($entities);
                $backup['statistics'][$entityName] = count($entities);

                $this->logger->info('Backed up entity', [
                    'entity' => $entityName,
                    'count'  => count($entities),
                ]);
            } catch (\Exception $e) {
                $this->logger->error('Error backing up entity', [
                    'entity' => $entityName,
                    'error'  => $e->getMessage(),
                ]);
                throw $e;
            }
        }

        if ($skippedGlobalEntities !== []) {
            $backup['metadata']['skipped_global_entities'] = $skippedGlobalEntities;
        }

        // Collect file references for optional ZIP packaging
        if ($includeFiles) {
            $fileRefs = $this->collectFileReferences($backup['data']);
            $backup['metadata']['_file_refs'] = $fileRefs; // internal; used by saveBackupToFile()
        }

        // Backup audit log if requested
        if ($includeAuditLog) {
            try {
                $entities = $this->fetchEntities(AuditLog::class, $scopeIds);
                $backup['data']['AuditLog'] = $this->serializeEntities($entities);
                $backup['statistics']['AuditLog'] = count($entities);

                $this->logger->info('Backed up audit log', ['count' => count($entities)]);
            } catch (\Exception $e) {
                $this->logger->error('Error backing up audit log', ['error' => $e->getMessage()]);
            }
        }

        // Backup user sessions if requested
        if ($includeUserSessions) {
            $sessionClass = UserSession::class;
            if (class_exists($sessionClass)) {
                try {
                    // UserSession has no tenant field: scope it through its user, otherwise
                    // an organisation backup carried every organisation's sessions.
                    $sessions = $scopeIds === []
                        ? $this->fetchEntities($sessionClass, [])
                        : $this->entityManager->getRepository($sessionClass)->createQueryBuilder('s')
                            ->join('s.user', 'u')
                            ->andWhere('u.tenant IN (:scope)')
                            ->setParameter('scope', $scopeIds)
                            ->getQuery()
                            ->getResult();
                    $backup['data']['UserSession'] = $this->serializeEntities($sessions);
                    $backup['statistics']['UserSession'] = count($sessions);

                    $this->logger->info('Backed up user sessions', ['count' => count($sessions)]);
                } catch (\Exception $e) {
                    $this->logger->error('Error backing up user sessions', ['error' => $e->getMessage()]);
                }
            }
        }

        // Encrypt sensitive SystemSettings values before computing the hash.
        if ($this->backupEncryption !== null && isset($backup['data']['SystemSettings'])) {
            $backup['data']['SystemSettings'] = $this->encryptSystemSettingsValues($backup['data']['SystemSettings']);
        }

        // SHA256 integrity seal: hash over the data section only (not metadata, to avoid chicken-egg).
        $backup['metadata']['sha256'] = hash('sha256', (string) json_encode($backup['data']));

        $this->logger->info('Backup creation completed', [
            'total_entities' => count($backup['statistics']),
            'total_records'  => array_sum($backup['statistics']),
        ]);

        return $backup;
    }

    // ------------------------------------------------------------------
    // Tenant-scope helpers
    // ------------------------------------------------------------------

    /**
     * Resolve the list of tenant IDs that belong to the given scope.
     * Returns an empty array when $tenantScope is null (= global backup).
     *
     * @return int[]
     */
    public function resolveScopeIds(?Tenant $tenantScope): array
    {
        if ($tenantScope === null) {
            return [];
        }

        $ids = [$tenantScope->getId()];
        foreach ($tenantScope->getAllSubsidiaries() as $subsidiary) {
            $ids[] = $subsidiary->getId();
        }

        return array_filter($ids, fn ($id): bool => $id !== null);
    }

    /**
     * Return 'global', 'holding', or 'single' depending on the scope.
     */
    private function resolveScopeType(?Tenant $tenantScope): string
    {
        if ($tenantScope === null) {
            return 'global';
        }

        return $tenantScope->getAllSubsidiaries() !== [] ? 'holding' : 'single';
    }

    /**
     * Check whether an entity class has a `tenant` single-valued association.
     */
    private function entityHasTenantField(string $entityClass): bool
    {
        try {
            $metadata = $this->entityManager->getClassMetadata($entityClass);
            foreach ($metadata->getAssociationNames() as $name) {
                if ($name === 'tenant' && $metadata->isSingleValuedAssociation($name)) {
                    return true;
                }
            }
        } catch (\Exception) {
            // Entity not registered with Doctrine (e.g. in tests) → treat as no tenant field
        }

        return false;
    }

    /**
     * Fetch entities for an entity class, optionally filtered by tenant scope IDs.
     *
     * When $scopeIds is empty (global backup) all rows are returned via findAll().
     * When $scopeIds is non-empty, a QueryBuilder filters `e.tenant IN (:scope)` —
     * but only if the entity has a `tenant` association; otherwise findAll() is used.
     *
     * @param int[] $scopeIds
     * @return object[]
     */
    private function fetchEntities(string $entityClass, array $scopeIds): array
    {
        $repository = $this->entityManager->getRepository(\App\Util\Param::classString($entityClass));
        if ($scopeIds === [] || !$this->entityHasTenantField($entityClass)) {
            // Some repositories block findAll() against tenant leaks and offer
            // findAllGlobal() for operator tasks (ComplianceMappingRepository).
            // Without this every global backup and Quick-Fix snapshot aborted.
            return method_exists($repository, 'findAllGlobal') ? $repository->findAllGlobal() : $repository->findAll();
        }

        $qb = $repository->createQueryBuilder('e');
        $qb->andWhere('e.tenant IN (:scope)')
            ->setParameter('scope', $scopeIds);

        return $qb->getQuery()->getResult();
    }

    /**
     * Save backup to file.
     *
     * When the backup array contains resolvable file references
     * (i.e. createBackup() was called with $includeFiles=true and actual files exist),
     * a ZIP archive is produced:
     *
     *   backup_YYYY-MM-DD_HH-ii-ss.zip
     *   ├── backup.json
     *   └── files/
     *       ├── documents/uuid.pdf
     *       ├── tenant_logos/logo.png
     *       └── user_avatars/avatar_7_x.png
     *
     * When no files exist (or $includeFiles was false), the legacy .json.gz is produced.
     *
     * @param array $backup Backup data (returned by createBackup())
     * @param string|null $filename Optional base filename (without extension)
     * @return string Absolute path to the produced file (.zip or .json.gz)
     */
    public function saveBackupToFile(array $backup, ?string $filename = null): string
    {
        $backupDir = $this->projectDir . '/var/backups';

        if (!is_dir($backupDir) && !mkdir($backupDir, 0755, true)) {
            throw new FileException('Could not create backup directory: ' . $backupDir);
        }

        $baseName = $filename ?? ('backup_' . date('Y-m-d_H-i-s'));
        // Strip any extension the caller may have included
        $baseName = preg_replace('/\.(json|zip|gz).*$/', '', $baseName) ?? $baseName;

        // Determine whether we should build a ZIP with embedded files
        $fileRefs = $backup['metadata']['_file_refs'] ?? [];
        $existingFileRefs = $this->filterExistingFiles($fileRefs);

        if ($existingFileRefs !== []) {
            return $this->saveAsZip($backup, $existingFileRefs, $backupDir, $baseName);
        }

        // Fallback: legacy .json + optional .gz
        return $this->saveAsJson($backup, $backupDir, $baseName);
    }

    /**
     * Build a ZIP archive containing backup.json + all referenced files.
     *
     * @param array  $backup          Full backup array (metadata._file_refs will be stripped before embedding)
     * @param array  $fileRefs        Map of zipPath → absoluteLocalPath for files that exist on disk
     * @param string $backupDir       Absolute directory where the ZIP is written
     * @param string $baseName        Filename without extension
     * @return string Absolute path to the produced .zip file
     */
    private function saveAsZip(array $backup, array $fileRefs, string $backupDir, string $baseName): string
    {
        if (!class_exists(ZipArchive::class)) {
            $this->logger->warning('ZipArchive not available, falling back to JSON-only backup');
            return $this->saveAsJson($backup, $backupDir, $baseName);
        }

        $zipPath = $backupDir . '/' . $baseName . '.zip';

        // Update metadata counts and remove internal _file_refs before embedding
        $backup['metadata']['files_included'] = true;
        $backup['metadata']['file_count']     = count($fileRefs);
        unset($backup['metadata']['_file_refs']);

        $json = json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \App\Exception\Io\IoException('Failed to encode backup data to JSON: ' . json_last_error_msg());
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \App\Exception\Io\IoException('Could not create ZIP archive: ' . $zipPath);
        }

        $zip->addFromString('backup.json', $json);

        foreach ($fileRefs as $zipEntryPath => $localAbsPath) {
            // Security: validate that the zip entry path stays within files/
            $safeEntry = $this->sanitizeZipEntryPath($zipEntryPath);
            if ($safeEntry === null) {
                $this->logger->warning('Skipping file reference with unsafe ZIP path', [
                    'path' => $zipEntryPath,
                ]);
                continue;
            }
            $zip->addFile($localAbsPath, 'files/' . $safeEntry);
        }

        $zip->close();

        $this->logger->info('Backup saved as ZIP archive', [
            'file'       => $zipPath,
            'size'       => filesize($zipPath),
            'file_count' => count($fileRefs),
        ]);

        return $zipPath;
    }

    /**
     * Save backup as plain JSON (optionally gzip-compressed) — legacy format.
     */
    private function saveAsJson(array $backup, string $backupDir, string $baseName): string
    {
        // Strip internal key before writing
        unset($backup['metadata']['_file_refs']);
        $backup['metadata']['files_included'] = false;
        $backup['metadata']['file_count']     = 0;

        $filepath = $backupDir . '/' . $baseName . '.json';

        $json = json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \App\Exception\Io\IoException('Failed to encode backup data to JSON: ' . json_last_error_msg());
        }

        if (file_put_contents($filepath, $json) === false) {
            throw new FileException('Could not write backup file: ' . $filepath);
        }

        // Compress the backup file (if ext-zlib is available)
        $this->compressBackupFile($filepath);

        // Determine final filepath (compressed or uncompressed)
        $finalPath = file_exists($filepath . '.gz') ? $filepath . '.gz' : $filepath;

        $this->logger->info('Backup saved to file', [
            'file'       => $finalPath,
            'size'       => filesize($finalPath),
            'compressed' => file_exists($filepath . '.gz'),
        ]);

        return $finalPath;
    }

    /**
     * Get list of available backups.
     *
     * When $scope is null, all backups are returned (SUPER_ADMIN behaviour).
     * When $scope is a Tenant, the listing is filtered to backups whose embedded
     * tenant_scope lies completely inside the scope's accessible tree (self + subsidiaries).
     *
     * Detection order for each file:
     *   1. Sidecar `<filename>.meta.json` (preferred — fast, no decompression)
     *   2. Read metadata from backup payload (ZIP/gz/json) — opportunistically writes a sidecar
     *   3. Legacy filename without metadata → tenant_scope is null
     *
     * Legacy backups without detectable scope are EXCLUDED from non-SUPER listings
     * (safer default). SUPER (scope=null) always sees them.
     *
     * @param Tenant|null $scope When set, restricts the listing to backups in scope's tree
     * @return array List of backup files with metadata (filename, path, size, created_at,
     *               tenant_scope_ids, scope_type)
     */
    public function listBackups(?Tenant $scope = null): array
    {
        $backupDir = $this->projectDir . '/var/backups';

        if (!is_dir($backupDir)) {
            return [];
        }

        // Include both created backups (backup_*) and uploaded files (uploaded_*)
        // Support compressed (.gz), uncompressed (.json), and ZIP (.zip) files.
        // Sidecar `*.meta.json` files match the `backup_*.json` glob too, so
        // they are filtered out below.
        $files = array_merge(
            glob($backupDir . '/backup_*.zip') ?: [],
            glob($backupDir . '/backup_*.json.gz') ?: [],
            glob($backupDir . '/backup_*.json') ?: [],
            glob($backupDir . '/uploaded_*.zip') ?: [],
            glob($backupDir . '/uploaded_*.json.gz') ?: [],
            glob($backupDir . '/uploaded_*.json') ?: [],
            glob($backupDir . '/uploaded_*.gz') ?: []
        );

        // Strip Phase-5 sidecar files (`*.meta.json`) from the listing.
        $files = array_values(array_filter(
            $files,
            static fn (string $f): bool => !str_ends_with($f, '.meta.json')
        ));

        $accessibleIds = $this->resolveScopeIds($scope);
        $backups = [];

        foreach ($files as $file) {
            $tenantScopeIds = $this->detectBackupTenantScope($file);

            // Apply tenant filter when a scope is active
            if ($scope !== null && !$this->scopeIdsVisibleTo($tenantScopeIds, $accessibleIds)) {
                continue;
            }

            $backups[] = [
                'filename'         => basename($file),
                'path'             => $file,
                'size'             => filesize($file),
                'created_at'       => date('Y-m-d H:i:s', (int) filemtime($file)),
                'tenant_scope_ids' => $tenantScopeIds,
                'scope_type'       => $tenantScopeIds === null
                    ? 'unknown'
                    : ($tenantScopeIds === [] ? 'global' : 'tenant'),
            ];
        }

        // Sort by creation date (newest first)
        usort($backups, fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at']);

        return $backups;
    }

    /**
     * The one filename rule for every backup endpoint (download, validate,
     * preview, restore, delete): created and uploaded backups in all formats
     * (.zip with files, .json.gz, .json, legacy .gz), no path, no sidecar.
     */
    /**
     * The entity names a restore may write: exactly what createBackup() writes. Anything
     * else in a backup file (ApiToken, ObligationNotice, a made-up name) is foreign to the
     * format and is dropped by RestoreService — a restore must never plant credentials.
     *
     * @return list<string>
     */
    public static function restorableEntityNames(): array
    {
        return [...self::PRODUCTIVE_ENTITIES, 'AuditLog', 'UserSession'];
    }

    public static function isBackupFilename(string $filename): bool
    {
        return $filename === basename($filename)
            && preg_match('/^(backup_|uploaded_)[A-Za-z0-9_.-]+\.(zip|json\.gz|json|gz)$/', $filename) === 1
            && !str_ends_with($filename, '.meta.json');
    }

    /**
     * Single source of truth for backup visibility (listing, download, delete, preview).
     *
     * $scope = null (SUPER_ADMIN) sees every existing backup. A tenant scope sees only
     * backups whose embedded tenant_scope lies completely inside its accessible tree. Instance-wide
     * (empty scope) and legacy/unknown-scope backups are NOT visible to a tenant scope.
     * Filenames are validated against traversal; missing files are not visible.
     */
    public function isBackupVisibleTo(string $filename, ?Tenant $scope): bool
    {
        if (!self::isBackupFilename($filename)) {
            return false;
        }

        $filepath = $this->projectDir . '/var/backups/' . $filename;
        if (!is_file($filepath)) {
            return false;
        }
        if ($scope === null) {
            return true;
        }

        return $this->scopeIdsVisibleTo(
            $this->detectBackupTenantScope($filepath),
            $this->resolveScopeIds($scope)
        );
    }

    /**
     * @param int[]|null $backupScopeIds null = unknown/legacy, [] = instance-wide
     * @param int[]      $accessibleIds
     */
    private function scopeIdsVisibleTo(?array $backupScopeIds, array $accessibleIds): bool
    {
        if ($backupScopeIds === null || $backupScopeIds === []) {
            return false;
        }

        // Every organisation of the backup must be accessible: a subsidiary admin must not
        // see (download, delete, restore) a holding backup with the siblings' data.
        return array_diff($backupScopeIds, $accessibleIds) === [];
    }

    /**
     * Moves an uploaded backup into place and makes sure it can be read as a backup. A file that passes
     * the type check but is damaged or packed wrongly is deleted again and refused now, not only when
     * someone later tries to restore it.
     *
     * @throws \UnexpectedValueException when the file is not a readable backup
     */
    public function storeUploadedBackup(\Symfony\Component\HttpFoundation\File\UploadedFile $file, string $directory, string $filename): void
    {
        $file->move($directory, $filename);
        try {
            $this->loadBackupFromFile($directory . '/' . $filename);
        } catch (\Throwable $unreadable) {
            @unlink($directory . '/' . $filename);
            throw new \UnexpectedValueException('Backup upload unreadable: ' . $unreadable->getMessage(), 0, $unreadable);
        }
    }

    /**
     * An uploaded file belongs to the organisation of the admin who uploaded it,
     * whatever its metadata claims: the sidecar records the uploader's scope, so
     * a crafted file naming another organisation never shows up in that
     * organisation's backup list. The instance operator (null scope) keeps the
     * file's own declaration.
     */
    public function recordUploadScope(string $filepath, ?Tenant $uploaderScope, string $uploadedBy): void
    {
        if ($uploaderScope === null) {
            return;
        }
        @file_put_contents($filepath . '.meta.json', (string) json_encode([
            'tenant_scope' => [$uploaderScope->getId()],
            'uploaded_by' => $uploadedBy,
            'detected_at' => date('c'),
        ]));
    }

    /**
     * Detect the tenant_scope embedded in a backup file.
     *
     * Returns:
     *  - array of tenant IDs (possibly empty = global backup) when detectable
     *  - null when not detectable (legacy filename without sidecar / unreadable metadata)
     *
     * Performs opportunistic sidecar caching: when scope is detected from the
     * backup payload (slow path), a `<filename>.meta.json` is written alongside
     * so subsequent listBackups() calls hit the fast path without decompression.
     *
     * @return int[]|null
     */
    private function detectBackupTenantScope(string $filepath): ?array
    {
        $sidecarPath = $filepath . '.meta.json';

        // Fast path: sidecar file
        if (is_file($sidecarPath)) {
            $sidecar = @json_decode((string) @file_get_contents($sidecarPath), true);
            if (is_array($sidecar) && array_key_exists('tenant_scope', $sidecar)) {
                $scope = $sidecar['tenant_scope'];
                return is_array($scope)
                    ? array_values(array_map(static fn ($v): int => (int) $v, $scope))
                    : null;
            }
        }

        // Slow path: read metadata from the backup payload
        $metadata = $this->readBackupMetadata($filepath);
        if ($metadata === null) {
            return null;
        }

        $scope = $metadata['tenant_scope'] ?? null;
        if ($scope === null) {
            // Backup metadata present but no tenant_scope — treat as unknown (legacy/global)
            return null;
        }

        $scopeIds = is_array($scope)
            ? array_values(array_map(static fn ($v): int => (int) $v, $scope))
            : [];

        // Opportunistic sidecar write (best-effort — silent on failure)
        @file_put_contents(
            $sidecarPath,
            (string) json_encode(['tenant_scope' => $scopeIds, 'detected_at' => date('c')])
        );

        return $scopeIds;
    }

    /**
     * Read the `metadata` section of a backup file without restoring data.
     *
     * Supports .zip (reads backup.json), .json.gz, .gz, and .json.
     * Returns null on any failure (corrupt file, missing extension support, …).
     *
     * @return array<string, mixed>|null
     */
    private function readBackupMetadata(string $filepath): ?array
    {
        try {
            if ($this->isZipFile($filepath)) {
                if (!class_exists(ZipArchive::class)) {
                    return null;
                }
                $zip = new ZipArchive();
                if ($zip->open($filepath) !== true) {
                    return null;
                }
                $stat = $zip->statName('backup.json');
                // Same bomb guard as the restore: listing a file must not inflate it unbounded.
                $json = is_array($stat) && (int) $stat['size'] <= self::MAX_BACKUP_JSON_BYTES ? $zip->getFromName('backup.json') : false;
                $zip->close();
                if ($json === false) {
                    return null;
                }
            } elseif (str_ends_with($filepath, '.gz')) {
                if (!extension_loaded('zlib')) {
                    return null;
                }
                $raw = @file_get_contents($filepath);
                if ($raw === false) {
                    return null;
                }
                $json = @gzdecode($raw, self::MAX_BACKUP_JSON_BYTES);
                if ($json === false) {
                    return null;
                }
            } else {
                $json = (int) @filesize($filepath) <= self::MAX_BACKUP_JSON_BYTES ? @file_get_contents($filepath) : false;
                if ($json === false) {
                    return null;
                }
            }

            $decoded = json_decode($json, true);
            if (!is_array($decoded) || !isset($decoded['metadata']) || !is_array($decoded['metadata'])) {
                return null;
            }

            return $decoded['metadata'];
        } catch (\Exception $e) {
            $this->logger->warning('Backup metadata unreadable: {msg}', ['msg' => $e->getMessage()]);

            return null;
        }
    }

    /** Largest backup.json / decompressed JSON a restore reads (zip/gzip bomb guard). */
    private const int MAX_BACKUP_JSON_BYTES = 1024 * 1024 * 1024;

    /** Largest single embedded file and the sum of all embedded files written by a restore. */
    private const int MAX_ARCHIVE_FILE_BYTES = 100 * 1024 * 1024;
    private const int MAX_ARCHIVE_TOTAL_BYTES = 4 * 1024 * 1024 * 1024;

    /**
     * Folders below public/uploads/ that a backup archive carries ({@see collectFileReferences()}).
     * Nothing else is ever written from an archive.
     */
    private const array ARCHIVE_FILE_FOLDERS = ['documents', 'document_versions', 'tenant_logos', 'user_avatars', 'training_materials'];

    /** Archive folders whose files go below var/uploads/<area> (outside the web root). */
    private const array ARCHIVE_PROTECTED_FOLDERS = [
        'documents' => ProtectedUploads::DOCUMENTS,
        'document_versions' => ProtectedUploads::DOCUMENTS,
        'training_materials' => ProtectedUploads::TRAINING_MATERIALS,
    ];

    /**
     * Load backup from file.
     *
     * Supports three formats automatically detected by magic bytes / extension:
     *  - ZIP archive (.zip): reads backup.json
     *  - gzip-compressed JSON (.json.gz / .gz)
     *  - Plain JSON (.json)
     *
     * Reading never writes anything: preview, validation and dry run use it too. The files
     * embedded in a ZIP are written by {@see extractArchiveFiles()}, which the restore calls
     * after the data has been committed.
     *
     * @param string $filepath Path to backup file
     * @return array Backup data
     */
    public function loadBackupFromFile(string $filepath): array
    {
        if (!file_exists($filepath)) {
            throw new \App\Exception\InvalidArgument\InvalidArgumentException('Backup file not found: ' . $filepath, 'filepath');
        }

        // Auto-detect ZIP by magic bytes (PK\x03\x04) for robustness
        if ($this->isZipFile($filepath)) {
            return $this->loadFromZip($filepath);
        }

        // Decompress if needed
        if (str_ends_with($filepath, '.gz')) {
            // Check if zlib extension is available
            if (!extension_loaded('zlib')) {
                throw new \App\Exception\Io\IoException('Cannot decompress backup: ext-zlib extension not available');
            }

            // max_length stops a gzip bomb; suppress the warning for intentionally corrupted test files
            $json = @gzdecode((string) file_get_contents($filepath), self::MAX_BACKUP_JSON_BYTES);
            if ($json === false) {
                throw new \App\Exception\Io\IoException('Failed to decompress backup file (corrupt or larger than the limit)');
            }
        } else {
            $json = file_get_contents($filepath);
        }

        $backup = json_decode((string) $json, true);
        if (!is_array($backup)) {
            throw new \App\Exception\Io\IoException('Failed to decode backup JSON: ' . json_last_error_msg());
        }

        return $this->stripInternalMetadata($backup);
    }


    /** File types that must never be written below public/ from a backup archive. */
    private const array UNSAFE_ARCHIVE_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'pht',
        'shtml', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd', 'ini',
    ];

    /**
     * Whether a path from inside a backup archive may be extracted below public/uploads/.
     * Rejects traversal ("..", absolute, backslash, NUL), hidden files (.htaccess,
     * .user.ini), executable file types, and every final extension the upload check does
     * not accept either ({@see FileUploadSecurityService::getAllowedExtensions()}) — so no
     * .html, .svg or .js lands on the application's origin.
     */
    public static function isSafeArchivePath(string $relativePath): bool
    {
        if ($relativePath === '' || str_contains($relativePath, "\0") || str_contains($relativePath, '\\')
            || str_starts_with($relativePath, '/')
        ) {
            return false;
        }
        foreach (explode('/', $relativePath) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_starts_with($segment, '.')) {
                return false;
            }
        }
        $basename = strtolower(basename($relativePath));
        foreach (explode('.', $basename) as $i => $part) {
            // "shell.php.jpg" is executed by some server configurations as well
            if ($i > 0 && in_array($part, self::UNSAFE_ARCHIVE_EXTENSIONS, true)) {
                return false;
            }
        }

        return in_array(pathinfo($basename, PATHINFO_EXTENSION), FileUploadSecurityService::ALLOWED_EXTENSIONS, true);
    }

    /**
     * Load backup.json from a ZIP archive. Embedded files stay in the archive.
     */
    private function loadFromZip(string $filepath): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \App\Exception\Io\IoException('ZipArchive extension is not available — cannot read ZIP backup');
        }

        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            throw new \App\Exception\Io\IoException('Failed to open ZIP backup: ' . $filepath);
        }

        $stat = $zip->statName('backup.json');
        if ($stat === false) {
            $zip->close();
            throw new \App\Exception\Io\IoException('ZIP backup does not contain backup.json');
        }
        if ((int) $stat['size'] > self::MAX_BACKUP_JSON_BYTES) {
            $zip->close();
            throw new \App\Exception\Io\IoException('backup.json in the ZIP backup is larger than the limit');
        }

        $jsonContent = $zip->getFromName('backup.json');
        $zip->close();
        if ($jsonContent === false) {
            throw new \App\Exception\Io\IoException('ZIP backup does not contain backup.json');
        }

        $backup = json_decode($jsonContent, true);
        if (!is_array($backup)) {
            throw new \App\Exception\Io\IoException('Failed to decode backup JSON from ZIP: ' . json_last_error_msg());
        }

        $this->logger->info('Loaded backup from ZIP', ['file' => $filepath]);

        return $this->stripInternalMetadata($backup);
    }

    /**
     * Metadata keys starting with "_" are set by this application at run time, never by a file.
     *
     * @param mixed[] $backup
     * @return mixed[]
     */
    private function stripInternalMetadata(array $backup): array
    {
        if (isset($backup['metadata']) && is_array($backup['metadata'])) {
            foreach (array_keys($backup['metadata']) as $key) {
                if (is_string($key) && str_starts_with($key, '_')) {
                    unset($backup['metadata'][$key]);
                }
            }
        }

        return $backup;
    }

    /**
     * Writes the files embedded in a ZIP backup — documents to var/uploads/documents, logos to
     * public/uploads/<folder> — called by the restore
     * after the data has been committed, never by preview, validation or dry run.
     *
     * Only the folders a backup carries, only file types the upload check accepts, size
     * limits per file and in total. An organisation restore ($scopeIds not empty) never
     * replaces an existing file: the folders are shared by all organisations, and a file
     * with the same name may be another organisation's evidence.
     *
     * @param int[]    $scopeIds  tenant ids of an organisation restore; [] = instance restore
     * @param string[] $warnings
     * @return int number of files written
     */
    public function extractArchiveFiles(string $filepath, array $scopeIds, array &$warnings = []): int
    {
        if (!is_file($filepath) || !$this->isZipFile($filepath) || !class_exists(ZipArchive::class)) {
            return 0;
        }
        $zip = new ZipArchive();
        if ($zip->open($filepath) !== true) {
            return 0;
        }

        $uploadsDir = $this->projectDir . '/public/uploads';
        if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0755, true) && !is_dir($uploadsDir)) {
            $zip->close();
            $warnings[] = 'Dateien der Sicherung nicht entpackt: Upload-Verzeichnis fehlt.';
            return 0;
        }
        $uploadsBase = (string) realpath($uploadsDir) . '/';
        $protected = new ProtectedUploads($this->projectDir);

        $written = 0;
        $skipped = 0;
        $kept = 0;
        $total = 0;
        for ($i = 0; $i < $zip->count(); $i++) {
            $stat = $zip->statIndex($i);
            $entryName = is_array($stat) ? (string) $stat['name'] : '';
            if (!str_starts_with($entryName, 'files/') || str_ends_with($entryName, '/')) {
                continue;
            }
            $relativePath = substr($entryName, strlen('files/'));
            $folder = explode('/', $relativePath)[0];
            $size = $stat['size'];

            if (!self::isSafeArchivePath($relativePath)
                || !in_array($folder, self::ARCHIVE_FILE_FOLDERS, true)
                || $size > self::MAX_ARCHIVE_FILE_BYTES
                || $total + $size > self::MAX_ARCHIVE_TOTAL_BYTES
            ) {
                $this->logger->warning('Skipping file from backup archive', ['entry' => $entryName, 'size' => $size]);
                $skipped++;
                continue;
            }

            // Documents (and versions, stored as /uploads/documents/<file>) and training
            // materials go outside the web root.
            $area = self::ARCHIVE_PROTECTED_FOLDERS[$folder] ?? null;
            $base = $area !== null ? (string) realpath($protected->directory($area)) . '/' : $uploadsBase;
            // Logos and profile pictures go where Tenant.logoPath / User.profilePicture point
            // ('uploads/tenants/<file>', 'uploads/users/<file>').
            $publicFolder = array_column(self::PUBLIC_UPLOAD_FOLDERS, 0, 1)[$folder] ?? null;
            $targetPath = match (true) {
                $area !== null => $base . basename($relativePath),
                $publicFolder !== null => $base . $publicFolder . '/' . basename($relativePath),
                default => $base . $relativePath,
            };
            $targetDir = dirname($targetPath);
            if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
                $skipped++;
                continue;
            }
            if (!str_starts_with((string) realpath($targetDir) . '/', $base)) {
                $skipped++;
                continue;
            }
            if ($scopeIds !== [] && file_exists($targetPath)) {
                $kept++;
                continue;
            }

            $content = $zip->getFromIndex($i);
            if ($content !== false && strlen($content) <= self::MAX_ARCHIVE_FILE_BYTES
                && file_put_contents($targetPath, $content) !== false
            ) {
                $total += strlen($content);
                $written++;
            } else {
                $skipped++;
            }
        }
        $zip->close();

        if ($skipped > 0) {
            $warnings[] = sprintf(
                '%d Datei(en) der Sicherung nicht entpackt: unzulässiger Pfad oder Dateityp, oder zu groß.',
                $skipped,
            );
        }
        if ($kept > 0) {
            $warnings[] = sprintf(
                '%d Datei(en) der Sicherung nicht entpackt: eine Datei mit diesem Namen ist bereits vorhanden.',
                $kept,
            );
        }
        $this->logger->info('Extracted files from backup archive', [
            'file' => $filepath, 'written' => $written, 'skipped' => $skipped, 'kept' => $kept,
        ]);

        return $written;
    }

    /**
     * Detect ZIP format via magic bytes (PK header: 0x50 0x4B 0x03 0x04).
     */
    private function isZipFile(string $filepath): bool
    {
        $handle = fopen($filepath, 'rb');
        if ($handle === false) {
            return false;
        }
        $header = fread($handle, 4);
        fclose($handle);
        return $header !== false && $header === "PK\x03\x04";
    }

    /**
     * Collect all file references from the serialized entity data.
     *
     * Returns a map of [zipEntryPath => absoluteLocalPath].
     * Only entities listed in FILE_REFERENCE_FIELDS are scanned.
     *
     * @param array $data Serialized entity data (backup['data'])
     * @return array<string, string> zipEntryPath => absoluteLocalPath
     */
    private function collectFileReferences(array $data): array
    {
        $refs = [];

        foreach (self::FILE_REFERENCE_FIELDS as $entityName => $field) {
            $entities = $data[$entityName] ?? [];
            foreach ($entities as $entityData) {
                $relativePath = $entityData[$field] ?? null;
                if ($relativePath === null || $relativePath === '') {
                    continue;
                }

                // Normalize: strip leading slash
                $relativePath = ltrim((string) $relativePath, '/');

                // Documents live below var/uploads (ProtectedUploads), logos and profile
                // pictures below public/uploads/<folder>/. Never a plain join: the stored value may
                // come from a restored backup ('../../.env.local' would be packed into this one, S19).
                $public = self::PUBLIC_UPLOAD_FOLDERS[$entityName] ?? null;
                $absPath = $public === null
                    ? (string) (new ProtectedUploads($this->projectDir))->resolve($relativePath)
                    : (string) (new StoredFilePath($this->projectDir))->publicUpload($relativePath, $public[0]);

                if ($absPath === '' || !file_exists($absPath) || !is_file($absPath)) {
                    continue;
                }

                // Derive a safe ZIP entry path based on entity type
                $zipEntry = match (true) {
                    $public !== null              => $public[1] . '/' . basename($absPath),
                    $entityName === 'Document'    => 'documents/' . basename($absPath),
                    default                       => 'document_versions/' . basename($absPath),
                };

                $refs[$zipEntry] = $absPath;
            }
        }

        $protected = new ProtectedUploads($this->projectDir);
        foreach (self::FILE_LIST_FIELDS as $entityName => [$field, $key, $area]) {
            foreach ($data[$entityName] ?? [] as $entityData) {
                foreach (is_array($entityData[$field] ?? null) ? $entityData[$field] : [] as $file) {
                    $name = is_array($file) ? (string) ($file[$key] ?? '') : '';
                    $absPath = $name === '' ? null : $protected->resolve($protected->storedPath($area, $name));
                    if ($absPath !== null) {
                        $refs[str_replace('-', '_', $area) . '/' . basename($absPath)] = $absPath;
                    }
                }
            }
        }

        return $refs;
    }

    /**
     * Filter file references to only those whose local file actually exists.
     *
     * @param array $fileRefs Raw file refs (may include non-existent paths)
     * @return array Filtered refs
     */
    private function filterExistingFiles(array $fileRefs): array
    {
        return array_filter($fileRefs, fn (string $absPath): bool => file_exists($absPath) && is_file($absPath));
    }

    /**
     * Sanitize a ZIP entry path to prevent path traversal.
     *
     * Returns null if the path is unsafe (contains .., absolute segments, etc.).
     */
    private function sanitizeZipEntryPath(string $path): ?string
    {
        // Normalize directory separators
        $path = str_replace('\\', '/', $path);

        // Reject absolute paths and traversal sequences
        if (str_starts_with($path, '/') || str_contains($path, '..') || str_contains($path, ':')) {
            return null;
        }

        // Allow only safe characters (alphanumeric, dash, underscore, dot, slash)
        if (!preg_match('#^[a-zA-Z0-9/_.\-]+$#', $path)) {
            return null;
        }

        return $path;
    }

    /**
     * Serialize entities to array
     */
    private function serializeEntities(array $entities): array
    {
        $data = [];

        foreach ($entities as $entity) {
            $serialized = [];
            $metadata = $this->entityManager->getClassMetadata($entity::class);

            // Serialize field mappings
            foreach ($metadata->getFieldNames() as $fieldName) {
                if (in_array($fieldName, self::EXCLUDED_FIELDS)) {
                    continue;
                }

                $value = $metadata->getFieldValue($entity, $fieldName);

                // Convert DateTime to ISO 8601 string
                if ($value instanceof DateTimeInterface) {
                    $value = $value->format('c');
                }

                // Collapse Doctrine enumType properties to their backing scalar so the
                // in-memory backup array matches the on-disk (JSON) shape. Without this
                // the returned array carries live BackedEnum objects while the file
                // carries scalars — RestoreEntityWriter coerces the scalar back.
                if ($value instanceof \BackedEnum) {
                    $value = $value->value;
                }

                $serialized[$fieldName] = $value;
            }

            // Serialize associations (store IDs only)
            foreach ($metadata->getAssociationNames() as $assocName) {
                if ($metadata->isSingleValuedAssociation($assocName)) {
                    $value = $metadata->getFieldValue($entity, $assocName);
                    if ($value !== null) {
                        $assocMetadata = $this->entityManager->getClassMetadata($value::class);
                        $serialized[$assocName . '_id'] = $assocMetadata->getIdentifierValues($value);
                    }
                } else {
                    // For collections, store array of IDs
                    $collection = $metadata->getFieldValue($entity, $assocName);
                    if ($collection !== null && count($collection) > 0) {
                        $ids = [];
                        foreach ($collection as $item) {
                            $assocMetadata = $this->entityManager->getClassMetadata($item::class);
                            $ids[] = $assocMetadata->getIdentifierValues($item);
                        }
                        $serialized[$assocName . '_ids'] = $ids;
                    }
                }
            }

            $data[] = $serialized;
        }

        return $data;
    }

    /**
     * Compress backup file using gzip (if ext-zlib is available)
     */
    private function compressBackupFile(string $filepath): void
    {
        // Check if zlib extension is available
        if (!extension_loaded('zlib')) {
            $this->logger->info('ext-zlib not available, skipping compression', ['file' => $filepath]);
            return;
        }

        $content = \App\Util\Stream::read($filepath);
        $compressed = gzencode($content, 9);

        if ($compressed === false) {
            $this->logger->warning('Failed to compress backup file', ['file' => $filepath]);
            return;
        }

        file_put_contents($filepath . '.gz', $compressed);
        unlink($filepath); // Remove uncompressed file
    }

    /**
     * Encrypt sensitive values in the serialised SystemSettings data.
     *
     * Only `value` fields whose corresponding `key` matches a known sensitive
     * pattern (secret, password, api_key, …) are replaced with an AES-256-GCM
     * envelope. All other rows are returned unchanged.
     *
     * @param array<int, array<string, mixed>> $rows Serialised SystemSettings rows.
     * @return array<int, array<string, mixed>> Rows with sensitive values encrypted.
     */
    private function encryptSystemSettingsValues(array $rows): array
    {
        if ($this->backupEncryption === null) {
            return $rows;
        }

        foreach ($rows as &$row) {
            $key   = (string) ($row['key'] ?? '');
            $value = $row['value'] ?? null;

            if ($key === '' || $value === null || !$this->backupEncryption->isSensitiveKey($key)) {
                continue;
            }

            // Encrypt the value (stringify non-string scalars first so the cipher input is predictable).
            $plaintext = is_string($value) ? $value : (string) json_encode($value);
            $row['value'] = $this->backupEncryption->encryptValue($plaintext);
        }
        unset($row);

        return $rows;
    }
}
