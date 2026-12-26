<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\DataSubjectRequest;
use App\Entity\Tenant;
use App\Repository\DataSubjectRequestRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Planning\Source\SourceAdapter;
use DateTimeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SourceAdapter for GDPR Data Subject Requests (Art. 12–22 GDPR).
 *
 * Deadline field : extendedDeadlineAt ?? deadlineAt — Art. 12(3) 30-day response deadline (or the extension),
 *                  auto-calculated from receivedAt on pre-persist.
 * Terminal statuses: completed, rejected
 *   (received, identity_verification, in_progress, extended still require action)
 */
final class DataSubjectRequestAdapter implements SourceAdapter, ProbesExistence
{
    public function __construct(
        private readonly DataSubjectRequestRepository $repository,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function slug(): string
    {
        return 'dsr';
    }

    public function label(): string
    {
        return 'Betroffenenantrag (DSR)';
    }

    public function requiredModule(): string
    {
        return 'privacy';
    }

    /** @return iterable<DataSubjectRequest> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->repository->findConvertibleForTenant($tenant);
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof DataSubjectRequest);
        // Art. 12(3) extension: once extended, the reminder runs on the new date.
        return $item->getEffectiveDeadline();
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof DataSubjectRequest);
        $type = (string) $item->getRequestType();
        $key = 'dsr.type.' . $type;
        $label = $this->translator->trans($key, [], 'data_subject_request');

        return sprintf('%s #%d', $label === '' || $label === $key ? $type : $label, (int) $item->getId());
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof DataSubjectRequest);
        return in_array($item->getStatus(), ['completed', 'rejected'], true);
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof DataSubjectRequest);
        return (int) $item->getId();
    }

    /** @return iterable<DataSubjectRequest> */
    public function findOpen(Tenant $tenant): iterable
    {
        return $this->findConvertible($tenant);
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(DataSubjectRequest::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof DataSubjectRequest;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof DataSubjectRequest);

        return Responsibility::holders($item->getAssignedTo(), $item->getAssignedPerson())
            ->withDeputies($item->getDpoPerson())
            ->orRoles('ROLE_DPO');
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof DataSubjectRequest);

        return new RecordLink('app_data_subject_request_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        // urgentHours: the urgent mail goes out three days before the answer is
        // due, whatever the digest setting (an Art. 12 deadline missed is a breach).
        return new DeadlineProfile(bucket: 'dsrs', leadDays: null, normReference: 'DSGVO Art. 12 Abs. 3', urgentHours: 72);
    }
}
