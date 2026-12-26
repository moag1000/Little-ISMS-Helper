<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Control;
use App\Entity\Document;
use App\Entity\Risk;
use App\Entity\Supplier;
use App\Service\Review\PeriodicReviewService;
use App\Enum\SupplierStatus;
use App\Service\TenantContext;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `review_due_count('risk'|'control'|'document'|'supplier')` — number of the
 * current organisation's records whose periodic review is due (rule:
 * {@see PeriodicReviewService::isDue()}). Feeds the "Review fällig" chip of
 * the four lists that offer the bulk action "Review bestätigen".
 */
final class PeriodicReviewExtension
{
    private const array TYPES = [
        'risk' => Risk::class,
        'control' => Control::class,
        'document' => Document::class,
        'supplier' => Supplier::class,
    ];

    /** @var array<string, int> */
    private array $cache = [];

    public function __construct(
        private readonly PeriodicReviewService $periodicReviewService,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
    ) {
    }

    #[AsTwigFunction('review_due_count')]
    public function dueCount(string $type): int
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $class = self::TYPES[$type] ?? null;
        if ($tenant === null || $class === null) {
            return 0;
        }
        $key = $type . ':' . $tenant->getId();

        return $this->cache[$key] ??= $this->countDue($class, $tenant);
    }

    /** The rule of {@see PeriodicReviewService::isDue()} counted in SQL (risk + document rule: `applyDue()`). */
    private function countDue(string $class, \App\Entity\Tenant $tenant): int
    {
        $list = ListQuery::of($this->entityManager->getRepository(\App\Util\Param::classString($class))->createQueryBuilder('x'))->tenants([$tenant]);
        $today = new \DateTime('today');
        match ($class) {
            Risk::class, Document::class => $this->periodicReviewService->applyDue($list, $class, true, $today),
            Control::class => $list->where(
                '(x.applicable IS NULL OR x.applicable = true) AND (x.lastReviewDate IS NULL OR x.nextReviewDate < :today)',
                ['today' => $today],
            ),
            default => $list->where(
                'x.status IN (:statuses) AND ((x.lastSecurityAssessment IS NULL AND x.status = :active) OR x.nextAssessmentDate < :today)',
                ['statuses' => [SupplierStatus::Active->value, SupplierStatus::Evaluation->value], 'active' => SupplierStatus::Active->value, 'today' => $today],
            ),
        };

        return $list->countWhere();
    }
}
