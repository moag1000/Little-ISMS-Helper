<?php

declare(strict_types=1);

namespace App\Tests\Service\Notification;

use App\Entity\Notification\NotificationChannel;
use App\Entity\Notification\NotificationDelivery;
use App\Entity\Notification\NotificationRule;
use App\Repository\Notification\NotificationDeliveryRepository;
use App\Service\Notification\Channel\EmailChannel;
use App\Service\Notification\Channel\WebhookChannel;
use App\Service\Notification\NotificationRetrier;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
final class NotificationRetrierTest extends TestCase
{
    private NotificationDeliveryRepository&MockObject $repo;
    private EmailChannel&MockObject $email;
    private NotificationRetrier $retrier;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(NotificationDeliveryRepository::class);
        $this->email = $this->createMock(EmailChannel::class);
        $this->retrier = new NotificationRetrier(
            $this->repo,
            $this->email,
            $this->createMock(WebhookChannel::class),
            $this->createMock(EntityManagerInterface::class),
        );
    }

    #[Test]
    public function aDeliveryWaitsUntilItsBackoffIsOver(): void
    {
        $delivery = $this->waiting();
        $this->repo->method('findRetrying')->willReturn([$delivery]);
        $this->email->expects(self::never())->method('deliver');

        $result = $this->retrier->run($delivery->nextAttemptAt()->modify('-1 minute'));

        self::assertSame(['sent' => 0, 'failed' => 0, 'waiting' => 1], $result);
        self::assertSame(NotificationDelivery::STATUS_RETRYING, $delivery->getStatus());
    }

    #[Test]
    public function aDueDeliveryIsSentAndLosesItsSnapshot(): void
    {
        $delivery = $this->waiting();
        $this->repo->method('findRetrying')->willReturn([$delivery]);
        $this->email->expects(self::once())->method('deliver')
            ->willReturnCallback(static fn ($r, $c, NotificationDelivery $d) => $d->markSent([]));

        $result = $this->retrier->run($delivery->nextAttemptAt()->modify('+1 minute'));

        self::assertSame(['sent' => 1, 'failed' => 0, 'waiting' => 0], $result);
        self::assertSame(NotificationDelivery::STATUS_SENT, $delivery->getStatus());
        self::assertNull($delivery->getPayload(), 'no record data stays in the row');
    }

    #[Test]
    public function theLastFailedAttemptEndsAsFailedForGood(): void
    {
        $delivery = $this->waiting();
        $delivery->setRetries(count(NotificationDelivery::BACKOFF_MINUTES));
        $this->repo->method('findRetrying')->willReturn([$delivery]);
        $this->email->method('deliver')->willReturnCallback(
            static fn ($r, $c, NotificationDelivery $d) => $d->markRetryable('SMTP down', [], ['x' => 1]),
        );

        $result = $this->retrier->run($delivery->nextAttemptAt()->modify('+1 minute'));

        self::assertSame(['sent' => 0, 'failed' => 1, 'waiting' => 0], $result);
        self::assertSame(NotificationDelivery::STATUS_FAILED, $delivery->getStatus());
        self::assertNull($delivery->getPayload());
    }

    #[Test]
    public function aSwitchedOffChannelSendsNothing(): void
    {
        $delivery = $this->waiting();
        $delivery->getChannel()?->setIsActive(false);
        $this->repo->method('findRetrying')->willReturn([$delivery]);
        $this->email->expects(self::never())->method('deliver');

        $this->retrier->run($delivery->nextAttemptAt()->modify('+1 minute'));

        self::assertSame(NotificationDelivery::STATUS_FAILED, $delivery->getStatus());
        self::assertNull($delivery->getPayload());
    }

    #[Test]
    public function theWaitingTimeGrowsWithEveryAttempt(): void
    {
        $delivery = $this->waiting();
        $previous = 0;
        foreach (NotificationDelivery::BACKOFF_MINUTES as $i => $minutes) {
            $delivery->setRetries($i + 1);
            $wait = ($delivery->nextAttemptAt()->getTimestamp() - $delivery->getAttemptedAt()->getTimestamp()) / 60;
            self::assertSame((float) $minutes, (float) $wait);
            self::assertGreaterThan($previous, $wait);
            $previous = $wait;
        }
    }

    private function waiting(): NotificationDelivery
    {
        $channel = (new NotificationChannel())->setType(NotificationChannel::TYPE_EMAIL);
        $rule = new NotificationRule();
        $delivery = (new NotificationDelivery())->setRule($rule)->setChannel($channel);
        $delivery->markRetryable('SMTP down', [], ['title' => 'x']);

        return $delivery;
    }
}
