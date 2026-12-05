<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\OptimisticLockSubscriber;
use Doctrine\ORM\OptimisticLockException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class OptimisticLockSubscriberTest extends TestCase
{
    private function handle(Request $request, \Throwable $e): array
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturn('stale');
        $session = new Session(new MockArraySessionStorage());
        $request->setSession($session);
        $stack = new RequestStack();
        $stack->push($request);
        $event = new ExceptionEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $e);
        (new OptimisticLockSubscriber($translator, $stack))->onException($event);

        return [$event->getResponse(), $session];
    }

    #[Test]
    public function json_caller_gets_409(): void
    {
        $req = Request::create('/risk/1/edit', 'POST', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
        [$response] = $this->handle($req, OptimisticLockException::lockFailed(new \stdClass()));
        self::assertInstanceOf(JsonResponse::class, $response);
        self::assertSame(409, $response->getStatusCode());
    }

    #[Test]
    public function browser_goes_back_with_notice_and_foreign_referer_is_ignored(): void
    {
        $req = Request::create('http://app.test/risk/1/edit', 'POST', server: ['HTTP_REFERER' => 'http://app.test/risk/1/edit']);
        [$response, $session] = $this->handle($req, OptimisticLockException::lockFailed(new \stdClass()));
        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame('/risk/1/edit', $response->getTargetUrl());
        self::assertSame(['stale'], $session->getFlashBag()->get('warning'));

        $req = Request::create('http://app.test/risk/1/edit', 'POST', server: ['HTTP_REFERER' => '//evil.test/x']);
        [$response] = $this->handle($req, OptimisticLockException::lockFailed(new \stdClass()));
        // Only path and query of the Referer are used: the target stays on this host.
        self::assertSame('/x', $response->getTargetUrl());
    }

    #[Test]
    public function other_exceptions_are_left_alone(): void
    {
        [$response] = $this->handle(Request::create('/x', 'POST'), new \RuntimeException('x'));
        self::assertNull($response);
    }
}
