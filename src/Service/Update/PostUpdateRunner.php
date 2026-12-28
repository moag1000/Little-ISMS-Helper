<?php

declare(strict_types=1);

namespace App\Service\Update;

use App\Repository\SystemSettingsRepository;
use App\Service\AuditLogger;
use App\Service\Backup\BackupVersionInfo;
use App\Service\SchemaMaintenanceService;
use App\Service\SchemaSnapshotService;
use App\Service\Compliance\CatalogueRefreshes;
use App\Service\Compliance\DerivedMappingLibraryRefresh;
use App\Service\Compliance\Iso22301RequirementCatalogueRefresh;
use App\Service\Compliance\KritisRequirementCatalogueRefresh;
use App\Service\Compliance\Nis2Iso27001MappingRefresh;
use App\Service\PolicyWizard\KritisTemplateCatalogueSync;
use App\Service\Setup\InstallationDefaults;
use App\Service\Setup\SystemRoleSync;
use App\Service\Tenant\TenantDefaults;
use App\Service\TenantContext;
use App\Service\Upload\ProtectedUploads;
use App\Workflow\Mirror\RegulatoryWorkflowMirror;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs the update-based Quick-Fix steps by itself after a deploy brought new code.
 *
 * "New code" = the fingerprint (application version, newest migration, regulatory workflow YAML)
 * differs from the one stored by the last successful run. Steps, all idempotent:
 *
 *  1. pending Doctrine migrations (with snapshot) + non-destructive schema reconcile —
 *     destructive drift stays a manual Quick-Fix decision,
 *  2. regulatory workflow definitions aligned with their YAML (what "Workflow-Definitionen abgleichen" does),
 *  3. uploads that still lie in public/uploads moved to var/uploads,
 *  4. default rows (supplier criticality, incident SLA) for organisations that lack them
 *     (new organisations get them at creation; no page seeds them on a GET any more),
 *  5. legal anchors of the seeded KRITIS sector templates ({@see KritisTemplateCatalogueSync}),
 *  6. templates and system roles an installation made by the setup wizard never got ({@see InstallationDefaults}),
 *  6a. missing system permissions and roles (Leitung, ISB, BCM officer …) with their permission sets ({@see SystemRoleSync}),
 *  7. KRITIS requirement catalogue, only where the framework is loaded ({@see KritisRequirementCatalogueRefresh}).
 *  8. ISO 22301 requirement catalogue, only where the framework is loaded ({@see Iso22301RequirementCatalogueRefresh}).
 *  9. derived mapping libraries re-read, so the central review reaches existing rows ({@see DerivedMappingLibraryRefresh}).
 * 10. elementary threats of BSI 200-3 (G 0.1 to G 0.47) loaded or aligned ({@see ElementaryThreatCatalogueRefresh}).
 * 11. BSI Grundschutz++ catalogue and official mappings, only where the framework is loaded; runs before step 9
 *     ({@see GsppRequirementCatalogueRefresh}), so the derived mappings find the current numbering.
 * 12. seeded NIS2 ↔ ISO 27001 mappings: missing (corrected) rows added, only where they were seeded before
 *     ({@see Nis2Iso27001MappingRefresh}).
 *
 * Triggers (no request parameter chooses anything): the scheduler command `app:update:run` and
 * {@see \App\EventSubscriber\PostUpdateSubscriber} (after the response, for hosts without a worker).
 * This is the explicit system path beside S33 (`QuickFixGuard::mayRunPrivileged()` gates the
 * operator's buttons; nobody can trigger more than "bring the instance in line with its own code").
 * The request trigger waits until the code has been quiet for ten minutes and can be switched off for hosts whose
 * rollout script runs `app:update:run` itself (env `POST_UPDATE_ON_REQUEST=0`, docs/deployment/DEPLOYMENT_PLESK.md).
 * A failure is stored, audit-logged and shown on the Quick-Fix page; it is not retried by itself (same fingerprint = not due),
 * the operator fixes the cause and presses "Erneut ausführen" (or ships the next version).
 * Switch off: Admin > Quick-Fix settings, `auto_update`.
 *
 * @phpstan-import-type State from PostUpdateState
 */
class PostUpdateRunner
{
    public const SETTING_CATEGORY = 'quick_fix';
    public const SETTING_KEY = 'auto_update';

    public function __construct(
        private readonly PostUpdateState $state,
        private readonly SchemaMaintenanceService $maintenance,
        private readonly SchemaSnapshotService $snapshots,
        private readonly RegulatoryWorkflowMirror $workflows,
        private readonly ProtectedUploads $uploads,
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
        private readonly SystemSettingsRepository $settings,
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        private readonly TenantDefaults $defaults,
        private readonly KritisTemplateCatalogueSync $kritisTemplates,
        private readonly CatalogueRefreshes $catalogues,
        private readonly InstallationDefaults $installationDefaults,
        private readonly SystemRoleSync $systemRoles,
    ) {
    }

    public function isEnabled(): bool
    {
        try {
            return (bool) $this->settings->getSetting(self::SETTING_CATEGORY, self::SETTING_KEY, true);
        } catch (\Throwable $e) {
            // Settings table may be the thing that is behind: default is on.
            $this->logger->warning('Post-update setting unavailable: {msg}', ['msg' => $e->getMessage()]);
            return true;
        }
    }

    /** Which code is deployed: version + newest migration + regulatory workflow YAML. */
    public function fingerprint(): string
    {
        $migrations = glob($this->projectDir . '/migrations/Version*.php') ?: [];
        sort($migrations);
        $yaml = glob($this->projectDir . '/config/workflows/regulatory/*.yaml') ?: [];
        sort($yaml);
        $yamlHash = sha1(implode('|', array_map(static fn (string $f): string => basename($f) . sha1_file($f), $yaml)));

        return sha1(implode('|', [
            BackupVersionInfo::application($this->projectDir),
            $migrations === [] ? '-' : basename((string) end($migrations)),
            count($migrations),
            $yamlHash,
        ]));
    }

    /** Three file stats: cheap enough for every request; a change means "compute the fingerprint". */
    public function statSignature(): string
    {
        $parts = [];
        foreach (['/composer.json', '/composer.lock', '/migrations', '/config/workflows/regulatory'] as $rel) {
            $parts[] = (string) @filemtime($this->projectDir . $rel);
        }

        return implode('.', $parts);
    }

    /**
     * True while the deployed code is still being changed: a file a rollout writes (checkout, composer, migrations)
     * is younger than $seconds. A rollout with its own script is not stopped by the web trigger, so a request in the
     * middle of it must not start migrating with a mix of old and new code ({@see \App\EventSubscriber\PostUpdateSubscriber}).
     */
    public function codeChangedWithin(int $seconds): bool
    {
        $paths = [
            '/composer.json', '/composer.lock', '/vendor/composer/installed.json', '/migrations', '/config/workflows/regulatory',
        ];
        foreach (glob($this->projectDir . '/migrations/Version*.php') ?: [] as $migration) {
            $paths[] = '/migrations/' . basename($migration);
        }
        $now = time();
        foreach ($paths as $rel) {
            $mtime = @filemtime($this->projectDir . $rel);
            if ($mtime !== false && $now - $mtime < $seconds) {
                return true;
            }
        }

        return false;
    }

    /** True when the deployed code is newer than what the last run took care of. */
    public function isDue(): bool
    {
        if (!$this->isEnabled() || !$this->setupComplete()) {
            return false;
        }
        $last = $this->state->read();
        if ($last !== null && $last['stat'] === $this->statSignature()) {
            return false;
        }
        if ($last === null) {
            return true;
        }
        if ($last['fingerprint'] === $this->fingerprint()) {
            // Only file times moved (re-upload, touch): remember them, nothing to do.
            if ($last['status'] !== 'running') {
                $last['stat'] = $this->statSignature();
                $this->state->write($last);
            }

            return false;
        }

        return true;
    }

    /**
     * @return array{ran: bool, status: string}
     */
    public function run(string $trigger, bool $force = false): array
    {
        if (!$force && !$this->isDue()) {
            return ['ran' => false, 'status' => 'not_due'];
        }
        $last = $this->state->read();

        $lockDir = $this->projectDir . '/var';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }
        $lock = @fopen($lockDir . '/post-update.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            return ['ran' => false, 'status' => 'locked'];
        }

        try {
            return ['ran' => true, 'status' => $this->execute($trigger, $last)];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /** @param State|null $last */
    private function execute(string $trigger, ?array $last): string
    {
        @set_time_limit(0);
        $fingerprint = $this->fingerprint();
        $version = BackupVersionInfo::application($this->projectDir);
        /** @var State $state */
        $state = [
            'fingerprint' => $fingerprint,
            'stat' => $this->statSignature(),
            'status' => 'running',
            'version' => $version,
            'previous_version' => $last['version'] ?? null,
            'started_at' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'finished_at' => null,
            'trigger' => $trigger,
            'steps' => [],
            'error' => null,
        ];
        $this->state->write($state);

        $this->tenantContext->runWithoutOrganisation(function () use (&$state): void {
            $this->step($state, 'migrations', $this->migrations(...));
            if ($state['steps'][0]['status'] !== 'failed') {
                $this->step($state, 'workflows', $this->workflowDefinitions(...));
                $this->step($state, 'uploads', $this->protectUploads(...));
                $this->step($state, 'defaults', $this->tenantDefaults(...));
                $this->step($state, 'installation_defaults', $this->installationDefaults(...));
                $this->step($state, 'system_roles', $this->systemRoles(...));
                $this->step($state, 'policy_templates', $this->policyTemplates(...));
                $this->step($state, 'kritis_catalogue', $this->kritisCatalogue(...));
                $this->step($state, 'iso22301_catalogue', $this->iso22301Catalogue(...));
                $this->step($state, 'gspp_catalogue', $this->gsppCatalogue(...));
                $this->step($state, 'derived_mappings', $this->derivedMappings(...));
                $this->step($state, 'elementary_threats', $this->elementaryThreats(...));
                $this->step($state, 'nis2_mappings', $this->nis2Mappings(...));
            }
        });

        $failed = array_values(array_filter($state['steps'], static fn (array $s): bool => $s['status'] === 'failed'));
        $state['status'] = $failed === [] ? 'ok' : 'failed';
        $state['error'] = $failed === [] ? null : $failed[0]['message'];
        $state['finished_at'] = (new \DateTimeImmutable())->format(\DATE_ATOM);
        $this->state->write($state);

        try {
            $this->auditLogger->logCustom(
                $state['status'] === 'ok' ? 'system.auto_update.completed' : 'system.auto_update.failed',
                'System',
                null,
                ['version' => $state['previous_version']],
                ['version' => $version, 'trigger' => $trigger, 'steps' => $state['steps']],
                sprintf('Automatic post-update run %s (%s)', $state['status'], $version),
                'system',
            );
        } catch (\Throwable $e) {
            $this->logger->error('Post-update audit entry failed', ['exception' => $e]);
        }

        return $state['status'];
    }

    /**
     * @param State $state
     * @param callable(): array{0: 'ok'|'skipped', 1: string} $work [status ok|skipped, message]; throws on failure
     */
    private function step(array &$state, string $name, callable $work): void
    {
        try {
            [$status, $message] = $work();
        } catch (\Throwable $e) {
            $this->logger->error('Post-update step failed', ['step' => $name, 'exception' => $e]);
            [$status, $message] = ['failed', $e->getMessage()];
        }
        $state['steps'][] = ['name' => $name, 'status' => $status, 'message' => $message];
        $this->state->write($state);
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function migrations(): array
    {
        $pending = (int) $this->maintenance->getMaintenanceStatus()['migration_status']['pending'];
        if ($pending === 0) {
            return ['skipped', 'no pending migrations'];
        }
        $this->snapshots->snapshot('auto-update');
        $result = $this->maintenance->executePendingMigrations('auto-update');
        if (!($result['success'] ?? false)) {
            $diagnosis = $result['diagnosis'] ?? null;

            // @intentional-assertion: the failed step is recorded in the state file and the audit log
            throw new \RuntimeException(is_array($diagnosis) && ($diagnosis['category'] ?? 'unknown') !== 'unknown'
                ? sprintf('[%s] %s', $diagnosis['category'], $diagnosis['message'] ?? '')
                : (string) ($result['error'] ?? 'migration failed'));
        }
        $message = sprintf('%d migration(s) applied', (int) ($result['executed'] ?? 0));

        // Non-destructive drift only; destructive statements wait for the operator.
        $status = $this->maintenance->getMaintenanceStatus();
        if ($status['schema_drift']['count'] > 0 && $status['schema_drift']['destructive'] === []) {
            $reconcile = $this->maintenance->reconcileSchema('auto-update');
            if ($reconcile['success']) {
                $message .= sprintf(', %d schema statement(s) reconciled', $reconcile['executed']);
            }
        }

        return ['ok', $message];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function workflowDefinitions(): array
    {
        $result = $this->workflows->sync();

        return ['ok', sprintf('%d created, %d updated', $result['created'], $result['updated'])];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function protectUploads(): array
    {
        $result = $this->uploads->moveLegacyFiles();
        if ($result['failed'] > 0) {
            // @intentional-assertion: the failed step is recorded in the state file and the audit log
            throw new \RuntimeException(sprintf('%d upload file(s) could not be moved', $result['failed']));
        }

        return ['ok', sprintf('%d moved, %d already present', $result['moved'], $result['kept'])];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function tenantDefaults(): array
    {
        $created = $this->defaults->seedAll();

        return $created === 0 ? ['skipped', 'all organisations have their default rows'] : ['ok', sprintf('%d default row(s) created', $created)];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function installationDefaults(): array
    {
        $written = $this->installationDefaults->seedMissingCatalogues();

        return $written === 0 ? ['skipped', 'templates and system roles are present'] : ['ok', sprintf('%d missing default row(s) added', $written)];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function systemRoles(): array
    {
        $done = $this->systemRoles->syncMissing();

        return $done === ['permissions' => 0, 'roles' => 0, 'links' => 0]
            ? ['skipped', 'system roles and permissions are present']
            : ['ok', sprintf('%d permission(s), %d role(s), %d assignment(s) added', $done['permissions'], $done['roles'], $done['links'])];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function policyTemplates(): array
    {
        $changed = $this->kritisTemplates->sync();

        return $changed === 0 ? ['skipped', 'KRITIS templates are up to date'] : ['ok', sprintf('%d KRITIS template(s) aligned', $changed)];
    }

    private function setupComplete(): bool
    {
        return is_file($this->projectDir . '/var/setup_complete.lock')
            || is_file($this->projectDir . '/config/setup_complete.lock');
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function kritisCatalogue(): array
    {
        return $this->catalogues->kritis->refresh()
            ? ['ok', 'KRITIS requirement catalogue refreshed']
            : ['skipped', 'KRITIS framework not loaded'];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function iso22301Catalogue(): array
    {
        return $this->catalogues->iso22301->refresh()
            ? ['ok', 'ISO 22301 requirement catalogue refreshed']
            : ['skipped', 'ISO 22301 framework not loaded'];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function gsppCatalogue(): array
    {
        $read = $this->catalogues->gspp->refresh();

        return $read >= 0
            ? ['ok', 'BSI Grundschutz++ catalogue refreshed, ' . $read . ' official mapping libraries re-read']
            : ['skipped', 'BSI Grundschutz++ framework not loaded'];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function derivedMappings(): array
    {
        $read = $this->catalogues->derivedMappings->refresh();

        return $read > 0 ? ['ok', $read . ' derived mapping libraries re-read'] : ['skipped', 'no derived mapping library loadable'];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function elementaryThreats(): array
    {
        $written = $this->catalogues->elementaryThreats->refresh();

        return $written > 0 ? ['ok', $written . ' elementary threats (BSI 200-3) aligned'] : ['skipped', 'elementary threats already up to date'];
    }

    /** @return array{0: 'ok'|'skipped', 1: string} */
    protected function nis2Mappings(): array
    {
        $added = $this->catalogues->nis2Mappings->refresh();

        return $added > 0 ? ['ok', $added . ' NIS2 ↔ ISO 27001 mappings added'] : ['skipped', 'NIS2 ↔ ISO 27001 mappings not seeded or up to date'];
    }
}
