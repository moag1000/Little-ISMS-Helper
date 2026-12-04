<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\Risk;
use App\Entity\Tenant;
use App\Enum\RiskStatus;
use App\Repository\RiskRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Planning\Source\SourceAdapter;
use DateTimeInterface;

/**
 * SourceAdapter for Risk acceptance expiry (ISO 27001 Cl. 8.3 / ISO 27005).
 *
 * Deadline field : acceptanceExpiryDate — the date until which the risk
 *                  acceptance is formally valid. After this date the acceptance
 *                  must be re-evaluated by the risk owner.
 * Convertible  : risks with treatmentStrategy = Accept AND acceptanceExpiryDate set
 * Terminal      : status in [Closed, Monitored] — risks that are no longer in
 *                 an active accept cycle do not need a planning action.
 */
final class RiskTreatmentAdapter implements SourceAdapter, ProbesExistence
{
    public function __construct(
        private readonly RiskRepository $repository,
    ) {
    }

    public function slug(): string
    {
        return 'risk_treatment';
    }

    public function label(): string
    {
        return 'Risikoakzeptanz (Ablauf)';
    }

    /** The record page lives in this module; with it off the reminder would open a "module off" page (W6). */
    public function requiredModule(): string
    {
        return 'risks';
    }

    /** @return iterable<Risk> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->repository->findConvertibleForTenant($tenant);
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof Risk);
        return $item->getAcceptanceExpiryDate();
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof Risk);
        return $item->getTitle() ?? '#' . $item->getId();
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof Risk);
        return in_array($item->getStatus(), [
            RiskStatus::Closed,
            RiskStatus::Monitored,
        ], true);
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof Risk);
        return (int) $item->getId();
    }

    /** @return iterable<Risk> */
    public function findOpen(Tenant $tenant): iterable
    {
        foreach ($this->findConvertible($tenant) as $item) {
            if ($this->dueDateOf($item) !== null) {
                yield $item; // no date, no duty to remind of
            }
        }
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(Risk::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof Risk;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof Risk);

        return Responsibility::holders($item->getRiskOwner(), $item->getRiskOwnerPerson())
            ->withDeputies(...$item->getRiskOwnerDeputyPersons())
            ->orRoles('ROLE_RISK_MANAGER');
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof Risk);

        return new RecordLink('app_risk_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'risk_acceptance_expiring', leadDays: 30, normReference: 'ISO 27001 6.1.3 f');
    }
}
