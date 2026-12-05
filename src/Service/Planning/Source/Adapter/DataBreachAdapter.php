<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\DataBreach;
use App\Entity\Tenant;
use App\Enum\DataBreachStatus;
use App\Repository\DataBreachRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\PreloadsPeople;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Planning\Source\SourceAdapter;
use DateTimeInterface;

/**
 * SourceAdapter for Data Breaches (GDPR Art. 33/34, NIS2 Art. 23).
 *
 * Deadline field : derived — detectedAt + 72 hours (GDPR Art. 33 supervisory
 *                  authority notification window).
 * Terminal statuses: AuthorityNotified, SubjectsNotified, Closed
 *   (Draft, UnderAssessment still require immediate action)
 */
final class DataBreachAdapter implements SourceAdapter, PreloadsPeople, ProbesExistence
{
    public function __construct(
        private readonly DataBreachRepository $repository,
    ) {
    }

    public function slug(): string
    {
        return 'data_breach';
    }

    public function label(): string
    {
        return 'Datenpanne';
    }

    public function requiredModule(): string
    {
        return 'privacy';
    }

    /** @return iterable<DataBreach> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->repository->findConvertibleForTenant($tenant);
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof DataBreach);
        // Working the breach has no deadline of its own; the GDPR Art. 33
        // 72 h notification is a reporting duty (ReportingDutySource).
        return null;
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof DataBreach);
        return $item->getTitle() ?? '#' . $item->getId();
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof DataBreach);
        return in_array($item->getStatusEnum(), [
            DataBreachStatus::AuthorityNotified,
            DataBreachStatus::SubjectsNotified,
            DataBreachStatus::Closed,
        ], true);
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof DataBreach);
        return (int) $item->getId();
    }

    /** @return iterable<DataBreach> */
    public function findOpen(Tenant $tenant): iterable
    {
        return $this->findConvertible($tenant);
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(DataBreach::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof DataBreach;
    }

    /** What responsibleOf() reads; the reporting-duty source reads the same slots of the same breaches. */
    public const array PEOPLE = [
        'assessor', 'assessorPerson', 'dataProtectionOfficer', 'dataProtectionOfficerPerson',
        'assessorDeputyPersons', 'dataProtectionOfficerDeputyPersons',
    ];

    /** @return list<string> */
    public function peopleCollections(): array
    {
        return self::PEOPLE;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof DataBreach);

        return Responsibility::holders(
            $item->getAssessor(),
            $item->getAssessorPerson(),
            $item->getDataProtectionOfficer(),
            $item->getDataProtectionOfficerPerson(),
        )
            ->withDeputies(...$item->getAssessorDeputyPersons(), ...$item->getDataProtectionOfficerDeputyPersons())
            ->orRoles('ROLE_DPO');
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof DataBreach);

        return new RecordLink('app_data_breach_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'data_breaches_open', leadDays: null, normReference: 'DSGVO Art. 33/34');
    }
}
