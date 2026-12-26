<?php

declare(strict_types=1);

namespace App\Http;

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
 * access_control rule of its path and the `#[IsGranted]` attributes of its
 * action, so a caller that links to pages keeps no role list of its own.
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
    ) {
    }

    /** @param string $url path as the UrlGenerator returns it (query allowed) */
    public function allows(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $baseUrl = $this->router->getContext()->getBaseUrl();
        if ($baseUrl !== '' && str_starts_with($path, $baseUrl)) {
            $path = substr($path, strlen($baseUrl));
        }

        try {
            $controller = $this->router->match($path)['_controller'] ?? null;
        } catch (ExceptionInterface) {
            return false;
        }

        [$roles] = $this->accessMap->getPatterns(Request::create($path));
        foreach ($roles ?? [] as $role) {
            if (!$this->security->isGranted($role)) {
                return false;
            }
        }

        return is_string($controller) && $this->actionAllows($controller);
    }

    private function actionAllows(string $controller): bool
    {
        [$class, $method] = explode('::', $controller) + [1 => '__invoke'];
        try {
            $action = new \ReflectionMethod($class, $method);
        } catch (\ReflectionException $e) {
            $this->logger->warning('Page access cannot read the action {controller}.', ['controller' => $controller, 'exception' => $e]);

            return false;
        }

        foreach ([...(new \ReflectionClass(\App\Util\Param::classString($class)))->getAttributes(IsGranted::class), ...$action->getAttributes(IsGranted::class)] as $attribute) {
            $rule = $attribute->newInstance();
            if ($rule->methods !== [] && !in_array('GET', array_map(strtoupper(...), (array) $rule->methods), true)) {
                continue;
            }
            $readable = is_string($rule->attribute) || $rule->attribute instanceof Expression;
            if ($rule->subject !== null || !$readable || !$this->security->isGranted($rule->attribute)) {
                return false;
            }
        }

        return true;
    }
}
