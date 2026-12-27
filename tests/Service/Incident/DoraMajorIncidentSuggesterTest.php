<?php

declare(strict_types=1);

namespace App\Tests\Service\Incident;

use App\Entity\BusinessProcess;
use App\Entity\Incident;
use App\Service\Incident\DoraMajorIncidentSuggester as A;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DoraMajorIncidentSuggesterTest extends TestCase
{
    private const NOW = '2026-12-27 12:00:00';

    private function assess(Incident $i): array
    {
        return (new A())->assess($i, new DateTimeImmutable(self::NOW));
    }

    private function state(array $r, string $key): string
    {
        foreach ([$r['critical'], $r['access'], ...$r['thresholds']] as $row) {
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
    public function memberStatesNeedAtLeastTwoAndEmptyIsNotRecorded(): void
    {
        self::assertSame(A::UNKNOWN, $this->state($this->assess($this->incident()->setCrossBorderImpact(true)), 'member_states'));
        self::assertSame(A::NOT_MET, $this->state($this->assess($this->incident()->setMemberStatesAffected(1)), 'member_states'));
        self::assertSame(A::MET, $this->state($this->assess($this->incident()->setMemberStatesAffected(2)), 'member_states'));
    }

    #[Test]
    public function sharesAndDowntimeAreStrictlyAboveTheirThresholds(): void
    {
        $at = $this->incident()->setClientsSharePercent('10')->setCounterpartsSharePercent('30')
            ->setTransactionsCountSharePercent('10')->setTransactionsValueSharePercent('10')->setServiceDowntimeMinutes(120);
        $r = $this->assess($at);
        foreach (['clients_share', 'counterparts_share', 'transactions_share', 'transactions_value', 'downtime'] as $key) {
            self::assertSame(A::NOT_MET, $this->state($r, $key), $key);
        }

        $above = $this->incident()->setClientsSharePercent('10.01')->setCounterpartsSharePercent('30.01')
            ->setTransactionsCountSharePercent('10.01')->setTransactionsValueSharePercent('10.01')->setServiceDowntimeMinutes(121);
        $r = $this->assess($above);
        foreach (['clients_share', 'counterparts_share', 'transactions_share', 'transactions_value', 'downtime'] as $key) {
            self::assertSame(A::MET, $this->state($r, $key), $key);
        }
    }

    #[Test]
    public function explicitFlagsDecideAndUnauthorisedAccessAloneMakesItMajor(): void
    {
        $i = $this->incident()->setCriticalFunctionsAffected(true)->setUnauthorisedAccessSucceeded(true);
        self::assertSame(A::VERDICT_LIKELY_MAJOR, $this->assess($i)['verdict']);

        $no = $this->incident()->setCriticalFunctionsAffected(true)->setUnauthorisedAccessSucceeded(false);
        self::assertSame(A::NOT_MET, $this->state($this->assess($no), 'unauthorised_access'));
    }

    #[Test]
    public function saysNotMajorOnlyWhenEvenTheBestCaseFails(): void
    {
        // Critical services explicitly not affected: no combination of the rest can make it major.
        $noCritical = $this->incident()->setCriticalFunctionsAffected(false);
        self::assertSame(A::VERDICT_NOT_MAJOR, $this->assess($noCritical)['verdict']);

        // Critical, no unauthorised access, and all but one threshold ruled out: best case is one threshold.
        $i = $this->incident()->setCriticalFunctionsAffected(true)->setUnauthorisedAccessSucceeded(false)
            ->setClientsAffected(5)->setClientsSharePercent('1')->setCounterpartsSharePercent('1')
            ->setTransactionsCountSharePercent('1')->setTransactionsValueSharePercent('1')->setRelevantClientsAffected(false)
            ->setPublicOrClientReaction(false)->setServiceDowntimeMinutes(5)->setMemberStatesAffected(1)->setEstimatedFinancialImpact('1')
            ->setOccurredAt(new DateTimeImmutable('2026-12-27 09:00:00'))->setResolvedAt(new DateTimeImmutable('2026-12-27 10:00:00'));
        // data_impact stays "not assessable" (existing yes/no boxes): one open threshold, not two.
        self::assertSame(A::VERDICT_NOT_MAJOR, $this->assess($i)['verdict']);

        // Missing facts keep it open, never "not major".
        self::assertSame(A::VERDICT_OPEN, $this->assess($this->incident())['verdict']);
    }

    #[Test]
    public function recurringIsShownAsHint(): void
    {
        self::assertTrue($this->assess($this->incident()->setRecurringIncident(true))['recurring']);
    }

    #[Test]
    public function numbersInTheReasonsAreWrittenInTheNotationOfTheLanguage(): void
    {
        $previous = \Locale::getDefault();
        \Locale::setDefault('de');
        try {
            $i = $this->withCritical($this->incident());
            $i->setClientsAffected(150000);
            $i->setClientsSharePercent('12.5');
            $r = $this->assess($i);
            $params = [];
            foreach ($r['thresholds'] as $row) {
                $params[$row['key']] = $row['params'] ?? [];
            }

            self::assertSame('150.000', $params['clients_count']['%count%'] ?? null);
            self::assertSame('12,5', $params['clients_share']['%percent%'] ?? null);
        } finally {
            \Locale::setDefault($previous);
        }
    }
}
