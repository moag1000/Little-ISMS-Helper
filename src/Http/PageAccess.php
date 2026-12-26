<?php

declare(strict_types=1);

namespace App\Http;

use App\EventSubscriber\ReadOnlyRoleSubscriber;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Http\AccessMapInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * May the logged-in person open this page? Read from the page itself: the
 * access_control rule of its path, the `#[IsGranted]` attributes of its
 * action and the read-only rule for reviewer roles, so a caller that links to pages keeps no role list of its own.
 *
 * For pages without a record in the URL. A rule that needs a subject cannot be
 * answered here and counts as "no"; checks inside the action are not seen.
 */
class PageAccess
{
    public function __construct(
        private readonly Security $security,
        private readonly RouterInterface $router,
        #[Autowire(service: 'security.access_map')]
        private readonly AccessMapInterface $accessMap,
        private readonly LoggerInterface $logger,
        private readonly ReadOnlyRoleSubscriber $readOnlyRoles,
    ) {
    }

    /**
     * @param string      $url    path as the UrlGenerator returns it (query allowed)
     * @param object|null $record the record the page shows; without it a rule about the record counts as a refusal
     */
    public function allows(string $url, ?object $record = null): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $baseUrl = $this->router->getContext()->getBaseUrl();
        if ($baseUrl !== '' && str_starts_with($path, $baseUrl)) {
            $path = substr($path, strlen($baseUrl));
        }

        try {
            $match = $this->router->match($path);
        } catch (ExceptionInterface) {
            return false;
        }

        [$roles] = $this->accessMap->getPatterns(Request::create($path));
        foreach ($roles ?? [] as $role) {
            if (!$this->security->isGranted($role)) {
                return false;
            }
        }

        $controller = $match['_controller'] ?? null;

        return is_string($controller) && $this->actionAllows($controller, (string) ($match['_route'] ?? ''), $record);
    }

    private function actionAllows(string $controller, string $route, ?object $record): bool
    {
        [$class, $method] = explode('::', $controller) + [1 => '__invoke'];
        try {
            $action = new \ReflectionMethod($class, $method);
        } catch (\ReflectionException $e) {
            $this->logger->warning('Page access cannot read the action {controller}.', ['controller' => $controller, 'exception' => $e]);

            return false;
        }

        $rules = array_map(
            static fn (\ReflectionAttribute $attribute): IsGranted => $attribute->newInstance(),
            [...(new \ReflectionClass(\App\Util\Param::classString($class)))->getAttributes(IsGranted::class), ...$action->getAttributes(IsGranted::class)],
        );
        if ($this->readOnlyRoles->refuses($route, 'GET', $rules)) {
            return false;
        }
        foreach ($rules as $rule) {
            if ($rule->methods !== [] && !in_array('GET', array_map(strtoupper(...), (array) $rule->methods), true)) {
                continue;
            }
            $readable = is_string($rule->attribute) || $rule->attribute instanceof Expression;
            // A subject names an argument of the action; on the page of a record that is the record.
            $subject = is_string($rule->subject) ? $record : null;
            if (!$readable || ($rule->subject !== null && $subject === null) || !$this->security->isGranted($rule->attribute, $subject)) {
                return false;
            }
        }

        return true;
    }
}
