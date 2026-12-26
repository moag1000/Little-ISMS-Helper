<?php

declare(strict_types=1);

namespace App\Service\Incident;

use App\Entity\DataBreach;
use App\Entity\Incident;
use App\Entity\Tenant;
use App\Enum\SlaDeadlineType;
use App\Service\ModuleConfigurationService;
use App\Util\LegalPeriod;
use DateTimeImmutable;
use DateTimeInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * The one place that answers "which reports are due for this incident or
 * data breach, and by when":
 *
 *  - NIS-2 Art. 23 (module nis2_dora, incident reportable per
 *    {@see Incident::requiresNis2Reporting()}): early warning 24 h, incident
 *    notification 72 h, final report one month after the notification;
 *    an intermediate report only when the CSIRT asked for one (Art. 23 (4) (c)).
 *  - DORA Art. 19 (module nis2_dora, financial entity, incident classified as
 *    major) with Delegated Regulation (EU) 2025/301 Art. 5: initial
 *    notification four hours after the classification as major and at the
 *    latest 24 hours after awareness (detectedAt); classified only after those
 *    24 hours, four hours after the classification (Art. 5 (2)). Intermediate
 *    report 72 h after the initial one, final report one month after the
 *    intermediate or the latest updated intermediate report (Art. 5 (1) (c)). Without a recorded classification time (incidents
 *    classified before S44) the 24-hour limit is the deadline.
 *  - GDPR Art. 33 (data breach that needs an authority notification): 72 h
 *    after the controller became aware (detectedAt).
 *
 *  - CRA Art. 14 (organisation is a manufacturer, incident assessed as an actively exploited vulnerability or a
 *    severe incident having an impact on the security of the product; no module, the flag on the organisation
 *    decides): early warning 24 h and notification 72 h after awareness (detectedAt); final report on a
 *    vulnerability 14 days after the corrective or mitigating measure is available (only once that is recorded),
 *    on a severe incident one month after the notification. The "without undue delay" of the Regulation stays
 *    the legal term; the hours are its outer limit ("in any event within").
 *
 * Each later stage is anchored on the actual earlier report, otherwise on the
 * earlier deadline. SLA monitors, My Day, reminders, dashboards and exports
 * read these duties instead of computing deadlines of their own.
 */
final readonly class ReportingPlanner
{
    public const string DORA_MAJOR = 'major_ict_incident';

    /** RTS 2025/301 Art. 5 (1) (a): the initial notification at the latest 24 hours after awareness. */
    public const int DORA_INITIAL_LATEST_HOURS = 24;

    /**
     * @param \Closure(): ModuleConfigurationService $modules resolved on use:
     *        the planner sits behind a Doctrine listener, and an eager module
     *        service would be pinned when Doctrine builds its listeners.
     */
    public function __construct(
        #[AutowireServiceClosure(ModuleConfigurationService::class)]
        private \Closure $modules,
    ) {
    }

    /** @return list<ReportingDuty> */
    public function dutiesFor(object $record): array
    {
        return match (true) {
            $record instanceof Incident => $this->forIncident($record),
            $record instanceof DataBreach => $this->forDataBreach($record),
            default => [],
        };
    }

    /** @return list<ReportingDuty> */
    public function forIncident(Incident $incident): array
    {
        $detectedAt = self::immutable($incident->getDetectedAt());
        $tenant = $incident->getTenant();
        if ($detectedAt === null || $tenant === null) {
            return [];
        }
        $cra = self::craDuties($incident, $tenant, $detectedAt);
        if (!($this->modules)()->isModuleActiveForTenant('nis2_dora', $tenant)) {
            return $cra;
        }

        $duties = [];
        if ($incident->requiresNis2Reporting()) {
            $early = $incident->getEarlyWarningDeadline();
            $notification = $incident->getDetailedNotificationDeadline();
            $final = $incident->getFinalReportDeadline();
            if ($early !== null && $notification !== null && $final !== null) {
                $duties[] = new ReportingDuty(SlaDeadlineType::Nis2EarlyWarning24h, $detectedAt, $early, $incident->getEarlyWarningReportedAt(), 'earlyWarningReportedAt');
                $duties[] = new ReportingDuty(SlaDeadlineType::Nis2Notification72h, $detectedAt, $notification, $incident->getDetailedNotificationReportedAt(), 'detailedNotificationReportedAt');
                $duties[] = new ReportingDuty(
                    SlaDeadlineType::Nis2FinalReport1mo,
                    $incident->getDetailedNotificationReportedAt() ?? $notification,
                    $final,
                    $incident->getFinalReportSubmittedAt(),
                    'finalReportSubmittedAt',
                );
            }
            // Art. 23 (4) (c): only when the CSIRT/authority asked for it.
            $requested = $incident->getNis2InterimRequestedAt();
            if ($requested !== null) {
                $duties[] = new ReportingDuty(
                    SlaDeadlineType::Nis2InterimOnRequest,
                    $requested,
                    $incident->getNis2InterimDueAt() ?? self::after($requested, SlaDeadlineType::Nis2InterimOnRequest),
                    $incident->getNis2InterimReportedAt(),
                    'nis2InterimReportedAt',
                );
            }
        }

        if (self::doraApplies($incident, $tenant)) {
            [$initialAnchor, $initial] = self::doraInitialDeadline($detectedAt, self::immutable($incident->getDoraMajorClassifiedAt()));
            $intermediateAnchor = $incident->getInitialReportSubmittedAt() ?? $initial;
            $intermediate = self::after($intermediateAnchor, SlaDeadlineType::DoraIntermediate72h);
            // RTS 2025/301 Art. 5 (1) (c): one month after the intermediate report or the latest updated one.
            $finalAnchor = $incident->getIntermediateReportSubmittedAt() ?? $intermediate;
            $updated = $incident->getDoraIntermediateUpdatedAt();
            if ($updated !== null && $updated > $finalAnchor) {
                $finalAnchor = $updated;
            }
            $duties[] = new ReportingDuty(SlaDeadlineType::DoraInitialNotification, $initialAnchor, $initial, $incident->getInitialReportSubmittedAt(), 'initialReportSubmittedAt');
            $duties[] = new ReportingDuty(SlaDeadlineType::DoraIntermediate72h, $intermediateAnchor, $intermediate, $incident->getIntermediateReportSubmittedAt(), 'intermediateReportSubmittedAt');
            $duties[] = new ReportingDuty(SlaDeadlineType::DoraFinalReport1mo, $finalAnchor, LegalPeriod::addMonths($finalAnchor, 1), $incident->getDoraFinalReportSubmittedAt(), 'doraFinalReportSubmittedAt');
        }

        return [...$duties, ...$cra];
    }

    /**
     * CRA Art. 14 (2) and (4): the reports of a manufacturer to the CSIRT and ENISA.
     *
     * @return list<ReportingDuty>
     */
    private static function craDuties(Incident $incident, Tenant $tenant, DateTimeImmutable $detectedAt): array
    {
        $kind = $incident->getCraKind();
        if (!$tenant->isCraManufacturer() || $kind === null) {
            return [];
        }
        $early = self::after($detectedAt, SlaDeadlineType::CraEarlyWarning24h);
        $notification = self::after($detectedAt, SlaDeadlineType::CraNotification72h);
        $duties = [
            new ReportingDuty(SlaDeadlineType::CraEarlyWarning24h, $detectedAt, $early, self::immutable($incident->getCraEarlyWarningReportedAt()), 'craEarlyWarningReportedAt'),
            new ReportingDuty(SlaDeadlineType::CraNotification72h, $detectedAt, $notification, self::immutable($incident->getCraNotificationReportedAt()), 'craNotificationReportedAt'),
        ];
        if ($kind === Incident::CRA_ACTIVELY_EXPLOITED_VULNERABILITY) {
            // (2) (c): no deadline before the measure exists — the duty appears when it is recorded.
            $measure = self::immutable($incident->getCraMeasureAvailableAt());
            if ($measure !== null) {
                $duties[] = new ReportingDuty(SlaDeadlineType::CraFinalVulnerability14d, $measure, $measure->modify('+14 days'), self::immutable($incident->getCraFinalReportSubmittedAt()), 'craFinalReportSubmittedAt');
            }

            return $duties;
        }
        $anchor = self::immutable($incident->getCraNotificationReportedAt()) ?? $notification;
        $duties[] = new ReportingDuty(SlaDeadlineType::CraFinalIncident1mo, $anchor, LegalPeriod::addMonths($anchor, 1), self::immutable($incident->getCraFinalReportSubmittedAt()), 'craFinalReportSubmittedAt');

        return $duties;
    }

    /** @return list<ReportingDuty> */
    public function forDataBreach(DataBreach $breach): array
    {
        $detectedAt = self::immutable($breach->getDetectedAt());
        if ($detectedAt === null || !$breach->getRequiresAuthorityNotification()) {
            return [];
        }

        return [new ReportingDuty(
            SlaDeadlineType::GdprNotification72h,
            $detectedAt,
            self::after($detectedAt, SlaDeadlineType::GdprNotification72h),
            self::immutable($breach->getSupervisoryAuthorityNotifiedAt()),
            'supervisoryAuthorityNotifiedAt',
        )];
    }

    /** The duty of $type, or null when the record has none of that type. */
    public function duty(object $record, SlaDeadlineType $type): ?ReportingDuty
    {
        foreach ($this->dutiesFor($record) as $duty) {
            if ($duty->type === $type) {
                return $duty;
            }
        }

        return null;
    }

    private static function doraApplies(Incident $incident, Tenant $tenant): bool
    {
        return $tenant->getDoraEntityCategory() === Tenant::DORA_FINANCIAL_ENTITY
            && $incident->getIctIncidentClassification() === self::DORA_MAJOR;
    }

    /**
     * RTS 2025/301 Art. 5 (1) (a) and (2): four hours after the classification
     * as major, but no later than 24 hours after awareness; a classification
     * after those 24 hours gives four hours from the classification.
     *
     * @return array{DateTimeImmutable, DateTimeImmutable} anchor, deadline
     */
    private static function doraInitialDeadline(DateTimeImmutable $detectedAt, ?DateTimeImmutable $classifiedAt): array
    {
        $latest = $detectedAt->modify(sprintf('+%d hours', self::DORA_INITIAL_LATEST_HOURS));
        if ($classifiedAt === null) {
            return [$detectedAt, $latest];
        }
        $afterClassification = self::after($classifiedAt, SlaDeadlineType::DoraInitialNotification);

        return [$classifiedAt, $classifiedAt <= $latest ? min($afterClassification, $latest) : $afterClassification];
    }

    private static function after(DateTimeImmutable $anchor, SlaDeadlineType $type): DateTimeImmutable
    {
        return $anchor->modify(sprintf('+%d hours', $type->durationHours()));
    }

    private static function immutable(?DateTimeInterface $value): ?DateTimeImmutable
    {
        return $value === null ? null : DateTimeImmutable::createFromInterface($value);
    }
}
