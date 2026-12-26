<?php

declare(strict_types=1);
// @em-write-allowed: one assessment or report timestamp per action; audit log and SLA sync run in Doctrine listeners.

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Incident;
use App\Security\Voter\RecordResponsibleVoter;
use App\Service\AuditLogger;
use App\Enum\SlaDeadlineType;
use App\Service\Incident\ReportingPlanner;
use App\Util\InputDate;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Reporting duties of an incident (NIS-2 Art. 23, DORA Art. 19, CRA Art. 14):
 *  - the organisation's assessment whether the incident is reportable
 *    (NIS-2 leaves that judgement to the entity; the tool only pre-checks),
 *  - "mark as reported" for each report, which closes its SLA clock,
 *  - the time of the DORA classification as major, which the save stamps and
 *    this controller only corrects to an earlier time, with a reason.
 * The CRA routes carry no module: the manufacturer flag of the organisation decides (the planner returns no CRA duty
 * without it), so "mark as reported" is shared and the planner is its only gate.
 * The changes are ordinary entity updates: the audit log and the SLA
 * monitor sync pick them up.
 */
final class IncidentReportingController extends AbstractController
{
    /** A given time this close to the server's now is clock skew, not back-dating. */
    public const int BACKDATE_TOLERANCE_SECONDS = 900;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ReportingPlanner $planner,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('/incident/{id}/reporting/assess', name: 'app_incident_reporting_assess', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[RequiresModule('nis2_dora')]
    #[IsGranted('ROLE_MANAGER')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function assess(Request $request, Incident $incident): RedirectResponse
    {
        $incident->setNotificationRequired($request->request->getBoolean('reportable'));
        $this->entityManager->flush();
        $this->addFlash('success', $incident->isNotificationRequired()
            ? 'incident.flash.assessed_reportable'
            : 'incident.flash.assessed_not_reportable');

        return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => 'nis2-reporting']);
    }

    /**
     * NIS-2 Art. 23 (4) (c): record that the CSIRT/authority asked for an
     * intermediate report, with the date it names. From then on the report is
     * a duty with a deadline like the others.
     */
    #[Route('/incident/{id}/reporting/interim-request', name: 'app_incident_reporting_interim', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[RequiresModule('nis2_dora')]
    #[IsGranted('ROLE_MANAGER')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function requestInterim(Request $request, Incident $incident): RedirectResponse
    {
        if (!$incident->requiresNis2Reporting()) {
            throw new NotFoundHttpException('The incident has no NIS-2 reporting duty.');
        }
        $due = InputDate::parse($request->request->get('due_at'));
        $incident->setNis2InterimRequestedAt($incident->getNis2InterimRequestedAt() ?? new DateTimeImmutable());
        $incident->setNis2InterimDueAt($due);
        $this->entityManager->flush();
        $this->addFlash('success', 'incident.flash.interim_requested');

        return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => 'nis2-reporting']);
    }

    /**
     * CRA Art. 14: the manufacturer's assessment whether the incident is an actively exploited vulnerability (1), a
     * severe incident having an impact on the security of the product (3) or neither. Only for manufacturers, and
     * not changed once a report is recorded: the reports belong to the kind they were made for.
     */
    #[Route('/incident/{id}/reporting/cra-kind', name: 'app_incident_reporting_cra_kind', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function assessCra(Request $request, Incident $incident): RedirectResponse
    {
        if ($incident->getTenant()?->isCraManufacturer() !== true) {
            throw new NotFoundHttpException('The organisation is not a manufacturer under the Cyber Resilience Act.');
        }
        $kind = (string) $request->request->get('kind');
        $kind = $kind === '' ? null : $kind;
        if ($kind !== null && !in_array($kind, Incident::CRA_KINDS, true)) {
            throw new NotFoundHttpException('Unknown CRA kind.');
        }
        $reported = $incident->getCraEarlyWarningReportedAt() ?? $incident->getCraNotificationReportedAt() ?? $incident->getCraFinalReportSubmittedAt();
        if ($reported !== null && $kind !== $incident->getCraKind()) {
            $this->addFlash('danger', 'incident.flash.cra_kind_locked');
        } else {
            $incident->setCraKind($kind);
            $this->entityManager->flush();
            $this->addFlash('success', 'incident.flash.cra_kind_saved');
        }

        return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => 'cra-reporting']);
    }

    /**
     * CRA Art. 14 (2) (c): the time a corrective or mitigating measure for the vulnerability became available. The
     * 14-day final report counts from it, so it is not in the future and not before awareness; a correction later
     * than a recorded value would move the deadline out and is refused.
     */
    #[Route('/incident/{id}/reporting/cra-measure', name: 'app_incident_reporting_cra_measure', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'incident')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function recordCraMeasure(Request $request, Incident $incident): RedirectResponse
    {
        if ($incident->getTenant()?->isCraManufacturer() !== true || $incident->getCraKind() !== Incident::CRA_ACTIVELY_EXPLOITED_VULNERABILITY) {
            throw new NotFoundHttpException('The incident is not an actively exploited vulnerability of a manufacturer.');
        }
        $at = InputDate::parse($request->request->get('measure_at'));
        $old = $incident->getCraMeasureAvailableAt();
        $detected = $incident->getDetectedAt();
        if ($at === null || $at > new DateTimeImmutable() || ($detected !== null && $at < $detected) || ($old !== null && $at > $old)) {
            $this->addFlash('danger', 'incident.flash.cra_measure_invalid');
        } else {
            $incident->setCraMeasureAvailableAt($at);
            $this->entityManager->flush();
            $this->addFlash('success', 'incident.flash.cra_measure_saved');
        }

        return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => 'cra-reporting']);
    }

    /**
     * S12: the only way a report time gets onto the incident (the form shows it
     * read-only). Without a time it is the server's now. A time that lies more than
     * BACKDATE_TOLERANCE_SECONDS before now is a back-dating (S34/R1): it needs the
     * reason (portal reference of the report), which is audit-logged with the actor
     * and the server time, because the deadline check counts this value as evidence.
     */
    #[Route('/incident/{id}/reporting/{field}/mark', name: 'app_incident_reporting_mark', requirements: ['id' => '\d+', 'field' => '[a-zA-Z]+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'incident')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function markReported(Request $request, Incident $incident, string $field): RedirectResponse
    {
        $fragment = str_starts_with($field, 'cra') ? 'cra-reporting' : 'nis2-reporting';
        $duty = null;
        foreach ($this->planner->forIncident($incident) as $candidate) {
            if ($candidate->field === $field) {
                $duty = $candidate;
            }
        }
        // RTS 2025/301 Art. 5 (1) (b)/(c): updated intermediate reports may follow the intermediate report any
        // number of times; the latest one anchors the final report.
        $intermediate = $this->planner->duty($incident, SlaDeadlineType::DoraIntermediate72h)?->reportedAt;
        $update = $field === 'doraIntermediateUpdatedAt' && $intermediate !== null;
        if ($duty === null) {
            if (!$update) {
                throw new NotFoundHttpException('No such reporting duty on this incident.');
            }
            $open = true;
        } else {
            $open = $update || $duty->reportedAt === null;
        }

        if ($open) {
            $now = new DateTimeImmutable();
            $given = InputDate::parse($request->request->get('reported_at'));
            $at = $given ?? $now;
            $detected = $incident->getDetectedAt();
            $earliest = $update ? max($intermediate, $incident->getDoraIntermediateUpdatedAt() ?? $intermediate) : null;
            if ($at > $now || ($detected !== null && $at < $detected) || ($earliest !== null && $at < $earliest)) {
                $this->addFlash('danger', 'incident.flash.reported_at_invalid');

                return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => $fragment]);
            }
            $backdatedBy = $now->getTimestamp() - $at->getTimestamp();
            $reason = null;
            if ($backdatedBy > self::BACKDATE_TOLERANCE_SECONDS) {
                $reason = trim((string) $request->request->get('backdate_reason'));
                if ($reason === '') {
                    $this->addFlash('danger', 'incident.flash.reported_at_reason_required');

                    return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => $fragment]);
                }
                $reason = mb_substr($reason, 0, 1000);
            }
            match ($field) {
                'earlyWarningReportedAt' => $incident->setEarlyWarningReportedAt($at),
                'detailedNotificationReportedAt' => $incident->setDetailedNotificationReportedAt($at),
                'finalReportSubmittedAt' => $incident->setFinalReportSubmittedAt($at),
                'initialReportSubmittedAt' => $incident->setInitialReportSubmittedAt($at),
                'intermediateReportSubmittedAt' => $incident->setIntermediateReportSubmittedAt($at),
                'doraFinalReportSubmittedAt' => $incident->setDoraFinalReportSubmittedAt($at),
                'nis2InterimReportedAt' => $incident->setNis2InterimReportedAt($at),
                'doraIntermediateUpdatedAt' => $incident->setDoraIntermediateUpdatedAt($at),
                'craEarlyWarningReportedAt' => $incident->setCraEarlyWarningReportedAt($at),
                'craNotificationReportedAt' => $incident->setCraNotificationReportedAt($at),
                'craFinalReportSubmittedAt' => $incident->setCraFinalReportSubmittedAt($at),
                default => throw new NotFoundHttpException('No such reporting duty on this incident.'),
            };
            $this->entityManager->flush();
            if ($reason !== null) {
                $this->auditLogger->logCustom(
                    'incident.report_backdated',
                    'Incident',
                    $incident->getId(),
                    null,
                    ['field' => $field, 'reported_at' => $at->format(DATE_ATOM), 'recorded_at' => $now->format(DATE_ATOM), 'reason' => $reason],
                    'Report time set before the server time (portal reference: ' . $reason . ')',
                );
            }
        }
        $this->addFlash('success', 'incident.flash.marked_reported');

        return $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => $fragment]);
    }

    /**
     * S44, RTS 2025/301 Art. 5: the DORA initial notification counts from the
     * classification as major, which the save stamps
     * ({@see \App\EventListener\DoraMajorClassificationStamper}). When the
     * classification was taken earlier than it was entered — or before the
     * stamp existed — the time is entered here: not in the future, not before
     * detection, never later than a recorded stamp (that would move the
     * deadline out), always with a reason, audit-logged with the old value.
     */
    #[Route('/incident/{id}/reporting/dora-classified-at', name: 'app_incident_reporting_classified', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[RequiresModule('nis2_dora')]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'incident')]
    #[IsCsrfTokenValid(new Expression('"incident_reporting_" ~ args["incident"].getId()'))]
    public function correctClassifiedAt(Request $request, Incident $incident): RedirectResponse
    {
        if ($incident->getIctIncidentClassification() !== ReportingPlanner::DORA_MAJOR) {
            throw new NotFoundHttpException('The incident is not classified as a major ICT-related incident.');
        }
        $back = $this->redirectToRoute('app_incident_show', ['id' => $incident->getId(), '_fragment' => 'dora-reporting']);
        $given = InputDate::parse($request->request->get('classified_at'));
        $reason = mb_substr(trim((string) $request->request->get('reason')), 0, 1000);
        $old = $incident->getDoraMajorClassifiedAt();
        $detected = $incident->getDetectedAt();
        $at = $given;
        if ($at === null || $at > new DateTimeImmutable() || ($detected !== null && $at < $detected) || ($old !== null && $at > $old)) {
            $this->addFlash('danger', 'incident.flash.classified_at_invalid');

            return $back;
        }
        if ($reason === '') {
            $this->addFlash('danger', 'incident.flash.classified_at_reason_required');

            return $back;
        }
        $incident->setDoraMajorClassifiedAt($at);
        $this->entityManager->flush();
        $this->auditLogger->logCustom(
            'incident.dora_classified_at_corrected',
            'Incident',
            $incident->getId(),
            ['dora_major_classified_at' => $old?->format(DATE_ATOM)],
            ['dora_major_classified_at' => $at->format(DATE_ATOM), 'reason' => $reason],
            'DORA classification time entered (' . $reason . ')',
        );
        $this->addFlash('success', 'incident.flash.classified_at_saved');

        return $back;
    }
}
