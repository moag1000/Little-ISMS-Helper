<?php

declare(strict_types=1);

namespace App\Tests\Service\Incident;

use App\Entity\BusinessProcess;
use App\Entity\Incident;
use App\Service\Incident\DoraMajorIncidentAssessor as A;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoraMajorIncidentAssessorTest extends TestCase
{
    private const NOW = '2026-12-27 12:00:00';

    private function assess(Incident $i): array
    {
        return (new A())->assess($i, new DateTimeImmutable(self::NOW));
    }

    private function state(array $r, string $key): string
    {
        foreach ([$r['critical'], $r['data'], ...$r['thresholds']] as $row) {
            if ($row['key'] === $key) {
                return $row['state'];
            }
        }
        self::fail($key);
    }

    private function incident(): Incident
    {
        return new Incident();
    }

    private function withCritical(Incident $i): Incident
    {
        $i->addCriticalServicesAffected(new BusinessProcess());

        return $i;
    }

    #[Test]
    public function emptyIncidentIsNeverStatedAsNo(): void
    {
        $r = $this->assess($this->incident());

        self::assertSame(A::VERDICT_OPEN, $r['verdict']);
        self::assertSame(A::UNKNOWN, $this->state($r, 'critical'));
        self::assertSame(A::UNKNOWN, $this->state($r, 'costs'));
        self::assertSame(A::UNKNOWN, $this->state($r, 'clients_count'));
        self::assertSame(0, $r['thresholdsMet']);
    }

    #[Test]
    public function clientsThresholdIsStrictlyAbove100000(): void
    {
        self::assertSame(A::NOT_MET, $this->state($this->assess($this->incident()->setClientsAffected(100_000)), 'clients_count'));
        self::assertSame(A::MET, $this->state($this->assess($this->incident()->setClientsAffected(100_001)), 'clients_count'));
    }

    #[Test]
    public function costThresholdIsStrictlyAbove100000Euro(): void
    {
        self::assertSame(A::NOT_MET, $this->state($this->assess($this->incident()->setEstimatedFinancialImpact('100000.00')), 'costs'));
        self::assertSame(A::MET, $this->state($this->assess($this->incident()->setEstimatedFinancialImpact('100000.01')), 'costs'));
    }

    #[Test]
    public function durationUsesOccurrenceToResolutionAndTreatsARunningShortIncidentAsOpen(): void
    {
        $i = $this->incident()->setOccurredAt(new DateTimeImmutable('2026-12-26 12:00:00'))->setResolvedAt(new DateTimeImmutable('2026-12-27 12:00:00'));
        self::assertSame(A::NOT_MET, $this->state($this->assess($i), 'duration'));

        $i = $this->incident()->setOccurredAt(new DateTimeImmutable('2026-12-26 11:00:00'))->setResolvedAt(new DateTimeImmutable('2026-12-27 12:00:00'));
        self::assertSame(A::MET, $this->state($this->assess($i), 'duration'));

        $running = $this->incident()->setOccurredAt(new DateTimeImmutable('2026-12-27 06:00:00'));
        self::assertSame(A::UNKNOWN, $this->state($this->assess($running), 'duration'));

        $longRunning = $this->incident()->setOccurredAt(new DateTimeImmutable('2026-12-25 06:00:00'));
        self::assertSame(A::MET, $this->state($this->assess($longRunning), 'duration'));
    }

    #[Test]
    public function majorNeedsCriticalServicesAndTwoThresholds(): void
    {
        $i = $this->withCritical($this->incident())->setClientsAffected(200_000)->setEstimatedFinancialImpact('250000');
        self::assertSame(A::VERDICT_LIKELY_MAJOR, $this->assess($i)['verdict']);

        // One threshold only: the many "not assessable" rows keep it open, not "major".
        $one = $this->withCritical($this->incident())->setClientsAffected(200_000);
        self::assertSame(A::VERDICT_OPEN, $this->assess($one)['verdict']);

        // Two thresholds without critical services (not recorded): not stated as major.
        $noCritical = $this->incident()->setClientsAffected(200_000)->setEstimatedFinancialImpact('250000');
        self::assertSame(A::VERDICT_OPEN, $this->assess($noCritical)['verdict']);
    }

    #[Test]
    public function dataLossCountsAsThresholdButNoDataIsNotANo(): void
    {
        $r = $this->assess($this->incident()->setDataLossOccurred(true));
        self::assertSame(A::MET, $this->state($r, 'data_impact'));

        $r = $this->assess($this->incident());
        self::assertSame(A::UNKNOWN, $this->state($r, 'data_impact'));
    }

    #[Test]
    public function crossBorderFlagAloneDoesNotMeetTheTwoMemberStatesThreshold(): void
    {
        $r = $this->assess($this->incident()->setCrossBorderImpact(true));
        self::assertSame(A::UNKNOWN, $this->state($r, 'member_states'));
    }

    #[Test]
    public function neverGivesANotMajorVerdictFromMissingFields(): void
    {
        $i = $this->incident()->setClientsAffected(10)->setEstimatedFinancialImpact('5')
            ->setOccurredAt(new DateTimeImmutable('2026-12-27 09:00:00'))->setResolvedAt(new DateTimeImmutable('2026-12-27 10:00:00'));

        self::assertSame(A::VERDICT_OPEN, $this->assess($i)['verdict']);
    }

    #[Test]
    public function recurringIsShownAsHint(): void
    {
        self::assertTrue($this->assess($this->incident()->setRecurringIncident(true))['recurring']);
    }
}
