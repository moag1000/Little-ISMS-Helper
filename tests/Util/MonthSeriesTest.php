<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Service\ManagementReportService;
use App\Service\RiskForecastService;
use App\Util\MonthSeries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;

/**
 * #1767: on the 29th to 31st a series built with `modify("-N months")` skipped a month and showed another twice.
 * The helper and the services that build month series are run with a clock on those days.
 */
final class MonthSeriesTest extends KernelTestCase
{
    private \Symfony\Component\Clock\ClockInterface $before;

    protected function setUp(): void
    {
        $this->before = Clock::get();
    }

    protected function tearDown(): void
    {
        Clock::set($this->before);
    }

    /** @return iterable<string, array{string}> */
    public static function endOfMonthDays(): iterable
    {
        foreach (['2026-12-31', '2026-10-31', '2026-03-31', '2026-03-29', '2028-03-30', '2026-01-31', '2026-05-31'] as $day) {
            yield $day => [$day];
        }
    }

    #[Test]
    #[DataProvider('endOfMonthDays')]
    public function everyMonthStandsOnceAndNoneIsMissing(string $day): void
    {
        $now = new \DateTimeImmutable($day . ' 10:00');
        $back = MonthSeries::startsBack($now, 14);
        $ahead = MonthSeries::startsAhead($now, 8);

        $keys = array_map(static fn (\DateTimeImmutable $d): string => $d->format('Y-m'), [...$back, ...$ahead]);
        self::assertCount(22, array_unique($keys), 'no month twice: ' . implode(' ', $keys));
        for ($i = 1; $i < count($keys); ++$i) {
            self::assertSame(
                (new \DateTimeImmutable($keys[$i - 1] . '-01'))->modify('+1 month')->format('Y-m'),
                $keys[$i],
                'no gap before ' . $keys[$i],
            );
        }
        self::assertSame($now->format('Y-m'), $back[13]->format('Y-m'), 'the series ends with the current month');
        self::assertSame('00:00:00', $back[0]->format('H:i:s'));
    }

    #[Test]
    public function theLabelFollowsTheLanguage(): void
    {
        $month = new \DateTimeImmutable('2026-12-01');
        self::assertSame('Dez. 2026', MonthSeries::label($month, 'de'));
        self::assertSame('Dec 2026', MonthSeries::label($month, 'en'));
    }

    #[Test]
    public function theForecastAndTheReportTrendRunThroughMonthEndWithoutGapsOrRepeats(): void
    {
        self::bootKernel();
        Clock::set(new MockClock('2026-12-31 10:00:00'));
        $container = static::getContainer();

        $forecast = $container->get(RiskForecastService::class)->getRiskForecast(6);
        $months = array_column([...$forecast['historical'], ...$forecast['forecast']], 'month');
        self::assertSame(
            ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12', '2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06'],
            $months,
        );

        $reports = $container->get(ManagementReportService::class);
        $tenant = $container->get(\App\Service\TenantContext::class);
        $trend = $tenant->runAs((new \App\Entity\Tenant())->setName('T')->setCode('t' . uniqid()), static fn () => $reports->getRiskTrendData(4));
        self::assertSame(['2026-09', '2026-10', '2026-11', '2026-12'], array_column($trend, 'month'));
        $incidents = $tenant->runAs((new \App\Entity\Tenant())->setName('T')->setCode('t' . uniqid()), static fn () => $reports->getIncidentTrendData(4));
        self::assertSame(['2026-09', '2026-10', '2026-11', '2026-12'], array_column($incidents, 'month'));
    }
}
