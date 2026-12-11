<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Entity\Control;
use App\Util\ImmutableDate;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImmutableDateTest extends TestCase
{
    #[Test]
    public function immutableValuePassesThroughUnchanged(): void
    {
        $date = new \DateTimeImmutable('2026-12-11');

        self::assertSame($date, ImmutableDate::of($date));
        self::assertNull(ImmutableDate::of(null));
    }

    #[Test]
    public function aMutableValueChangedLaterNoLongerReachesTheEntity(): void
    {
        $date = new \DateTime('2026-12-11');
        $control = new Control();
        $control->setNextReviewDate($date);

        $date->modify('+1 year'); // the caller keeps working with its object

        self::assertInstanceOf(\DateTimeImmutable::class, $control->getNextReviewDate());
        self::assertSame('2026-12-11', $control->getNextReviewDate()?->format('Y-m-d'));
    }
}
