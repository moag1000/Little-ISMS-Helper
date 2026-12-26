<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * SLA Deadline Type Enum
 *
 * Enumerates all regulatory and custom SLA deadline categories
 * tracked by SlaDeadlineMonitor.
 *
 * Compliance references:
 *  - gdpr_72h:               GDPR Art. 33 (supervisory authority notification)
 *  - dora_4h:                DORA Art. 19 (major ICT incidents — initial notification, 4h after classification,
 *                            at the latest 24h after awareness; RTS 2025/301 Art. 5)
 *  - dora_72h:               DORA Art. 19 (major ICT incidents — intermediate report, 72h after the initial one)
 *  - dora_1mo:               DORA Art. 19 (major ICT incidents — final report)
 *  - nis2_24h:               NIS2 Art. 23 (significant incidents — early warning)
 *  - nis2_72h:               NIS2 Art. 23 (significant incidents — incident notification)
 *  - nis2_1mo:               NIS2 Art. 23 (significant incidents — final report)
 *  - nis2_interim:           NIS2 Art. 23 (4) (c) (intermediate report, only on request)
 *  - cra_24h / cra_72h:      CRA Art. 14 (2) (a)/(b), (4) (a)/(b) (manufacturer: early warning and notification of an actively
 *                            exploited vulnerability or severe incident, from awareness)
 *  - cra_final_14d:          CRA Art. 14 (2) (c) (final report on a vulnerability, 14 days after the corrective or mitigating measure)
 *  - cra_final_1mo:          CRA Art. 14 (4) (c) (final report on a severe incident, one month after the notification)
 *  - iso_corrective_action_30d: ISO 27001 Cl. 10.1 (corrective actions)
 *  - custom:                 Tenant-defined SLA
 */
enum SlaDeadlineType: string
{
    case GdprNotification72h          = 'gdpr_72h';
    case DoraInitialNotification      = 'dora_4h';
    case DoraIntermediate72h          = 'dora_72h';
    case DoraFinalReport1mo           = 'dora_1mo';
    case Nis2EarlyWarning24h          = 'nis2_24h';
    case Nis2Notification72h          = 'nis2_72h';
    case Nis2FinalReport1mo           = 'nis2_1mo';
    case Nis2InterimOnRequest         = 'nis2_interim';
    case CraEarlyWarning24h           = 'cra_24h';
    case CraNotification72h           = 'cra_72h';
    case CraFinalVulnerability14d     = 'cra_final_14d';
    case CraFinalIncident1mo          = 'cra_final_1mo';
    case IsoCorrectiveAction30d       = 'iso_corrective_action_30d';
    case Custom                       = 'custom';

    /**
     * Duration in hours for each deadline type, counted from the anchor the
     * ReportingPlanner sets. The one-month final reports are calendar months
     * (LegalPeriod); the 720 h here is only the retry window.
     */
    public function durationHours(): int
    {
        return match ($this) {
            self::GdprNotification72h        => 72,
            self::DoraInitialNotification    => 4,     // after classification as major; capped at 24h after awareness (ReportingPlanner, RTS 2025/301 Art. 5)
            self::DoraIntermediate72h        => 72,
            self::DoraFinalReport1mo         => 720,   // 30 days × 24h
            self::Nis2EarlyWarning24h        => 24,
            self::Nis2Notification72h        => 72,
            self::Nis2FinalReport1mo         => 720,   // legal: one calendar month, Incident::getFinalReportDeadline()
            self::Nis2InterimOnRequest       => 72,    // fallback when the request names no date
            self::CraEarlyWarning24h         => 24,
            self::CraNotification72h         => 72,
            self::CraFinalVulnerability14d   => 336,   // 14 days, counted from the available measure (ReportingPlanner)
            self::CraFinalIncident1mo        => 720,   // legal: one calendar month (LegalPeriod)
            self::IsoCorrectiveAction30d     => 720,   // 30 days × 24h
            self::Custom                     => 0,     // caller must set deadlineAt explicitly
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::GdprNotification72h        => 'GDPR Art. 33 — 72h notification',
            self::DoraInitialNotification    => 'DORA Art. 19 — initial notification (4h after classification, 24h at the latest)',
            self::DoraIntermediate72h        => 'DORA Art. 19 — 72h intermediate report',
            self::DoraFinalReport1mo         => 'DORA Art. 19 — 1-month final report',
            self::Nis2EarlyWarning24h        => 'NIS2 Art. 23 — 24h early warning',
            self::Nis2Notification72h        => 'NIS2 Art. 23 — 72h notification',
            self::Nis2FinalReport1mo         => 'NIS2 Art. 23 — 1-month final report',
            self::Nis2InterimOnRequest       => 'NIS2 Art. 23 (4) (c) — intermediate report on request',
            self::CraEarlyWarning24h         => 'CRA Art. 14 — 24h early warning',
            self::CraNotification72h         => 'CRA Art. 14 — 72h notification',
            self::CraFinalVulnerability14d   => 'CRA Art. 14 (2) (c) — final report 14 days after the measure',
            self::CraFinalIncident1mo        => 'CRA Art. 14 (4) (c) — 1-month final report',
            self::IsoCorrectiveAction30d     => 'ISO 27001 Cl. 10.1 — 30d corrective action',
            self::Custom                     => 'Custom SLA',
        };
    }
}
