<?php

declare(strict_types=1);

namespace App\Security;

use App\EventSubscriber\ReadOnlyRoleSubscriber;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * #1597: the bulk-action bar offers an action only to a person whose POST to the action's route would not
 * be refused — the route's own `#[IsGranted]` (class and method) decides, so the bar and the server share one
 * rule and a role changed on the action changes the bar too. Fails open where it cannot tell (no route,
 * an expression or a subject it cannot evaluate here): the server still refuses, as before.
 */
final class BulkActionAccess
{
    /** Bar action → path below the list's endpoint. Actions not listed carry their own check or none. */
    public const array ROUTE_SUFFIX = [
        'delete' => '/bulk-delete',
        'status_change' => '/bulk-status-change',
        'approve' => '/bulk-status-change',
        'reject' => '/bulk-status-change',
        'export' => '/bulk-export',
        'tag' => '/bulk-tag',
        'assign' => '/bulk-assign',
    ];

    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(
        private readonly RouterInterface $router,
        private readonly Security $security,
        private readonly RequestStack $requests,
        private readonly ReadOnlyRoleSubscriber $readOnlyRoles,
    ) {
    }

    /** @param string|null $endpoint the list's endpoint (e.g. "/de/risk"); null: the path of the page being shown */
    public function allows(string $action, ?string $endpoint = null): bool
    {
        $suffix = self::ROUTE_SUFFIX[$action] ?? null;
        if ($suffix === null) {
            return true;
        }
        $endpoint ??= (string) $this->requests->getCurrentRequest()?->getPathInfo();
        $path = rtrim($endpoint, '/') . $suffix;

        // Per person: one request serves one person, a long-lived process (tests) may serve several.
        $key = ($this->security->getUser()?->getUserIdentifier() ?? '') . ' ' . $path;

        return $this->cache[$key] ??= $this->decide($path);
    }

    private function decide(string $path): bool
    {
        $found = $this->routeOf($path);
        if ($found === null) {
            return true;
        }
        [$route, $rules] = $found;
        // The reviewer roles are refused on writes before the action's own rules run (ReadOnlyRoleSubscriber).
        if ($this->readOnlyRoles->refuses($route, 'POST', $rules)) {
            return false;
        }
        foreach ($rules as $granted) {
            if ($granted->subject !== null || !(is_string($granted->attribute) || $granted->attribute instanceof Expression)) {
                continue; // cannot be evaluated without the record: the server decides
            }
            try {
                if (!$this->security->isGranted($granted->attribute)) {
                    return false;
                }
            } catch (\Throwable) {
                continue; // an expression that needs the request or a record: the server decides
            }
        }

        return true;
    }

    /** @return array{string, list<IsGranted>}|null null: no route answers a POST to this path */
    private function routeOf(string $path): ?array
    {
        $context = new RequestContext();
        $context->setMethod('POST');
        $matcher = new UrlMatcher($this->router->getRouteCollection(), $context);
        try {
            $match = $matcher->match($path);
        } catch (\Throwable) {
            return null;
        }
        $controller = (string) ($match['_controller'] ?? '');
        if (!str_contains($controller, '::')) {
            return null;
        }
        [$class, $method] = explode('::', $controller, 2);
        if (!class_exists($class) || !method_exists($class, $method)) {
            return null;
        }
        $rules = [];
        $attributes = array_merge(
            (new \ReflectionClass($class))->getAttributes(IsGranted::class),
            (new \ReflectionMethod($class, $method))->getAttributes(IsGranted::class),
        );
        foreach ($attributes as $attribute) {
            $granted = $attribute->newInstance();
            if ($granted->methods !== [] && !in_array('POST', array_map('strtoupper', $granted->methods), true)) {
                continue;
            }
            $rules[] = $granted;
        }

        return [(string) ($match['_route'] ?? ''), $rules];
    }
}
