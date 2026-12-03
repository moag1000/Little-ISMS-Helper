<?php

declare(strict_types=1);

namespace App\Tests\Messenger;

use App\Messenger\ScheduledRunLockMiddleware;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Middleware\StackMiddleware;
use Symfony\Component\Scheduler\Messenger\ScheduledStamp;
use Symfony\Component\Scheduler\Trigger\TriggerInterface;

/**
 * W12: a scheduled task does not start while its previous run still holds the lock; a message nobody scheduled is not locked.
 */
final class ScheduledRunLockMiddlewareTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/lockmw_' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    #[Test]
    public function aScheduledMessageRunsAndReleasesItsLock(): void
    {
        $ran = 0;
        $envelope = $this->scheduled('app:backup:create');

        $this->middleware()->handle($envelope, $this->stack(static function () use (&$ran): void {
            ++$ran;
        }));
        $this->middleware()->handle($envelope, $this->stack(static function () use (&$ran): void {
            ++$ran;
        }));

        self::assertSame(2, $ran, 'After the first run finished the lock is free again.');
    }

    #[Test]
    public function aSecondRunOfTheSameTaskIsSkippedWhileTheFirstIsRunning(): void
    {
        $inner = 0;
        $envelope = $this->scheduled('app:backup:create');
        $middleware = $this->middleware();

        $middleware->handle($envelope, $this->stack(function () use ($middleware, $envelope, &$inner): void {
            // inside the first run: the same task fires again, another task does not collide
            $middleware->handle($envelope, $this->stack(static function () use (&$inner): void {
                $inner += 1;
            }));
            $middleware->handle($this->scheduled('app:kpi-snapshot'), $this->stack(static function () use (&$inner): void {
                $inner += 10;
            }));
        }));

        self::assertSame(10, $inner, 'The overlapping run of the same task is skipped, a different task runs.');
    }

    #[Test]
    public function aMessageWithoutSchedulerStampIsNotLocked(): void
    {
        $inner = 0;
        $plain = new Envelope(new RunCommandMessage('app:backup:create'));
        $middleware = $this->middleware();

        $middleware->handle($this->scheduled('app:backup:create'), $this->stack(function () use ($middleware, $plain, &$inner): void {
            $middleware->handle($plain, $this->stack(static function () use (&$inner): void {
                ++$inner;
            }));
        }));

        self::assertSame(1, $inner);
    }

    private function middleware(): ScheduledRunLockMiddleware
    {
        return new ScheduledRunLockMiddleware($this->dir, new NullLogger());
    }

    private function scheduled(string $command): Envelope
    {
        return new Envelope(new RunCommandMessage($command), [new ScheduledStamp(new \Symfony\Component\Scheduler\Generator\MessageContext('default', 'id', $this->createStub(TriggerInterface::class), new \DateTimeImmutable()))]);
    }

    private function stack(callable $work): StackInterface
    {
        return new StackMiddleware(new class ($work) implements MiddlewareInterface {
            /** @param callable(): void $work */
            public function __construct(private $work)
            {
            }

            public function handle(Envelope $envelope, StackInterface $stack): Envelope
            {
                ($this->work)();

                return $envelope;
            }
        });
    }
}
