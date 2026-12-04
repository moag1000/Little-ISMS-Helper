<?php

declare(strict_types=1);

namespace App\Service\Planning\Source\Adapter;

use App\Entity\ManagementReview;
use App\Entity\Tenant;
use App\Enum\ManagementReviewStatus;
use App\Repository\ManagementReviewRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\ExistenceProbe;
use App\Service\Deadline\ProbesExistence;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Planning\Source\SourceAdapter;
use DateTimeInterface;

/**
 * SourceAdapter for ManagementReview (ISO 27001 Clause 9.3).
 *
 * Deadline field : reviewDate (the scheduled review date)
 * Terminal statuses: completed
 *   (ManagementReviewStatus has three cases: planned, completed, follow_up_required.
 *    Only "completed" is terminal — "follow_up_required" still demands action.)
 */
final class ManagementReviewAdapter implements SourceAdapter, ProbesExistence
{
    use FindsOpenByStatus;

    /** End state: the review is held and closed. */
    private const string COMPLETED = ManagementReviewStatus::Completed->value;
    public function __construct(
        private readonly ManagementReviewRepository $repository,
    ) {
    }

    public function slug(): string
    {
        return 'management_review';
    }

    public function label(): string
    {
        return 'Management-Review';
    }

    /** The record page lives in this module; with it off the reminder would open a "module off" page (W6). */
    public function requiredModule(): string
    {
        return 'reviews';
    }

    /** @return iterable<ManagementReview> */
    public function findConvertible(Tenant $tenant): iterable
    {
        return $this->findNotInStatus($this->repository, $tenant, [self::COMPLETED]);
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        assert($item instanceof ManagementReview);
        return $item->getReviewDate();
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof ManagementReview);
        return $item->getTitle() ?? '#' . $item->getId();
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof ManagementReview);
        return $item->getStatus() === self::COMPLETED;
    }

    public function ownsRecurrence(): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof ManagementReview);
        return (int) $item->getId();
    }

    /** @return iterable<ManagementReview> */
    public function findOpen(Tenant $tenant): iterable
    {
        return $this->findConvertible($tenant);
    }

    public function existenceProbe(): ExistenceProbe
    {
        return new ExistenceProbe(ManagementReview::class);
    }

    public function supports(object $item): bool
    {
        return $item instanceof ManagementReview;
    }

    public function responsibleOf(object $item): Responsibility
    {
        assert($item instanceof ManagementReview);

        // The ISB prepares the review; top management holds it (ISO 27001 9.3.1)
        // and is told when it comes up.
        return Responsibility::holders($item->getReviewedBy(), $item->getReviewedByPerson())
            ->orRoles('ROLE_ISB', 'ROLE_CISO')
            ->alsoInform('ROLE_TOP_MGMT');
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof ManagementReview);

        return new RecordLink('app_management_review_show', ['id' => (int) $item->getId()]);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'management_review_upcoming', leadDays: 90, normReference: 'ISO 27001 9.3');
    }
}
