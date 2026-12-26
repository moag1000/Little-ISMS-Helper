<?php

declare(strict_types=1);

namespace App\Service\Authority;

use App\Entity\Tenant;
use App\Repository\Authority\DoraRegisterOfInformationRepository;
use App\Repository\Authority\Nis2RegistrationProfileRepository;
use App\Repository\ProcessingActivityRepository;
use DateTimeImmutable;
use Symfony\Contracts\Service\ResetInterface;

/**
 * EU-Behörden-Reporting-Hub: aggregates reporting obligations across all authority modules.
 *
 * Sources:
 *  - VVT/BfDI (DSGVO Art. 30) — always "available" (on-demand only)
 *  - Behörden-Templates (BSI/BfDI/LfDI) — always "available"
 *  - NIS-2 BSI-Portal registration — status from Nis2RegistrationProfile.nextDueAt
 *  - DORA RoI XBRL — status from DoraRegisterOfInformation current-year record
 *
 * Status values: current | due_soon | overdue | available | not_configured
 *
 * Module gate: eu_authority_reporting (enforced in controller, not here)
 */
class AuthorityHubService implements ResetInterface
{
    /** @var array<int, array<int, array<string, mixed>>> Obligations per organisation, for this request only (W12). */
    private array $obligations = [];

    public function __construct(
        private readonly Nis2RegistrationProfileRepository $nis2Repository,
        private readonly DoraRegisterOfInformationRepository $doraRoiRepository,
        private readonly ProcessingActivityRepository $processingActivityRepository,
    ) {
    }

    /**
     * Returns an array of AuthorityObligation maps for the given tenant.
     *
     * Each obligation is an associative array:
     * {
     *   authority: string    — authority key (vvt_bfdi | bsi_nis2 | bfdi_templates | dora_roi)
     *   label: string        — human-readable authority name (translation key)
     *   type: string         — obligation type (on_demand | yearly | triggered)
     *   status: string       — current | due_soon | overdue | available | not_configured
     *   nextDueAt: ?DateTimeImmutable
     *   lastSubmittedAt: ?DateTimeImmutable
     *   exportUrl: string    — route name for the export/submission page
     *   exportUrlParams: array
     *   module: string       — required module key
     *   country: string      — primary country (DE | AT | CH | EU)
     * }
     *
     * @return array<int, array<string, mixed>>
     */
    public function getReportingObligationsForTenant(Tenant $tenant): array
    {
        $tenantId = $tenant->getId();
        if ($tenantId !== null && isset($this->obligations[$tenantId])) {
            return $this->obligations[$tenantId];
        }
        $obligations = $this->buildObligations($tenant);
        if ($tenantId !== null) {
            $this->obligations[$tenantId] = $obligations;
        }

        return $obligations;
    }

    public function reset(): void
    {
        $this->obligations = [];
    }

    /** @return array<int, array<string, mixed>> */
    private function buildObligations(Tenant $tenant): array
    {
        $obligations = [];

        // ─── VVT-BfDI Export (DSGVO Art. 30) ────────────────────────────
        $hasPas = count($this->processingActivityRepository->findByTenant($tenant)) > 0;
        $obligations[] = [
            'authority'       => 'vvt_bfdi',
            'label'           => 'eu_authorities.hub.obligation.vvt_bfdi',
            'type'            => 'on_demand',
            'status'          => $hasPas ? 'available' : 'not_configured',
            'nextDueAt'       => null,
            'lastSubmittedAt' => null,
            'exportUrl'       => 'app_vvt_export_xlsx',
            'exportUrlParams' => [],
            'module'          => 'privacy',
            'country'         => 'DE',
        ];

        // ─── Behörden-Templates (BSI/BfDI/LfDI) ─────────────────────────
        $obligations[] = [
            'authority'       => 'bfdi_templates',
            'label'           => 'eu_authorities.hub.obligation.bfdi_templates',
            'type'            => 'on_demand',
            'status'          => 'available',
            'nextDueAt'       => null,
            'lastSubmittedAt' => null,
            'exportUrl'       => 'app_authority_notification_index',
            'exportUrlParams' => [],
            'module'          => 'privacy',
            'country'         => 'DE',
        ];

        // ─── NIS-2 BSI-Portal Registration ──────────────────────────────
        $nis2Profile = $this->nis2Repository->findForTenant($tenant);
        if ($nis2Profile !== null) {
            $nis2Status = match (true) {
                $nis2Profile->isOverdue()   => 'overdue',
                $nis2Profile->isDueSoon()   => 'due_soon',
                default                     => 'current',
            };
            $obligations[] = [
                'authority'       => 'bsi_nis2',
                'label'           => 'eu_authorities.hub.obligation.bsi_nis2',
                'type'            => 'yearly',
                'status'          => $nis2Status,
                'nextDueAt'       => $nis2Profile->getNextDueAt(),
                'lastSubmittedAt' => $nis2Profile->getLastReportedAt(),
                'exportUrl'       => 'nis2_registration_index',
                'exportUrlParams' => [],
                'module'          => 'nis2_dora',
                'country'         => 'DE',
            ];
        } else {
            $obligations[] = [
                'authority'       => 'bsi_nis2',
                'label'           => 'eu_authorities.hub.obligation.bsi_nis2',
                'type'            => 'yearly',
                'status'          => 'not_configured',
                'nextDueAt'       => null,
                'lastSubmittedAt' => null,
                'exportUrl'       => 'nis2_registration_index',
                'exportUrlParams' => [],
                'module'          => 'nis2_dora',
                'country'         => 'DE',
            ];
        }

        // ─── DORA RoI XBRL ───────────────────────────────────────────────
        // Only entities under DORA owe the register; for everyone else it is not an obligation at all.
        if ($tenant->isDoraObligated()) {
            $doraRecord = $this->doraRoiRepository->findCurrentYearForTenant($tenant);
            $doraStatus = $this->computeDoraStatus($doraRecord);
            $obligations[] = [
                'authority'       => 'dora_roi',
                'label'           => 'eu_authorities.hub.obligation.dora_roi',
                'type'            => 'yearly',
                'status'          => $doraStatus,
                'nextDueAt'       => $this->computeDoraNextDue($doraRecord),
                'lastSubmittedAt' => $doraRecord?->getSubmittedAt(),
                'exportUrl'       => 'dora_roi_index',
                'exportUrlParams' => [],
                'module'          => 'nis2_dora',
                'country'         => 'EU',
            ];
        }

        return $obligations;
    }

    /**
     * Aggregates status counts across all obligations for a given tenant.
     *
     * @return array{current: int, due_soon: int, overdue: int, available: int, not_configured: int}
     */
    public function getStatusSummary(Tenant $tenant): array
    {
        $obligations = $this->getReportingObligationsForTenant($tenant);

        $summary = [
            'current'        => 0,
            'due_soon'       => 0,
            'overdue'        => 0,
            'available'      => 0,
            'not_configured' => 0,
        ];

        foreach ($obligations as $obligation) {
            $status = $obligation['status'];
            if (isset($summary[$status])) {
                $summary[$status]++;
            }
        }

        return $summary;
    }

    /**
     * The obligations that are overdue, so a hint can name them (label key + due date).
     *
     * @return list<array<string, mixed>>
     */
    public function getOverdueObligations(Tenant $tenant): array
    {
        return array_values(array_filter(
            $this->getReportingObligationsForTenant($tenant),
            static fn (array $o): bool => ($o['status'] ?? null) === 'overdue',
        ));
    }

    /**
     * Returns true if any obligation for the tenant has status "overdue".
     */
    public function hasOverdueObligation(Tenant $tenant): bool
    {
        $summary = $this->getStatusSummary($tenant);
        return $summary['overdue'] > 0;
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    /**
     * DORA register of information: BaFin expects it once a year with the contracts as of 31 December of the previous
     * year (BaFin FAQ "Wann muss das Informationsregister eingereicht werden?", read 2026-12-26: forwarding to the ESAs
     * "bis zum 31. März"; for 2026 the firms were asked to submit between 9 and 30 March). The exact window is
     * announced each year, so 31 March is the outer limit, not the day to wait for.
     */
    private function doraDeadline(int $year): DateTimeImmutable
    {
        return new DateTimeImmutable($year . '-03-31');
    }

    private function computeDoraStatus(?\App\Entity\Authority\DoraRegisterOfInformation $record): string
    {
        $now = new DateTimeImmutable();
        $deadline = $this->doraDeadline((int) $now->format('Y'));

        if ($record !== null && $record->isSubmitted()) {
            return 'current';
        }

        if ($now > $deadline) {
            return 'overdue';
        }

        if ($now->modify('+60 days') >= $deadline) {
            return 'due_soon';
        }

        return 'available';
    }

    private function computeDoraNextDue(?\App\Entity\Authority\DoraRegisterOfInformation $record): DateTimeImmutable
    {
        $now = new DateTimeImmutable();
        $year = (int) $now->format('Y');
        $deadline = $this->doraDeadline($year);

        // Submitted this year: the next one is due in March of next year. Not submitted: this year's, past if overdue.
        if ($record !== null && $record->isSubmitted()) {
            return $this->doraDeadline($year + 1);
        }

        return $deadline;
    }
}
