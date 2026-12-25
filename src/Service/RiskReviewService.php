<?php

declare(strict_types=1);

namespace App\Service;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeInterface;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Enum\RiskStatus;
use App\Repository\RiskRepository;
use App\Risk\RiskMatrixThresholds;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Risk Review Service
 *
 * Implements periodic risk review workflow as required by:
 * - ISO 27001:2022 Clause 6.1.3.d (Review and monitor risks)
 * - ISO 31000:2018 Section 6.6 (Monitoring and review)
 *
 * Features:
 * - Automatic review scheduling based on risk level
 * - Overdue review tracking
 * - Review interval enforcement
 */
final class RiskReviewService
{
    public function __construct(
        private readonly RiskRepository $riskRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Get review intervals (in days) based on risk level
     *
     * ISO 27001:2022 requires regular risk reviews:
     * - Critical risks: Quarterly (90 days)
     * - High risks: Semi-annually (180 days)
     * - Medium risks: Annually (365 days)
     * - Low risks: Bi-annually (730 days)
     *
     * @return array<string, int>
     */
    public function getReviewSchedule(): array
    {
        return [
            'critical' => 90,   // 3 months
            'high' => 180,      // 6 months
            'medium' => 365,    // 12 months
            'low' => 730,       // 24 months
        ];
    }

    /**
     * Get risks that are overdue for review
     *
     * Returns all risks that require periodic review
     * (RiskStatus::requiresPeriodicReview() — never closed ones) where:
     * - reviewDate is in the past, OR
     * - reviewDate is null (never reviewed — a separate rule of this
     *   dashboard list: a risk without any review date counts as overdue)
     *
     * @return array<Risk>
     */
    public function getOverdueReviews(Tenant $tenant): array
    {
        $queryBuilder = $this->riskRepository->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->andWhere('r.reviewDate < :today OR r.reviewDate IS NULL')
            ->andWhere('r.status IN (:reviewable)')
            ->setParameter('reviewable', RiskStatus::periodicReviewValues())
            ->setParameter('tenant', $tenant)
            ->setParameter('today', new DateTimeImmutable())
            ->orderBy('r.reviewDate', \SortDirection::Ascending);

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Get risks approaching review date (within next N days)
     *
     * @param int $daysAhead Number of days to look ahead (default: 30)
     * @return array<Risk>
     * @throws DateMalformedStringException
     */
    public function getUpcomingReviews(Tenant $tenant, int $daysAhead = 30): array
    {
        $today = new DateTimeImmutable();
        $futureDate = $today->modify("+{$daysAhead} days");

        $queryBuilder = $this->riskRepository->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->andWhere('r.reviewDate BETWEEN :today AND :futureDate')
            ->andWhere('r.status IN (:reviewable)')
            ->setParameter('reviewable', RiskStatus::periodicReviewValues())
            ->setParameter('tenant', $tenant)
            ->setParameter('today', $today)
            ->setParameter('futureDate', $futureDate)
            ->orderBy('r.reviewDate', \SortDirection::Ascending);

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Schedule next review date for a risk based on its level
     *
     * Automatically calculates and sets the next review date based on
     * {@see getReviewIntervalDays()}: the risk's own interval, else the
     * level-based schedule (probability × impact, RiskMatrixThresholds).
     *
     * @param bool $flush Whether to persist changes immediately
     * @throws DateMalformedStringException
     */
    public function scheduleNextReview(Risk $risk, bool $flush = true): DateTimeInterface
    {
        $riskLevel = $this->getRiskLevel($risk);
        $interval = $this->getReviewIntervalDays($risk);

        $nextReview = new DateTimeImmutable()->modify("+{$interval} days");
        $risk->setReviewDate($nextReview);

        if ($flush) {
            $this->entityManager->flush();
        }

        $this->logger->info('Scheduled next review for risk', [
            'risk_id' => $risk->getId(),
            'risk_title' => $risk->getTitle(),
            'risk_level' => $riskLevel,
            'interval_days' => $interval,
            'next_review' => $nextReview->format('Y-m-d'),
        ]);

        return $nextReview;
    }

    /**
     * Review interval of one risk in days: the risk's own interval
     * (Risk::$reviewIntervalDays) when set, otherwise the level-based
     * schedule of {@see getReviewSchedule()}.
     */
    public function getReviewIntervalDays(Risk $risk): int
    {
        $own = $risk->getReviewIntervalDays();
        if ($own !== null && $own > 0) {
            return $own;
        }

        return $this->getReviewSchedule()[$this->getRiskLevel($risk)] ?? 365;
    }

    /**
     * Determine risk level based on risk score.
     * Delegates to the SSoT {@see RiskMatrixThresholds::classify()}.
     *
     * @return string 'critical'|'high'|'medium'|'low'
     */
    private function getRiskLevel(Risk $risk): string
    {
        $score = ($risk->getProbability() ?? 1) * ($risk->getImpact() ?? 1);

        return RiskMatrixThresholds::classify($score, $risk->getTenant());
    }

    /**
     * Get review statistics for a tenant
     *
     * Returns:
     * - total: Total risks requiring review
     * - overdue: Number of overdue reviews
     * - upcoming_30: Reviews due in next 30 days
     * - upcoming_7: Reviews due in next 7 days
     * - never_reviewed: Risks without review date that require periodic review
     *   (closed risks are not counted)
     *
     * @return array<string, int>
     * @throws DateMalformedStringException
     */
    public function getReviewStatistics(Tenant $tenant): array
    {
        $totalRisks = $this->riskRepository->count(['tenant' => $tenant]);
        $overdueReviews = $this->getOverdueReviews($tenant);
        $upcoming30 = $this->getUpcomingReviews($tenant, 30);
        $upcoming7 = $this->getUpcomingReviews($tenant, 7);

        $neverReviewed = $this->riskRepository->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->where('r.tenant = :tenant')
            ->andWhere('r.reviewDate IS NULL')
            ->andWhere('r.status IN (:reviewable)')
            ->setParameter('reviewable', RiskStatus::periodicReviewValues())
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'total' => $totalRisks,
            'overdue' => count($overdueReviews),
            'upcoming_30' => count($upcoming30),
            'upcoming_7' => count($upcoming7),
            'never_reviewed' => (int) $neverReviewed,
        ];
    }

    /**
     * Bulk schedule reviews for all risks without review date that require periodic
     * review (RiskStatus::requiresPeriodicReview() — closed risks are left alone)
     *
     * Useful for initial setup or after importing risks
     *
     * @return int Number of risks scheduled
     * @throws DateMalformedStringException
     */
    public function bulkScheduleReviews(Tenant $tenant): int
    {
        $risks = $this->riskRepository->createQueryBuilder('r')
            ->where('r.tenant = :tenant')
            ->andWhere('r.reviewDate IS NULL')
            ->andWhere('r.status IN (:reviewable)')
            ->setParameter('reviewable', RiskStatus::periodicReviewValues())
            ->setParameter('tenant', $tenant)
            ->getQuery()
            ->getResult();

        $count = 0;
        foreach ($risks as $risk) {
            $this->scheduleNextReview($risk, false);
            $count++;
        }

        $this->entityManager->flush();

        $this->logger->info('Bulk scheduled reviews', [
            'tenant_id' => $tenant->getId(),
            'risks_scheduled' => $count,
        ]);

        return $count;
    }
}
