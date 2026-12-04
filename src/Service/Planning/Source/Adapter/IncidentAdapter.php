<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\Incident;
use App\Entity\Tenant;
use App\Enum\IncidentStatus;
use App\Repository\IncidentRepository;
use App\Service\IncidentSlaConfigResolver;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Planning\Source\SourceAdapter;
use DateTimeImmutable;
use DateTimeInterface;

/**
 * SourceAdapter for Incident (ISO 27001 A.5.24–A.5.28, NIS2 Art. 23).
 *
 * Deadline       : detectedAt + the organisation's resolution SLA for the
 *                  incident's severity (Admin > Incident-SLA, "Lösung"), when set.
 *                  Without a resolution SLA an open incident has no deadline of
 *                  its own; the statutory reporting deadlines are sources of their own.
 * Escalation     : once the escalation SLA ("Eskalation") has passed and the
 *                  incident is still open, ISB and CISO are kept informed besides
 *                  the responsible person (ISO 27001 A.5.26).
 * Terminal statuses: Resolved, Closed
 *   (InResolution is intentionally NOT terminal — the incident is still
 *    being worked; only Resolved + Closed signal that all immediate
 *    response obligations have been met)
 */
final class IncidentAdapter implements SourceAdapter, ProbesExistence
{
    use FindsOpenByStatus;

    /** @var list<IncidentStatus> end states: nothing left to do */
    private const array COMPLETED = [IncidentStatus::Resolved, IncidentStatus::Closed];
    public function __construct(
        private readonly IncidentRepository $repository,
        private readonly ?IncidentSlaConfigResolver $slaResolver = null,
    ) {
    }

    public function slug(): string
    {
        return 'incident';
    }

    public function label(): string
    {
        return 'Sicherheitsvorfall';
    }

    public function requiredModule(): ?string
    {
        return null;
    }

    /** @return iterable<Incident> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->findNotInStatus($this->repository, $tenant, array_map(static fn (IncidentStatus $s): string => $s->value, self::COMPLETED));
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof Incident);
        $hours = $this->slaHours($item, 'resolution');
        $detectedAt = $item->getDetectedAt();
        if ($hours === null || !$detectedAt instanceof DateTimeInterface) {
            // No resolution SLA: an open incident has no deadline of its own; the statutory
            // reporting deadlines (NIS-2, GDPR) are sources of their own.
            return null;
        }

        return DateTimeImmutable::createFromInterface($detectedAt)->modify(sprintf('+%d hours', $hours));
    }

    /**
     * The organisation's SLA hours for the incident's severity ('resolution' or 'escalation'),
     * null when none is set.
     */
    private function slaHours(Incident $item, string $kind): ?int
    {
        $tenant = $item->getTenant();
        $severity = $item->getSeverity();
        if (!$this->slaResolver instanceof IncidentSlaConfigResolver || !$tenant instanceof Tenant || $severity === null) {
            return null;
        }
        $view = $this->slaResolver->resolveFor($tenant, $severity->value);
        $hours = $kind === 'resolution' ? $view->resolutionHours : $view->escalationHours;

        return $hours !== null && $hours > 0 ? $hours : null;
    }

    private function isEscalated(Incident $item): bool
    {
        $hours = $this->slaHours($item, 'escalation');
        $detectedAt = $item->getDetectedAt();
        if ($hours === null || !$detectedAt instanceof DateTimeInterface || $this->isCompleted($item)) {
            return false;
        }

        return DateTimeImmutable::createFromInterface($detectedAt)->modify(sprintf('+%d hours', $hours))
            <= new DateTimeImmutable();
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof Incident);
        return $item->getTitle() ?? '#' . $item->getId();
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof Incident);
        return in_array($item->getStatus(), self::COMPLETED, true);
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof Incident);
        return (int) $item->getId();
    }

    /** @return iterable<Incident> */
    public function findOpen(Tenant $tenant): iterable
    {
        return $this->findConvertible($tenant);
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(Incident::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof Incident;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof Incident);

        $responsibility = Responsibility::holders($item->getResponsiblePerson())
            ->orRoles('ROLE_ISB', 'ROLE_CISO');

        return $this->isEscalated($item)
            ? $responsibility->alsoInform('ROLE_ISB', 'ROLE_CISO')
            : $responsibility;
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof Incident);

        return new RecordLink('app_incident_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'incidents_open_assigned', leadDays: null, normReference: 'ISO 27001 A.5.24–5.26');
    }
}
