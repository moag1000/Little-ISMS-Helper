<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\SystemSettingsRepository;
use App\Service\Audit\AuditChainMonitor;
use App\Service\AuditLogger;
use App\Service\AuditLogIntegrityService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * AUD-02: Verifies audit-log HMAC chain for tampering/deletion.
 * Return code 0 on success, 1 on any integrity violation.
 */
#[AsCommand(
    name: 'app:audit-log:verify',
    description: 'Verify HMAC chain of audit_log (AUD-02)'
)]
class AuditLogVerifyCommand
{
    public function __construct(
        private readonly AuditLogIntegrityService $integrityService,
        private readonly AuditChainMonitor $monitor,
        private readonly AuditLogger $auditLogger,
        private readonly SystemSettingsRepository $settings,
    ) {
    }

    public function __invoke(SymfonyStyle $symfonyStyle): int
    {
        $symfonyStyle->title('Audit-Log Integrity Verification (AUD-02)');

        if (!$this->integrityService->isEnabled()) {
            $symfonyStyle->warning('APP_AUDIT_HMAC_KEY is not set — signing is disabled.');
            $this->monitor->run();

            return Command::FAILURE;
        }

        $wasBroken = $this->wasBroken();
        // Every chain: one per organisation plus the instance chain; the result is kept for the banner (S46).
        $status = $this->monitor->run();
        $broken = $status['chains'];

        if ($broken === []) {
            $symfonyStyle->success(sprintf('Audit-log chain intact — %d rows checked, no tampering detected.', $status['checked']));

            return Command::SUCCESS;
        }

        $rows = [];
        foreach ($broken as $chainId => $chain) {
            $rows[] = [$chainId === 0 ? 'instance' : 'organisation ' . $chainId, $chain['issues'], implode(' ', $chain['sample'])];
        }
        $symfonyStyle->error(sprintf('Integrity violations in %d chain(s)', count($broken)));
        $symfonyStyle->table(['Chain', 'Violations', 'First entries'], $rows);
        if (!$wasBroken) {
            // The first night the break is seen: leave a trace in the log itself, once.
            $this->auditLogger->logCustom(
                action: 'audit_log_chain_broken',
                entityType: 'AuditLog',
                entityId: null,
                newValues: ['chains' => array_map(static fn (array $c): int => $c['issues'], $broken)],
                description: 'The nightly check found a broken audit-log chain',
                userName: 'system:audit-log:verify',
            );
        }

        return Command::FAILURE;
    }

    private function wasBroken(): bool
    {
        $status = $this->settings->getSetting(AuditChainMonitor::SETTING_CATEGORY, AuditChainMonitor::SETTING_KEY);

        return is_array($status) && (array) ($status['chains'] ?? []) !== [];
    }
}
