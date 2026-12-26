<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\PostUpdateSubscriber;
use App\Service\Update\PostUpdateRunner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * The first request after a deploy may start the update run, but not in the middle of a rollout:
 * not while rollout files are still being written, and not at all when the operator's script runs it itself.
 */
final class PostUpdateSubscriberTest extends TestCase
{
    #[Test]
    public function theRunStartsWhenDueAndTheCodeHasSettled(): void
    {
        $runner = $this->runner(due: true, moving: false);
        $runner->expects(self::once())->method('run')->with('first_request');

        $this->subscriber($runner)($this->event());
    }

    #[Test]
    public function aRolloutInProgressDoesNotStartTheRun(): void
    {
        $runner = $this->runner(due: true, moving: true);
        $runner->expects(self::never())->method('run');

        $this->subscriber($runner)($this->event());
    }

    #[Test]
    public function theSwitchOffKeepsTheRequestOutOfTheUpdate(): void
    {
        $runner = $this->runner(due: true, moving: false);
        $runner->expects(self::never())->method('run');

        $this->subscriber($runner, onRequest: false)($this->event());
    }

    #[Test]
    public function nothingDueMeansNothingStarts(): void
    {
        $runner = $this->runner(due: false, moving: false);
        $runner->expects(self::never())->method('run');

        $this->subscriber($runner)($this->event());
    }

    private function runner(bool $due, bool $moving): PostUpdateRunner&\PHPUnit\Framework\MockObject\MockObject
    {
        $runner = $this->createMock(PostUpdateRunner::class);
        $runner->method('isDue')->willReturn($due);
        $runner->method('codeChangedWithin')->willReturn($moving);

        return $runner;
    }

    private function subscriber(PostUpdateRunner $runner, bool $onRequest = true): PostUpdateSubscriber
    {
        return new PostUpdateSubscriber($runner, new NullLogger(), 'prod', $onRequest, 'fpm-fcgi');
    }

    private function event(): TerminateEvent
    {
        return new TerminateEvent($this->createStub(HttpKernelInterface::class), Request::create('/'), new Response());
    }
}
