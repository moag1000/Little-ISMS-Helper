<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\EventSubscriber\JsonErrorSubscriber;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * An uncaught \Error in a JSON action reaches the fetch() caller as JSON, not as the HTML error page.
 */
final class JsonErrorSubscriberTest extends TestCase
{
    #[Test]
    public function aTypeErrorOnAnXhrRequestBecomesJson500WithoutLeakingTheMessage(): void
    {
        $request = Request::create('/de/risk/x', 'POST', server: ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        $response = $this->respond($request, new \TypeError('secret detail'));

        self::assertSame(500, $response?->getStatusCode());
        self::assertStringNotContainsString('secret', (string) $response?->getContent());
        self::assertFalse(json_decode((string) $response?->getContent(), true)['success']);
    }

    #[Test]
    public function anActionDeclaringJsonResponseGetsJsonWithoutAnyHeader(): void
    {
        $request = Request::create('/de/risk/x', 'POST');
        $request->attributes->set('_controller', self::class . '::jsonAction');

        self::assertSame(500, $this->respond($request, new \Error('boom'))?->getStatusCode());
    }

    #[Test]
    public function httpExceptionsKeepTheirStatus(): void
    {
        $request = Request::create('/de/x', 'GET', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(404, $this->respond($request, new NotFoundHttpException('nope'))?->getStatusCode());
    }

    #[Test]
    public function htmlPagesAndTheApiKeepTheirOwnErrorPage(): void
    {
        self::assertNull($this->respond(Request::create('/de/risk', 'GET'), new \Error('x')));
        self::assertNull($this->respond(Request::create('/api/risks', 'GET', server: ['HTTP_ACCEPT' => 'application/json']), new \Error('x')));
    }

    public function jsonAction(): JsonResponse
    {
        return new JsonResponse([]);
    }

    private function respond(Request $request, \Throwable $error): ?\Symfony\Component\HttpFoundation\Response
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $event = new ExceptionEvent($kernel, $request, HttpKernelInterface::MAIN_REQUEST, $error);
        (new JsonErrorSubscriber(new NullLogger()))->onException($event);

        return $event->getResponse();
    }
}
