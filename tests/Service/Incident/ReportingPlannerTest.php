<?php

declare(strict_types=1);

namespace App\Tests\Service\Incident;

use App\Entity\BusinessProcess;
use App\Entity\Incident;
use App\Entity\Tenant;
use App\Enum\IncidentSeverity;
use App\Enum\SlaDeadlineType;
use App\Service\Incident\Nis2SignificanceCriteria;
use App\Service\Incident\ReportingPlanner;
use App\Service\ModuleConfigurationService;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The one answer to "which reports does this incident owe, by when"
 * (NIS-2 Art. 23, DORA Art. 19) and the one definition of "reportable".
 */
final class ReportingPlannerTest extends TestCase
{
    #[Test]
    public function preCheckNamesItsReasonsAndTheEntityDecides(): void
    {
        $incident = $this->incident();
        self::assertSame([], $incident->getNis2SignificanceReasons());
        self::assertFalse($incident->requiresNis2Reporting());

        $incident->setSeverity(IncidentSeverity::Critical);
        $incident->setCrossBorderImpact(true);
        $incident->setAffectedUsersCount(1); // one affected user alone is not significant
        self::assertSame(['severity', 'cross_border'], $incident->getNis2SignificanceReasons());
        self::assertTrue($incident->requiresNis2Reporting());
        self::assertFalse($incident->isNis2AssessmentConfirmed());

        $incident->setNotificationRequired(false);
        self::assertFalse($incident->requiresNis2Reporting(), 'the entity assessment overrides the pre-check');
        self::assertSame([], $this->planner()->forIncident($incident));
    }

    #[Test]
    public function criticalProcessThresholdsAndMaliceAreCriteria(): void
    {
        $incident = $this->incident();
        $process = (new BusinessProcess())->setCriticality('critical');
        $incident->addAffectedBusinessProcess($process);
        $incident->setAffectedUsersCount(Incident::NIS2_AFFECTED_PERSONS_THRESHOLD);
        $incident->setEstimatedFinancialImpact('500000.00');
        $incident->setNis2SuspectedMalicious(true);

        self::assertSame(['critical_process', 'affected_persons', 'financial_loss', 'malicious'], $incident->getNis2SignificanceReasons());
    }

    #[Test]
    public function notRegulatedOrganisationsAndInactiveModuleOweNoNis2Report(): void
    {
        $incident = $this->incident();
        $incident->setNotificationRequired(true);
        self::assertCount(3, $this->planner()->forIncident($incident));
        self::assertSame([], $this->planner(active: false)->forIncident($incident));

        $incident->getTenant()?->setNis2Classification(Tenant::NIS2_NOT_REGULATED);
        self::assertSame([], $this->planner()->forIncident($incident));
    }

    #[Test]
    public function doraReportsOnlyForMajorIncidentsOfFinancialEntities(): void
    {
        $incident = $this->incident();
        $incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        self::assertSame([], $this->planner()->forIncident($incident), 'not a financial entity');

        $incident->getTenant()?->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $incident->setInitialReportSubmittedAt(new DateTimeImmutable('2026-05-01 11:00'));
        $duties = $this->planner()->forIncident($incident);

        self::assertSame(
            [SlaDeadlineType::DoraInitialNotification, SlaDeadlineType::DoraIntermediate72h, SlaDeadlineType::DoraFinalReport1mo],
            array_map(static fn ($d) => $d->type, $duties),
        );
        self::assertSame('2026-05-02 08:00', $duties[0]->deadline->format('Y-m-d H:i'), 'no classification time recorded: 24 h after detection');
        self::assertSame('2026-05-04 11:00', $duties[1]->deadline->format('Y-m-d H:i'), '72 h after the actual initial report');
        self::assertSame('2026-06-04 11:00', $duties[2]->deadline->format('Y-m-d H:i'), 'one month after the intermediate deadline');
        self::assertTrue($duties[0]->isReportedInTime());
    }

    /**
     * RTS 2025/301 Art. 5 (1) (a) and (2): four hours after the classification
     * as major, at the latest 24 hours after awareness; classified later than
     * 24 hours, four hours after the classification. Detected 2026-05-01 08:00.
     *
     * @return iterable<string, array{?string, string, string}>
     */
    public static function classificationTimes(): iterable
    {
        yield 'classified after 2 h' => ['2026-05-01 10:00', '2026-05-01 14:00', '2026-05-01 10:00'];
        yield 'classified after 10 h' => ['2026-05-01 18:00', '2026-05-01 22:00', '2026-05-01 18:00'];
        yield 'classified after 22 h: the 24-hour limit comes first' => ['2026-05-02 06:00', '2026-05-02 08:00', '2026-05-02 06:00'];
        yield 'classified after exactly 24 h' => ['2026-05-02 08:00', '2026-05-02 08:00', '2026-05-02 08:00'];
        yield 'classified after 30 h: four hours from the classification (Art. 5 (2))' => ['2026-05-02 14:00', '2026-05-02 18:00', '2026-05-02 14:00'];
        yield 'no classification time recorded' => [null, '2026-05-02 08:00', '2026-05-01 08:00'];
    }

    #[Test]
    #[DataProvider('classificationTimes')]
    public function theDoraInitialNotificationCountsFromTheClassification(?string $classifiedAt, string $deadline, string $anchor): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        // @dora-classified-at-ok: the test sets the stamp the listener writes
        $incident->setDoraMajorClassifiedAt($classifiedAt === null ? null : new DateTimeImmutable($classifiedAt));

        $duty = $this->planner()->duty($incident, SlaDeadlineType::DoraInitialNotification);

        self::assertNotNull($duty);
        self::assertSame($deadline, $duty->deadline->format('Y-m-d H:i'));
        self::assertSame($anchor, $duty->anchor->format('Y-m-d H:i'));
        $intermediate = $this->planner()->duty($incident, SlaDeadlineType::DoraIntermediate72h);
        self::assertSame(
            (new DateTimeImmutable($deadline))->modify('+72 hours')->format('Y-m-d H:i'),
            $intermediate?->deadline->format('Y-m-d H:i'),
            'until the initial notification is sent, the intermediate report counts from its deadline',
        );
    }

    #[Test]
    public function aReportWithinFourHoursOfTheClassificationIsInTimeAndALaterOneIsNot(): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        // @dora-classified-at-ok: the test sets the stamp the listener writes
        $incident->setDoraMajorClassifiedAt(new DateTimeImmutable('2026-05-01 18:00'));

        $incident->setInitialReportSubmittedAt(new DateTimeImmutable('2026-05-01 21:59'));
        self::assertTrue($this->planner()->duty($incident, SlaDeadlineType::DoraInitialNotification)?->isReportedInTime());

        $incident->setInitialReportSubmittedAt(new DateTimeImmutable('2026-05-02 07:00'));
        self::assertFalse(
            $this->planner()->duty($incident, SlaDeadlineType::DoraInitialNotification)?->isReportedInTime(),
            'within 24 h of detection but more than 4 h after the classification: late',
        );
    }

    #[Test]
    public function aTrustServiceProviderNotifiesWithin24Hours(): void
    {
        $incident = $this->incident();
        $incident->setNotificationRequired(true);
        self::assertSame('2026-05-04 08:00', $this->planner()->duty($incident, SlaDeadlineType::Nis2Notification72h)?->deadline->format('Y-m-d H:i'));

        $incident->getTenant()?->setNis2TrustServiceProvider(true);
        self::assertSame(
            '2026-05-02 08:00',
            $this->planner()->duty($incident, SlaDeadlineType::Nis2Notification72h)?->deadline->format('Y-m-d H:i'),
            'NIS-2 Art. 23 (4) subparagraph 2',
        );
        self::assertSame('2026-06-02 08:00', $this->planner()->duty($incident, SlaDeadlineType::Nis2FinalReport1mo)?->deadline->format('Y-m-d H:i'));
    }

    #[Test]
    public function theLatestUpdatedIntermediateReportAnchorsTheDoraFinalReport(): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        $incident->setInitialReportSubmittedAt(new DateTimeImmutable('2026-05-01 11:00'));
        $incident->setIntermediateReportSubmittedAt(new DateTimeImmutable('2026-05-03 09:00'));
        self::assertSame('2026-06-03 09:00', $this->planner()->duty($incident, SlaDeadlineType::DoraFinalReport1mo)?->deadline->format('Y-m-d H:i'));

        // @dora-classified-at-ok: the test sets what "mark as reported" writes
        $incident->setDoraIntermediateUpdatedAt(new DateTimeImmutable('2026-05-10 15:00'));
        self::assertSame(
            '2026-06-10 15:00',
            $this->planner()->duty($incident, SlaDeadlineType::DoraFinalReport1mo)?->deadline->format('Y-m-d H:i'),
            'RTS 2025/301 Art. 5 (1) (c): one month after the latest updated intermediate report',
        );
    }

    #[Test]
    public function theIntermediateReportIsADutyOnlyOnRequest(): void
    {
        $incident = $this->incident();
        $incident->setNotificationRequired(true);
        self::assertNull($this->planner()->duty($incident, SlaDeadlineType::Nis2InterimOnRequest));

        $incident->setNis2InterimRequestedAt(new DateTimeImmutable('2026-05-03 10:00'));
        $duty = $this->planner()->duty($incident, SlaDeadlineType::Nis2InterimOnRequest);
        self::assertNotNull($duty);
        self::assertSame('2026-05-06 10:00', $duty->deadline->format('Y-m-d H:i'), '72 h without a date in the request');
        self::assertSame('nis2InterimReportedAt', $duty->field);

        $incident->setNis2InterimDueAt(new DateTimeImmutable('2026-05-04 12:00'));
        self::assertSame('2026-05-04 12:00', $this->planner()->duty($incident, SlaDeadlineType::Nis2InterimOnRequest)?->deadline->format('Y-m-d H:i'));
    }

    #[Test]
    public function theOrganisationSetsTheSignificanceThresholds(): void
    {
        $incident = $this->incident();
        $incident->setAffectedUsersCount(40);
        $incident->setEstimatedFinancialImpact('80000.00');
        self::assertSame([], $incident->getNis2SignificanceReasons());

        $tenant = $incident->getTenant();
        self::assertNotNull($tenant);
        Nis2SignificanceCriteria::set($tenant, 50000, 30);
        self::assertSame(['affected_persons', 'financial_loss'], $incident->getNis2SignificanceReasons());
        self::assertSame(30, Nis2SignificanceCriteria::affectedPersons($tenant));
        self::assertSame(Nis2SignificanceCriteria::DEFAULT_AFFECTED_PERSONS, Nis2SignificanceCriteria::affectedPersons(null));
    }

    #[Test]
    public function craReportsOnlyForManufacturersWithAnAssessedKindAndWithoutTheNis2DoraModule(): void
    {
        $incident = $this->incident();
        $incident->setCraKind(Incident::CRA_SEVERE_INCIDENT);
        self::assertSame([], $this->planner(active: false)->forIncident($incident), 'not a manufacturer');

        $incident->getTenant()?->setCraManufacturer(true);
        $incident->setCraKind(null);
        self::assertSame([], $this->planner(active: false)->forIncident($incident), 'not assessed as a CRA case');

        $incident->setCraKind(Incident::CRA_SEVERE_INCIDENT);
        $types = array_map(static fn ($d) => $d->type, $this->planner(active: false)->forIncident($incident));
        self::assertSame([SlaDeadlineType::CraEarlyWarning24h, SlaDeadlineType::CraNotification72h, SlaDeadlineType::CraFinalIncident1mo], $types, 'the flag decides, not the NIS-2/DORA module');
    }

    #[Test]
    public function aSevereIncidentIsReportedWithin24And72HoursAndFinallyOneMonthAfterTheNotification(): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setCraManufacturer(true);
        $incident->setCraKind(Incident::CRA_SEVERE_INCIDENT);
        $planner = $this->planner();
        self::assertSame('2026-05-02 08:00', $planner->duty($incident, SlaDeadlineType::CraEarlyWarning24h)?->deadline->format('Y-m-d H:i'));
        self::assertSame('2026-05-04 08:00', $planner->duty($incident, SlaDeadlineType::CraNotification72h)?->deadline->format('Y-m-d H:i'));
        self::assertSame('2026-06-04 08:00', $planner->duty($incident, SlaDeadlineType::CraFinalIncident1mo)?->deadline->format('Y-m-d H:i'));

        $incident->setCraNotificationReportedAt(new DateTimeImmutable('2026-05-03 10:00'));
        self::assertSame('2026-06-03 10:00', $planner->duty($incident, SlaDeadlineType::CraFinalIncident1mo)?->deadline->format('Y-m-d H:i'), 'Art. 14 (4) (c): one month after the submission of the notification');
        self::assertNull($planner->duty($incident, SlaDeadlineType::CraFinalVulnerability14d));
        self::assertSame('craNotificationReportedAt', $planner->duty($incident, SlaDeadlineType::CraNotification72h)?->field);
    }

    #[Test]
    public function theFinalReportOnAVulnerabilityIsDue14DaysAfterTheMeasureAndNotBefore(): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setCraManufacturer(true);
        $incident->setCraKind(Incident::CRA_ACTIVELY_EXPLOITED_VULNERABILITY);
        $planner = $this->planner();
        self::assertNull($planner->duty($incident, SlaDeadlineType::CraFinalVulnerability14d), 'no deadline without an available measure');
        self::assertNull($planner->duty($incident, SlaDeadlineType::CraFinalIncident1mo));

        $incident->setCraMeasureAvailableAt(new DateTimeImmutable('2026-05-10 12:00'));
        self::assertSame('2026-05-24 12:00', $planner->duty($incident, SlaDeadlineType::CraFinalVulnerability14d)?->deadline->format('Y-m-d H:i'), 'Art. 14 (2) (c): no later than 14 days after the measure');
    }

    #[Test]
    public function aCraReportTimeClosesItsDuty(): void
    {
        $incident = $this->incident();
        $incident->getTenant()?->setCraManufacturer(true);
        $incident->setCraKind(Incident::CRA_SEVERE_INCIDENT);
        $incident->setCraEarlyWarningReportedAt(new DateTimeImmutable('2026-05-02 08:01'));
        $duty = $this->planner()->duty($incident, SlaDeadlineType::CraEarlyWarning24h);
        self::assertTrue($duty?->isReported());
        self::assertFalse($duty?->isReportedInTime(), 'one minute after the 24 hours');
    }

    private function incident(): Incident
    {
        $incident = new Incident();
        $incident->setTenant(new Tenant());
        $incident->setSeverity(IncidentSeverity::Low);
        $incident->setDetectedAt(new DateTimeImmutable('2026-05-01 08:00'));

        return $incident;
    }

    private function planner(bool $active = true): ReportingPlanner
    {
        $modules = $this->createStub(ModuleConfigurationService::class);
        $modules->method('isModuleActiveForTenant')->willReturn($active);

        return new ReportingPlanner(static fn (): ModuleConfigurationService => $modules);
    }
}
