<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Doctrine\ORM\OptimisticLockException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The race behind {@see \App\Form\Extension\OptimisticLockFormExtension}: two saves of the same
 * record in the same moment end in a Doctrine OptimisticLockException on flush. That is a
 * conflict (409), never a server error: a JSON caller gets the status, a browser goes back
 * to the page it came from with a plain notice. /api answers 409 through API Platform's
 * exception_to_status.
 */
final class OptimisticLockSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requestStack,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Before JsonErrorSubscriber (-64) and the framework's ErrorListener.
        return [KernelEvents::EXCEPTION => ['onException', 5]];
    }

    public function onException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        if (!$exception instanceof OptimisticLockException || !$event->isMainRequest() || $event->hasResponse()) {
            return;
        }
        $request = $event->getRequest();
        $message = $this->translator->trans('form.error.stale_version', [], 'validators');

        if (str_starts_with($request->getPathInfo(), '/api') || str_starts_with($request->getPathInfo(), '/mcp')) {
            return;
        }
        if (JsonErrorSubscriber::wantsJson($request)) {
            $event->setResponse(new JsonResponse(['success' => false, 'error' => $message, 'code' => 'version_conflict'], 409));

            return;
        }

        // Back to the page the form came from — only its path and query, never a host from the request.
        $parts = parse_url((string) $request->headers->get('Referer', ''));
        $path = \is_array($parts) ? (string) ($parts['path'] ?? '') : '';
        $query = \is_array($parts) && isset($parts['query']) ? '?' . $parts['query'] : '';
        $target = str_starts_with($path, '/') && !str_starts_with($path, '//') ? $path . $query : $request->getBaseUrl() . '/';
        $session = $this->requestStack->getSession();
        if (method_exists($session, 'getFlashBag')) {
            $session->getFlashBag()->add('warning', $message);
        }
        $event->setResponse(new RedirectResponse($target, 303));
    }
}
