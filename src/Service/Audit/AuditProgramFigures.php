<?php

declare(strict_types=1);

namespace App\Service\Audit;

use App\Entity\InternalAudit;

/**
 * Audit-programme figures of the current calendar year — the one definition
 * shared by the audit KPI (DashboardStatisticsService) and the
 * management-review report (ManagementReportService →
 * ManagementReviewAutoCollector "audit results"): audits planned this year
 * (by planned date) and the audits completed this year (by completion date).
 */
final class AuditProgramFigures
{
    /** Statuses of an audit that has taken place (today's flow after "in_progress", plus the legacy "completed"). */
    private const CONDUCTED_STATUSES = ['conducted', 'reported', 'approved', 'rejected', 'closed', 'completed'];

    /**
     * @param iterable<InternalAudit> $audits
     * @param \DateTimeInterface|null $now Clock for the year window (default: now); injectable for tests
     *
     * @return array{planned_audits: int, completed_audits: int} planned = planned date in this year;
     *         completed = {@see completedInYear()} (completion-date window, the one rule for every
     *         "completed this year" figure)
     */
    public static function calendarYear(iterable $audits, ?\DateTimeInterface $now = null): array
    {
        $thisYear = ($now ?? new \DateTimeImmutable())->format('Y');
        $planned = 0;
        foreach ($audits as $audit) {
            if ($audit->getPlannedDate()?->format('Y') === $thisYear) {
                ++$planned;
            }
        }

        return ['planned_audits' => $planned, 'completed_audits' => self::completedInYear($audits, $now)];
    }

    /**
     * Audits conducted in the current calendar year: a status from {@see CONDUCTED_STATUSES}
     * (the audit took place; a rejected report still counts) and the year of the completion date. InternalAudit records no completion
     * timestamp; `actualDate` (the date the audit was conducted) is the
     * completion date, falling back to the planned date when it is unset.
     *
     * @param iterable<InternalAudit> $audits
     * @param \DateTimeInterface|null $now clock (default: now)
     */
    public static function completedInYear(iterable $audits, ?\DateTimeInterface $now = null): int
    {
        $thisYear = ($now ?? new \DateTimeImmutable())->format('Y');
        $count = 0;
        foreach ($audits as $audit) {
            if (!in_array($audit->getStatus(), self::CONDUCTED_STATUSES, true)) {
                continue;
            }
            $date = $audit->getActualDate() ?? $audit->getPlannedDate();
            if ($date?->format('Y') === $thisYear) {
                ++$count;
            }
        }

        return $count;
    }
}
