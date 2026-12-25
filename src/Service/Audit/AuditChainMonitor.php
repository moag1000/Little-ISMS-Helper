<?php

declare(strict_types=1);

namespace App\Service\Audit;

use App\Repository\SystemSettingsRepository;
use App\Service\AuditLogIntegrityService;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The nightly check of the audit-log chains (S46, AL-12): `run()` walks every chain, keeps the result per chain in
 * system_settings(audit_log, chain_status) and `alertFor()` tells the banner what an administrator has to see —
 * a broken chain of their organisation, or (instance operator) a missing signing key in production. Nobody has to
 * start the check by hand or read a job status.
 */
final class AuditChainMonitor
{
    public const string SETTING_CATEGORY = 'audit_log';
    public const string SETTING_KEY = 'chain_status';

    public function __construct(
        private readonly AuditLogIntegrityService $integrity,
        private readonly SystemSettingsRepository $settings,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    /**
     * Verifies every chain and stores the result. Returns the stored status.
     *
     * @return array{checked_at: string, key_configured: bool, checked: int, chains: array<int, array{issues: int, sample: list<string>}>}
     */
    public function run(): array
    {
        $chains = [];
        $checked = 0;
        if ($this->integrity->isEnabled()) {
            foreach ($this->integrity->chainScopes() as $chainId) {
                $report = $this->integrity->verifyChainById($chainId);
                $checked += $report->checked;
                if ($report->issues === []) {
                    $this->integrity->adoptHeadIfMissing($chainId);
                }
                if ($report->issues !== []) {
                    $chains[$chainId] = [
                        'issues' => count($report->issues),
                        'sample' => array_map(
                            static fn (array $i): string => sprintf('#%d (%s)', $i['id'], $i['reason']),
                            array_slice($report->issues, 0, 5),
                        ),
                    ];
                }
            }
        }
        $status = [
            'checked_at' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'key_configured' => $this->integrity->isEnabled(),
            'checked' => $checked,
            'chains' => $chains,
        ];
        $this->settings->setSetting(
            self::SETTING_CATEGORY,
            self::SETTING_KEY,
            $status,
            false,
            'Result of the last nightly audit-log chain check (S46).',
        );

        return $status;
    }

    /**
     * What the person must see: null = nothing. $chainId = the organisation (0 = no organisation);
     * $instanceWide = a person without organisation sees every chain.
     *
     * @return array{reason: 'chain_broken'|'key_missing'|'check_overdue', count: int, sample: string}|null
     */
    public function alertFor(int $chainId, bool $instanceWide, bool $operator): ?array
    {
        if ($operator && !$this->integrity->isEnabled() && $this->environment === 'prod') {
            return ['reason' => 'key_missing', 'count' => 0, 'sample' => ''];
        }
        $status = $this->settings->getSetting(self::SETTING_CATEGORY, self::SETTING_KEY);
        if (!is_array($status)) {
            return null;
        }
        $count = 0;
        $sample = [];
        foreach ((array) ($status['chains'] ?? []) as $id => $chain) {
            if (!is_array($chain) || (!$instanceWide && (int) $id !== $chainId)) {
                continue;
            }
            $count += (int) ($chain['issues'] ?? 0);
            array_push($sample, ...array_map('strval', (array) ($chain['sample'] ?? [])));
        }
        if ($count > 0) {
            return ['reason' => 'chain_broken', 'count' => $count, 'sample' => implode(' · ', array_slice($sample, 0, 3))];
        }
        $checkedAt = isset($status['checked_at']) ? date_create_immutable((string) $status['checked_at']) : false;
        if ($operator && $this->integrity->isEnabled() && $checkedAt !== false
            && $checkedAt < new \DateTimeImmutable('-3 days')) {
            return ['reason' => 'check_overdue', 'count' => 0, 'sample' => ''];
        }

        return null;
    }
}
