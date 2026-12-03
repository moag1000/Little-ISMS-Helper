<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * A caller that expects JSON always gets JSON, also for a `\Error` (TypeError on a null
 * relation, ArgumentCountError, …) that no action caught. Before, such an error became
 * Symfony's HTML error page and the fetch() caller failed to parse it — the reason Gate 64
 * demanded `catch (\Throwable)` in every JSON action.
 *
 * A request wants JSON when it says so (Accept, X-Requested-With, JSON body, format) or when
 * the matched action declares a JsonResponse return type. /api and /mcp have their own
 * error format and stay out.
 */
final class JsonErrorSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private readonly bool $debug = false,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // After the firewall (login redirect, 403) and DeletionRefusedSubscriber (10),
        // before the framework's own ErrorListener (-128) that renders the HTML page.
        return [KernelEvents::EXCEPTION => ['onException', -64]];
    }

    public function onException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || $event->hasResponse()) {
            return;
        }
        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (str_starts_with($path, '/api') || str_starts_with($path, '/mcp') || !self::wantsJson($request)) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        // ErrorListener would have logged it; a response set here stops it from running.
        $this->logger->error($exception->getMessage(), ['exception' => $exception, 'path' => $path]);

        $body = ['success' => false, 'error' => $status >= 500 ? 'Internal Server Error' : $exception->getMessage()];
        if ($this->debug) {
            $body['detail'] = $exception->getMessage();
            $body['class'] = $exception::class;
        }
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $event->setResponse(new JsonResponse($body, $status, $headers));
    }

    public static function wantsJson(Request $request): bool
    {
        if ($request->isXmlHttpRequest()
            || $request->getRequestFormat(null) === 'json'
            || str_contains((string) $request->headers->get('Content-Type'), 'json')
            || \in_array($request->getPreferredFormat(), ['json', 'jsonld'], true)
        ) {
            return true;
        }

        return self::returnsJson((string) $request->attributes->get('_controller'));
    }

    private static function returnsJson(string $controller): bool
    {
        if (!str_contains($controller, '::')) {
            return false;
        }
        [$class, $method] = explode('::', $controller, 2);
        try {
            if (!class_exists($class) || !method_exists($class, $method)) {
                return false;
            }
            $type = (new \ReflectionMethod($class, $method))->getReturnType();
        } catch (\Throwable) {
            return false;
        }

        return $type !== null && is_a(ltrim((string) $type, '?'), JsonResponse::class, true);
    }
}
