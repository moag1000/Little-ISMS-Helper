<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\Request;
use DateTimeInterface;
use ReflectionClass;
use Doctrine\Common\Collections\Collection;
use Exception;
use App\Entity\AuditLog;
use App\Entity\Risk;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;

class AuditLogger
{
    private const string ACTION_CREATE = 'create';
    private const string ACTION_UPDATE = 'update';
    private const string ACTION_DELETE = 'delete';
    private const string ACTION_VIEW = 'view';
    private const string ACTION_EXPORT = 'export';

    /** Request attribute set once this request wrote an audit-log entry. */
    public const string REQUEST_LOGGED_ATTRIBUTE = '_audit_logged';
    private const string ACTION_IMPORT = 'import';
    private const string ACTION_BULK = 'bulk';

    // Notification audit events
    public const string ACTION_NOTIFICATION_RULE_CREATED    = 'notification.rule.created';
    public const string ACTION_NOTIFICATION_RULE_UPDATED    = 'notification.rule.updated';
    public const string ACTION_NOTIFICATION_RULE_DELETED    = 'notification.rule.deleted';
    public const string ACTION_NOTIFICATION_RULE_ENABLED    = 'notification.rule.enabled';
    public const string ACTION_NOTIFICATION_RULE_DISABLED   = 'notification.rule.disabled';
    public const string ACTION_NOTIFICATION_CHANNEL_CREATED  = 'notification.channel.created';
    public const string ACTION_NOTIFICATION_CHANNEL_UPDATED  = 'notification.channel.updated';
    public const string ACTION_NOTIFICATION_CHANNEL_VERIFIED = 'notification.channel.verified';
    public const string ACTION_NOTIFICATION_DELIVERY_SUCCEEDED = 'notification.delivery.succeeded';
    public const string ACTION_NOTIFICATION_DELIVERY_FAILED    = 'notification.delivery.failed';
    public const string ACTION_NOTIFICATION_DELIVERY_RETRIED   = 'notification.delivery.retried';

    // SLA Deadline audit events
    public const string ACTION_SLA_DEADLINE_APPROACHING = 'notification.sla.deadline_approaching';
    public const string ACTION_SLA_DEADLINE_MISSED      = 'notification.sla.deadline_missed';

    // NIS-2 BSI-Portal registration audit events
    public const string ACTION_NIS2_REGISTRATION_EXPORTED = 'nis2.registration.exported';
    public const string ACTION_NIS2_REGISTRATION_UPDATED  = 'nis2.registration.updated';

    // DORA Register of Information audit events
    public const string ACTION_DORA_ROI_EXPORTED  = 'dora.roi.exported';
    public const string ACTION_DORA_ROI_SUBMITTED = 'dora.roi.submitted';

    // FTE-Tracking audit events
    public const string ACTION_FTE_METRIC_RECORDED     = 'fte.metric.recorded';     // low-priority telemetry
    public const string ACTION_FTE_CALIBRATION_CHANGED = 'fte.calibration.changed'; // high-priority admin action

    // SSO-specific audit events — used by SsoEventLogger
    public const string ACTION_SSO_LOGIN_SUCCESS       = 'sso.login.success';
    public const string ACTION_SSO_LOGIN_FAILURE       = 'sso.login.failure';
    public const string ACTION_SSO_JIT_PROVISIONED     = 'sso.jit.provisioned';
    public const string ACTION_SSO_ROLE_CHANGED        = 'sso.role.changed';
    public const string ACTION_SSO_CONFIG_CHANGED      = 'sso.config.changed';
    public const string ACTION_SSO_ENFORCEMENT_CHANGED = 'sso.enforcement.changed';
    public const string ACTION_SSO_ACCOUNT_LINKED      = 'sso.account.linked';
    public const string ACTION_SSO_ACCOUNT_UNLINKED    = 'sso.account.unlinked';

    // Risk-Incident cross-link audit events
    public const string ACTION_RISK_INCIDENT_LINKED                  = 'risk_incident.linked';
    public const string ACTION_RISK_INCIDENT_UNLINKED                = 'risk_incident.unlinked';
    public const string ACTION_RISK_REVIEW_SUGGESTED_FROM_INCIDENT   = 'risk_incident.review_suggested';

    // BSI-200-4 Übungs-Logbuch events
    public const string ACTION_BSI_2004_LOG_CREATED                  = 'bsi_2004_log.created';
    public const string ACTION_BSI_2004_LOG_SUBMITTED                = 'bsi_2004_log.submitted';
    public const string ACTION_BSI_2004_LOG_CONFIRMED                = 'bsi_2004_log.confirmed';
    public const string ACTION_BSI_2004_IMPROVEMENT_ACTION_OVERDUE   = 'bsi_2004_log.improvement_action_overdue';

    // Library Import/Export events
    public const string ACTION_LIBRARY_FRAMEWORK_IMPORTED       = 'library.framework.imported';
    public const string ACTION_LIBRARY_FRAMEWORK_EXPORTED_YAML  = 'library.framework.exported_yaml';
    public const string ACTION_LIBRARY_FRAMEWORK_EXPORTED_CSV   = 'library.framework.exported_csv';
    public const string ACTION_LIBRARY_MAPPING_IMPORTED         = 'library.mapping.imported';

    // DPIA sectoral template events
    public const string ACTION_DPIA_CREATED_FROM_TEMPLATE = 'dpia.created_from_template';

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly RequestStack $requestStack,
        private readonly Security $security,
        private readonly ?AuditLogIntegrityService $integrityService = null,
        private readonly ?\App\Service\TenantContext $tenantContext = null,
        private readonly ?\Psr\Log\LoggerInterface $logger = null,
    ) {
    }

    /** Tenant pinned by withTenant() for background runs (CLI / cron) that have no TenantContext. */
    private ?\App\Entity\Tenant $pinnedTenant = null;

    /**
     * Run $callback with every audit row written inside it stamped with $tenant.
     *
     * For console commands and cron jobs: TenantContext is empty there, so rows
     * would otherwise carry tenant = null and be invisible to the tenant's own
     * audit view. HTTP callers do not need this. Nesting restores the outer pin.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function withTenant(?\App\Entity\Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->pinnedTenant;
        $this->pinnedTenant = $tenant;
        try {
            return $callback();
        } finally {
            $this->pinnedTenant = $previous;
        }
    }

    /** Organisation of the record being logged — the fallback when neither pin nor context names one. */
    private ?\App\Entity\Tenant $recordTenant = null;

    /** > 0 while a caller writes the trail of the deletes it flushes itself (logBulk, own entry). */
    private int $callerLoggedDeletes = 0;

    /**
     * S29: the deletes flushed between begin and end are written to the trail by
     * the caller ({@see logBulk()} of bulk delete and retention, the reasoned
     * entry of a comment delete); the per-row delete entry the Doctrine audit
     * subscriber adds for every organisation's record is skipped meanwhile, so
     * the batch is not logged twice. Always pair with end in a finally.
     */
    public function beginCallerLoggedDeletes(): void
    {
        ++$this->callerLoggedDeletes;
    }

    public function endCallerLoggedDeletes(): void
    {
        $this->callerLoggedDeletes = max(0, $this->callerLoggedDeletes - 1);
    }

    /**
     * Runs $work (remove + flush) while the caller writes the trail of the deletes itself, so the Doctrine
     * subscriber stays silent and the entry the caller writes (with its domain snapshot) is the only one.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public function withDeletesLoggedByCaller(callable $work): mixed
    {
        $this->beginCallerLoggedDeletes();
        try {
            return $work();
        } finally {
            $this->endCallerLoggedDeletes();
        }
    }

    public function areDeletesLoggedByCaller(): bool
    {
        return $this->callerLoggedDeletes > 0;
    }

    /**
     * Run $callback with $record's organisation as fallback tenant for every row
     * written inside it. A pin (withTenant) and the request's TenantContext still
     * come first; in cron runs (refresh-fulfillments, purges, retention, reviews)
     * neither exists, and rows would otherwise carry tenant = null and vanish
     * from the organisation's own audit view. The Doctrine audit subscriber uses
     * it for every create / update / delete.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function aboutRecord(object $record, callable $callback): mixed
    {
        $previous = $this->recordTenant;
        $this->recordTenant = self::tenantOfRecord($record);
        try {
            return $callback();
        } finally {
            $this->recordTenant = $previous;
        }
    }

    public static function tenantOfRecord(object $record): ?\App\Entity\Tenant
    {
        if ($record instanceof \App\Entity\Tenant) {
            return $record;
        }
        if (!is_callable([$record, 'getTenant'])) {
            return null;
        }
        $tenant = $record->getTenant();

        return $tenant instanceof \App\Entity\Tenant ? $tenant : null;
    }

    /**
     * Log a create action
     */
    public function logCreate(string $entityType, ?int $entityId, array $newValues, ?string $description = null): void
    {
        $this->log(self::ACTION_CREATE, $entityType, $entityId, null, $newValues, $description);
    }

    /**
     * Log an update action
     */
    public function logUpdate(string $entityType, ?int $entityId, array $oldValues, array $newValues, ?string $description = null): void
    {
        // Only log if there are actual changes
        $changes = $this->getChanges($oldValues, $newValues);
        if (!empty($changes['old']) || !empty($changes['new'])) {
            $this->log(self::ACTION_UPDATE, $entityType, $entityId, $changes['old'], $changes['new'], $description);
        }
    }

    /**
     * Log a delete action
     */
    public function logDelete(string $entityType, ?int $entityId, array $oldValues, ?string $description = null): void
    {
        $this->log(self::ACTION_DELETE, $entityType, $entityId, $oldValues, null, $description);
    }

    /**
     * Log a view action (for sensitive data)
     */
    public function logView(string $entityType, ?int $entityId, ?string $description = null): void
    {
        $this->log(self::ACTION_VIEW, $entityType, $entityId, null, null, $description);
    }

    /**
     * Log an export action
     */
    public function logExport(string $entityType, ?int $entityId = null, ?string $description = null): void
    {
        $this->log(self::ACTION_EXPORT, $entityType, $entityId, null, null, $description);
    }

    /**
     * Log an import action
     */
    public function logImport(string $entityType, int $count, ?string $description = null): void
    {
        $this->log(self::ACTION_IMPORT, $entityType, null, null, ['count' => $count], $description);
    }

    /**
     * Log a bulk operation as a hybrid pattern: 1 batch-entry + N per-entity-entries.
     *
     * Required for ISO 27001 Clause 7.5.3 (Documented Information) — auditor must
     * be able to ask "show me history of Asset X" AND "show me the import event
     * with source-file-hash". Per-entity entries reference the batch_id so both
     * questions are answerable without external files.
     *
     * @param string $eventType   Specific event type (e.g. "bulk_import", "sso.jit.batch")
     * @param string $entityType  Entity-class short name (e.g. "Asset")
     * @param array  $batchData   Batch-level metadata: source_file_hash, file_name,
     *                            row_count_total, row_count_success, row_count_skipped,
     *                            row_count_error, dry_run_result_hash, mode (initial/delta/dry_run)
     * @param array  $perEntityData Array of per-entity rows: each row is
     *                              ['entity_id' => int|null, 'action' => 'create'|'update'|'delete',
     *                               'old_values' => array|null, 'new_values' => array|null]
     * @param string|null $description Optional human-readable description
     * @param bool        $strict      true: a row that cannot be written throws instead of
     *                                 being skipped silently — for callers that write the
     *                                 trail inside their own transaction and must roll back
     *                                 the change with it (BulkDeleteService)
     *
     * @return string The generated batch_id (UUIDv4) — referenced from per-entity entries
     */
    public function logBulk(
        string $eventType,
        string $entityType,
        array $batchData,
        array $perEntityData,
        ?string $description = null,
        bool $strict = false,
    ): string {
        $batchId = $this->generateBatchId();
        $batchEnvelope = array_merge($batchData, [
            'batch_id' => $batchId,
            'event_type' => $eventType,
            'per_entity_count' => count($perEntityData),
        ]);

        // 1 batch-entry: source-file provenance + aggregate counts
        $this->log(
            self::ACTION_BULK,
            $entityType,
            null,
            null,
            $batchEnvelope,
            $description ?? sprintf('Bulk %s: %d rows', $eventType, count($perEntityData)),
            strict: $strict,
        );

        // N per-entity-entries: each references batch_id for traceability
        foreach ($perEntityData as $row) {
            $action = $row['action'] ?? self::ACTION_CREATE;
            $entityId = $row['entity_id'] ?? null;
            $oldValues = $row['old_values'] ?? null;
            $newValues = isset($row['new_values'])
                ? array_merge($row['new_values'], ['_batch_id' => $batchId])
                : ['_batch_id' => $batchId];

            $this->log(
                $action,
                $entityType,
                $entityId,
                $oldValues,
                $newValues,
                sprintf('Bulk-row of batch %s', $batchId),
                strict: $strict,
            );
        }

        return $batchId;
    }

    /**
     * Generate a UUIDv4 for batch-id correlation.
     */
    private function generateBatchId(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /**
     * Log a custom action
     */
    public function logCustom(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $description = null,
        ?string $userName = null
    ): void {
        $this->log($action, $entityType, $entityId, $oldValues, $newValues, $description, $userName);
    }

    /**
     * Core logging method.
     *
     * Public so callers can log with an explicit domain-specific action
     * constant (e.g. ACTION_NOTIFICATION_RULE_CREATED) that the
     * logCreate()/logUpdate()/logDelete() convenience wrappers do not cover.
     */
    public function log(
        string $action,
        string $entityType,
        ?int $entityId,
        ?array $oldValues,
        ?array $newValues,
        ?string $description,
        ?string $userName = null,
        bool $strict = false,
    ): void {
        $request = $this->requestStack->getCurrentRequest();

        $auditLog = new AuditLog();
        $auditLog->setAction($action);
        $auditLog->setEntityType($entityType);
        $auditLog->setEntityId($entityId);
        $auditLog->setDescription($description);

        // Set user information (use provided userName or get from security context)
        $userName ??= $this->getCurrentUserName();
        $auditLog->setUserName($userName);

        // Symfony-BP audit #5: capture tenant at write time. Future user-rename
        // or re-tenancy cannot leak this row across boundaries. Falls back to
        // the acting user's tenant if the context is empty (e.g. system actions).
        $tenant = $this->pinnedTenant ?? $this->tenantContext?->getCurrentTenant() ?? $this->recordTenant;
        if ($tenant === null) {
            $user = $this->security->getUser();
            if ($user instanceof \App\Entity\User) {
                $tenant = $user->getTenant();
            }
        }
        $auditLog->setTenant($tenant);

        // Capture actor's highest role at time of action.
        $auditLog->setActorRole($this->getCurrentActorRole());

        // Set request information if available.
        //
        // ISB MINOR-1 note: when $action originates from a console command
        // (ReSignAuditLogCommand, ComplianceLoaderFixer CLI, LoaderFixer CLI,
        // ScheduledTasks etc.) the RequestStack is empty and ip_address /
        // user_agent stay NULL. This is intentional — a CLI run has no
        // network context — and is accepted by the ISB review. The actor
        // is still identifiable via user_name ("system" for CLI) plus
        // actor_role. For HTTP-triggered actions IP and UA are captured.
        if ($request instanceof Request) {
            $ip = $request->getClientIp();
            $userAgent = $request->headers->get('User-Agent');
            // Opt-in per organisation (default off): new entries only, old rows and the chain stay as signed.
            if ($tenant instanceof \App\Entity\Tenant && $tenant->isAuditMinimizeClientData()) {
                $ip = $ip !== null ? \Symfony\Component\HttpFoundation\IpUtils::anonymize($ip, 1, 10) : null;
                $userAgent = null;
            }
            $auditLog->setIpAddress($ip);
            $auditLog->setUserAgent($userAgent);
            // DownloadAuditSubscriber writes a generic entry only for requests
            // whose controller logged nothing itself.
            $request->attributes->set(self::REQUEST_LOGGED_ATTRIBUTE, true);
        }

        // Set values as JSON
        if ($oldValues !== null) {
            $auditLog->setOldValues(json_encode($this->sanitizeValues($oldValues, $entityType), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        if ($newValues !== null) {
            $auditLog->setNewValues(json_encode($this->sanitizeValues($newValues, $entityType), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        // Inside batched(): the row is complete, it is written with its siblings (S50).
        if ($this->batch !== null && !$strict) {
            $this->batch[] = $auditLog;

            return;
        }

        // Persist and flush the audit log immediately
        // This is necessary because we're in a Doctrine event listener (postPersist, postUpdate, etc.)
        // which runs AFTER the main flush(). Without this flush(), the audit log would never be saved.
        // AUD-02: signed under a chain lock together with the insert (S46), a no-op without hmac secret.

        // EM may be closed after a prior persistence error (e.g. constraint
        // violation in an isolated mark-all loop iteration). Persisting on a
        // closed EM throws EntityManagerClosed. Skip silently if so — the
        // audit log is best-effort in this recovery context.
        if (!$this->entityManager->isOpen()) {
            if ($strict) {
                throw new \App\Exception\Io\IoException('Audit log cannot be written: the EntityManager is closed.');
            }

            return;
        }

        // After a DDL migration that implicitly commits in MySQL, the
        // connection's SAVEPOINT context is gone. flush() then throws
        // "SAVEPOINT DOCTRINE_N does not exist". Audit log is best-effort
        // here — swallow rather than crash the operator UI.
        try {
            $write = function () use ($auditLog): void {
                $this->entityManager->persist($auditLog);
                $this->entityManager->flush();
                // Written rows are append-only (signed): keeping them managed only lets
                // a later flush trip over their organisation once it is deleted.
                $this->entityManager->detach($auditLog);
            };
            if ($this->integrityService !== null) {
                $this->integrityService->writeSigned($auditLog, $write);
            } else {
                $write();
            }
        } catch (\Throwable $e) {
            // Strict callers (bulk delete inside its transaction) must abort
            // and roll back: the trail is part of the change.
            if ($strict) {
                throw $e;
            }
            // A row that failed to flush must not stay scheduled: the next
            // flush of the caller would fail on it again.
            if ($this->entityManager->isOpen() && $this->entityManager->contains($auditLog)) {
                $this->entityManager->detach($auditLog);
            }
            // Skip — the audit log misses this row but the calling operation
            // (mark-all-phantom-diff, etc.) must not abort. Logged, because a
            // failed flush closes the EntityManager and the caller's next
            // write then fails with an unrelated "EntityManager is closed".
            $this->logger?->warning('Audit log row not written', [
                'action' => $action,
                'entity_type' => $entityType,
                'error' => $e::class . ': ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Rows of the running {@see batched()} call, null outside of one.
     *
     * @var list<AuditLog>|null
     */
    private ?array $batch = null;

    /**
     * Runs $work and writes every non-strict row it logs together after it: one transaction, one chain lock, one
     * flush (S50). Callers that log rows for many records at once (the Doctrine subscriber after a flush that
     * created hundreds of audited rows) otherwise flush once per row, each flush scanning the whole unit of work.
     * A strict row is still written at once, inside the caller's transaction.
     */
    public function batched(callable $work): void
    {
        if ($this->batch !== null) {
            $work();

            return;
        }
        $this->batch = [];
        try {
            $work();
        } finally {
            $rows = $this->batch;
            $this->batch = null;
            $this->writeRows($rows);
        }
    }

    /** @param list<AuditLog> $rows */
    private function writeRows(array $rows): void
    {
        if ($rows === [] || !$this->entityManager->isOpen()) {
            return;
        }
        try {
            $write = function () use ($rows): void {
                foreach ($rows as $row) {
                    $this->entityManager->persist($row);
                }
                $this->entityManager->flush();
                foreach ($rows as $row) {
                    $this->entityManager->detach($row);
                }
            };
            if ($this->integrityService !== null) {
                $this->integrityService->writeSignedBatch($rows, $write);
            } else {
                $write();
            }
        } catch (\Throwable $e) {
            foreach ($rows as $row) {
                if ($this->entityManager->isOpen() && $this->entityManager->contains($row)) {
                    $this->entityManager->detach($row);
                }
            }
            $this->logger?->warning('Audit log rows not written', [
                'rows' => count($rows),
                'error' => $e::class . ': ' . $e->getMessage(),
            ]);
        }
    }

    /**
     * Get the current user name from the security context
     */
    private function getCurrentUserName(): string
    {
        $user = $this->security->getUser();

        if ($user instanceof User) {
            return $user->getEmail();
        }

        // For CLI operations (e.g., setup commands, migrations) or unauthenticated requests
        return 'system';
    }

    /**
     * Highest-priority RBAC role held by the current user.
     * Used as the actor_role column in AuditLog.
     * Returns null for system / CLI / unauthenticated contexts.
     */
    private function getCurrentActorRole(): ?string
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }
        $roles = $user->getRoles();
        foreach (['ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_MANAGER', 'ROLE_AUDITOR', 'ROLE_USER'] as $candidate) {
            if (in_array($candidate, $roles, true)) {
                return $candidate;
            }
        }
        return $roles[0] ?? null;
    }

    /**
     * Compare old and new values and return only the changes
     */
    private function getChanges(array $oldValues, array $newValues): array
    {
        $changedOld = [];
        $changedNew = [];

        foreach ($newValues as $key => $newValue) {
            $oldValue = $oldValues[$key] ?? null;

            // Convert objects to strings for comparison
            if ($oldValue instanceof DateTimeInterface) {
                $oldValue = $oldValue->format('Y-m-d H:i:s');
            }
            if ($newValue instanceof DateTimeInterface) {
                $newValue = $newValue->format('Y-m-d H:i:s');
            }

            // Only include if values are different
            if ($oldValue !== $newValue) {
                $changedOld[$key] = $oldValue;
                $changedNew[$key] = $newValue;
            }
        }

        return [
            'old' => $changedOld,
            'new' => $changedNew
        ];
    }

    /**
     * Entities whose change-payload routinely carries personal data (incl.
     * special-category data). For these, value content of PII-bearing fields is
     * redacted before it is written into the HMAC-chained, long-retained audit
     * log — the WHICH-field-changed information (the key) is kept so Art. 5(2)
     * accountability survives, but the actual personal data does not leak into
     * immutable storage. Art. 5(1)(c)/(f) GDPR (data minimisation + integrity).
     */
    private const array PII_ENTITIES = [
        'DataBreach',
        'ProcessingActivity',
        'DataSubjectRequest',
        'Consent',
        'Person',
        'DataProtectionImpactAssessment',
        'User',
        'TrainingParticipation',
    ];

    /**
     * Field-name fragments (case-insensitive substring) that indicate a value
     * holds personal data. Only applied within PII_ENTITIES — structural keys
     * (status, dates, ids, risk levels, booleans, counts) do not match and stay
     * readable for audit context.
     */
    private const array PII_KEY_FRAGMENTS = [
        'name', 'email', 'mail', 'phone', 'tel', 'mobile', 'fax',
        'address', 'street', 'city', 'postal', 'zip', 'country',
        'description', 'detail', 'note', 'comment', 'content', 'subject',
        'reason', 'feedback', 'advice', 'consequence', 'measure',
        'datacategor', 'datasubject', 'affected', 'identifier', 'ipaddress',
        'firstname', 'lastname', 'fullname', 'birth', 'ssn', 'tax',
    ];

    /**
     * Sanitize values for storage (remove sensitive data, convert objects, etc.)
     */
    private function sanitizeValues(array $values, ?string $entityType = null): array
    {
        $sanitized = [];
        $redactPii = $entityType !== null
            && in_array($this->getShortEntityName($entityType), self::PII_ENTITIES, true);
        // S46 (AL-19): a record marked #[PersonalDataResource] with a field list loses exactly these fields' values.
        $markedFields = $entityType !== null ? $this->markedPersonalFields($entityType) : [];

        foreach ($values as $key => $value) {
            // Secrets by name, at every depth (S46, AL-18): never their value in the log.
            if (self::isSecretKey((string) $key)) {
                $sanitized[$key] = '***';
                continue;
            }

            if ($markedFields !== [] && in_array((string) $key, $markedFields, true)) {
                $sanitized[$key] = '[pii-redacted]';
                continue;
            }

            // Redact personal-data field VALUES for PII entities, keep the key.
            if ($redactPii && $this->isPiiKey((string) $key)) {
                $sanitized[$key] = '[pii-redacted]';
                continue;
            }

            // Convert DateTime objects
            if ($value instanceof DateTimeInterface) {
                $sanitized[$key] = $value->format('Y-m-d H:i:s');
                continue;
            }

            // A related record is named, never copied into the entry (its fields are its own audit trail, and a
            // removed row behind a lazy proxy must not fail the write).
            if (is_object($value) && (str_starts_with($value::class, 'App\\Entity\\') || str_contains($value::class, '__CG__\\App\\Entity\\'))) {
                $short = substr($value::class, (int) strrpos($value::class, '\\') + 1);
                try {
                    $id = is_callable([$value, 'getId']) ? $value->getId() : null;
                } catch (\Throwable) {
                    $id = null;
                }
                $sanitized[$key] = $short . ($id !== null ? '#' . (is_scalar($id) ? $id : '?') : '');
                continue;
            }

            // Convert arrays and objects to JSON
            if (is_array($value) || is_object($value)) {
                $sanitized[$key] = json_encode(self::maskSecretsDeep($value));
                continue;
            }

            // Truncate very long strings. mb_strcut keeps the 1000-byte budget but never
            // splits a multibyte character — substr() did, and the broken UTF-8 made
            // json_encode() return false (TypeError on setNewValues).
            if (is_string($value) && strlen($value) > 1000) {
                $sanitized[$key] = mb_strcut($value, 0, 1000, 'UTF-8') . '... (truncated)';
                continue;
            }

            $sanitized[$key] = $value;
        }

        return $sanitized;
    }

    /**
     * Fields named by `#[PersonalDataResource(fields: [...])]` on the entity class (contact data of suppliers,
     * interested parties, participants of trainings …): their values never reach the audit log.
     *
     * @return list<string>
     */
    private function markedPersonalFields(string $entityType): array
    {
        $class = str_contains($entityType, '\\') ? $entityType : 'App\\Entity\\' . $entityType;
        if (!class_exists($class)) {
            return [];
        }
        $attributes = (new \ReflectionClass($class))->getAttributes(\App\Attribute\PersonalDataResource::class);

        return $attributes === [] ? [] : $attributes[0]->newInstance()->fields;
    }

    /** Field names whose value is a secret or credential (password, token, API key, signature, encrypted blob, …). */
    private const string SECRET_KEY_PATTERN = '/pass(word|wd)?|secret|token|api_?key|private_?key|credential|authorization|signature|dsn|cookie|encrypted|webhook/i';

    /** Nested structures keep their shape; only values under a secret-looking key become '***'. */
    private static function maskSecretsDeep(mixed $value): mixed
    {
        if (is_object($value)) {
            try {
                $value = json_decode((string) json_encode($value), true);
            } catch (\Throwable) { // @phpstan-ignore catch.neverThrown (json_encode loads a lazy Doctrine proxy, which throws)
                // A relation whose row is gone (removed by plain SQL meanwhile): the entry says so, the flush goes on.
                return '[unavailable]';
            }
        }
        if (!is_array($value)) {
            return $value;
        }
        $masked = [];
        foreach ($value as $key => $item) {
            $masked[$key] = self::isSecretKey((string) $key) ? '***' : self::maskSecretsDeep($item);
        }

        return $masked;
    }

    public static function isSecretKey(string $key): bool
    {
        return preg_match(self::SECRET_KEY_PATTERN, $key) === 1;
    }

    /**
     * Normalise an entity-type string (FQCN or already-short) to its short name.
     * Callers pass either Foo::class or "Foo" inconsistently.
     */
    private function getShortEntityName(string $entityType): string
    {
        $pos = strrpos($entityType, '\\');
        return $pos === false ? $entityType : substr($entityType, $pos + 1);
    }

    /**
     * True when a field key indicates a personal-data value (PII entities only).
     */
    private function isPiiKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::PII_KEY_FRAGMENTS as $fragment) {
            if (str_contains($lower, $fragment)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get entity type name from entity object
     */
    public function getEntityTypeName(object $entity): string
    {
        $className = $entity::class;
        return substr($className, strrpos($className, '\\') + 1);
    }

    /**
     * Extract values from an entity for logging
     */
    public function extractEntityValues(object $entity): array
    {
        $values = [];
        $reflectionClass = new ReflectionClass($entity);

        foreach ($reflectionClass->getProperties() as $reflectionProperty) {
            $name = $reflectionProperty->getName();

            // Skip certain properties
            if (in_array($name, ['risks', '__initializer__', '__cloner__', '__isInitialized__'])) {
                continue;
            }

            try {
                $value = $reflectionProperty->getValue($entity);

                // Skip collections and complex objects
                if ($value instanceof Collection) {
                    continue;
                }

                $values[$name] = $value;
            } catch (Exception) {
                // Skip properties that can't be accessed
                continue;
            }
        }

        return $values;
    }

    /**
     * Log risk acceptance (automatic)
     * Priority 2.1 - Risk Acceptance Workflow
     */
    public function logRiskAcceptance(Risk $risk, User $user, string $reason): void
    {
        $this->logCustom(
            action: 'risk_acceptance',
            entityType: 'Risk',
            entityId: $risk->getId(),
            newValues: [
                'risk_title' => $risk->getTitle(),
                'risk_score' => $risk->getResidualRiskLevel(),
                'accepted_by' => $user->getFullName(),
                'reason' => $reason,
            ],
            description: sprintf(
                'Risk "%s" (ID: %d) accepted: %s',
                $risk->getTitle(),
                $risk->getId(),
                $reason
            ),
            userName: $user->getEmail()
        );
    }

    /**
     * Log risk acceptance request
     */
    public function logRiskAcceptanceRequested(Risk $risk, User $requester, User $approver, string $approvalLevel): void
    {
        $this->logCustom(
            action: 'risk_acceptance_requested',
            entityType: 'Risk',
            entityId: $risk->getId(),
            newValues: [
                'risk_title' => $risk->getTitle(),
                'risk_score' => $risk->getResidualRiskLevel(),
                'requester' => $requester->getFullName(),
                'approver' => $approver->getFullName(),
                'approval_level' => $approvalLevel,
            ],
            description: sprintf(
                'Risk "%s" (ID: %d) acceptance requested by %s, requires %s approval from %s',
                $risk->getTitle(),
                $risk->getId(),
                $requester->getFullName(),
                $approvalLevel,
                $approver->getFullName()
            ),
            userName: $requester->getEmail()
        );
    }

    /**
     * Log risk acceptance approval
     */
    public function logRiskAcceptanceApproved(Risk $risk, User $user, string $comments): void
    {
        $this->logCustom(
            action: 'risk_acceptance_approved',
            entityType: 'Risk',
            entityId: $risk->getId(),
            newValues: [
                'risk_title' => $risk->getTitle(),
                'risk_score' => $risk->getResidualRiskLevel(),
                'approved_by' => $user->getFullName(),
                'comments' => $comments,
            ],
            description: sprintf(
                'Risk "%s" (ID: %d) acceptance approved by %s',
                $risk->getTitle(),
                $risk->getId(),
                $user->getFullName()
            ),
            userName: $user->getEmail()
        );
    }

    /**
     * Log risk acceptance rejection
     */
    public function logRiskAcceptanceRejected(Risk $risk, User $user, string $reason): void
    {
        $this->logCustom(
            action: 'risk_acceptance_rejected',
            entityType: 'Risk',
            entityId: $risk->getId(),
            newValues: [
                'risk_title' => $risk->getTitle(),
                'risk_score' => $risk->getResidualRiskLevel(),
                'rejected_by' => $user->getFullName(),
                'reason' => $reason,
            ],
            description: sprintf(
                'Risk "%s" (ID: %d) acceptance rejected by %s: %s',
                $risk->getTitle(),
                $risk->getId(),
                $user->getFullName(),
                $reason
            ),
            userName: $user->getEmail()
        );
    }
}
