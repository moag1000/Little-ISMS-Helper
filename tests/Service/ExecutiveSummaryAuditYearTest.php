<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\InternalAudit;
use App\Service\Audit\AuditProgramFigures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * "Completed this year" counts audits of the current calendar year only
 * (planned-date window shared with the audit KPI), not every completed audit.
 */
final class ExecutiveSummaryAuditYearTest extends TestCase
{
    private function audit(string $planned, string $status, ?string $actual = null): InternalAudit
    {
        $audit = new InternalAudit();
        $audit->setPlannedDate(new \DateTimeImmutable($planned));
        $audit->setStatus($status);
        if ($actual !== null) {
            $audit->setActualDate(new \DateTimeImmutable($actual));
        }

        return $audit;
    }

    #[Test]
    public function yearBoundaryFollowsTheInjectedClock(): void
    {
        $audits = [
            $this->audit('2025-12-31', 'completed'),
            $this->audit('2026-01-01', 'completed'),
            $this->audit('2026-12-31', 'planned'),
        ];

        $dec = AuditProgramFigures::calendarYear($audits, new \DateTimeImmutable('2025-12-31 23:59:59'));
        self::assertSame(['planned_audits' => 1, 'completed_audits' => 1], $dec);

        $jan = AuditProgramFigures::calendarYear($audits, new \DateTimeImmutable('2026-01-01 00:00:00'));
        self::assertSame(['planned_audits' => 2, 'completed_audits' => 1], $jan);
    }

    #[Test]
    public function completedInYearUsesTheCompletionDateAroundTheYearBoundary(): void
    {
        $audits = [
            $this->audit('2025-11-01', 'completed', '2026-01-02'), // planned last year, done this year
            $this->audit('2026-02-01', 'completed', '2025-12-31'), // planned this year, done last year
            $this->audit('2026-03-01', 'completed'),               // no actual date: planned date
            $this->audit('2026-04-01', 'planned', '2026-04-02'),   // not completed
            $this->audit('2026-05-01', 'closed'),                  // today's flow ends at closed
            $this->audit('2026-05-02', 'reported'),                // conducted, report written
        ];

        self::assertSame(4, AuditProgramFigures::completedInYear($audits, new \DateTimeImmutable('2026-06-01')));
        self::assertSame(1, AuditProgramFigures::completedInYear($audits, new \DateTimeImmutable('2025-12-31')));
    }

    #[Test]
    public function calendarYearCompletedFigureUsesTheSameCompletionDateRule(): void
    {
        $audits = [
            $this->audit('2025-11-01', 'completed', '2026-01-02'), // planned last year, done this year
            $this->audit('2026-02-01', 'completed', '2025-12-31'), // planned this year, done last year
            $this->audit('2026-03-01', 'planned'),
        ];
        $now = new \DateTimeImmutable('2026-06-01');

        $figures = AuditProgramFigures::calendarYear($audits, $now);

        self::assertSame(AuditProgramFigures::completedInYear($audits, $now), $figures['completed_audits']);
        self::assertSame(1, $figures['completed_audits']);
        self::assertSame(2, $figures['planned_audits'], 'planned stays on the planned date');
    }
}
