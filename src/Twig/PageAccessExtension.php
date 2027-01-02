<?php

declare(strict_types=1);

namespace App\Twig;

use App\EventSubscriber\ReadOnlyRoleSubscriber;
use App\Http\PageAccess;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\RouterInterface;
use Twig\Attribute\AsTwigFunction;

/**
 * `route_accessible()` for menus, start pages and the command palette (#1657): a link appears only where
 * the page behind it opens for the signed-in person — {@see PageAccess} reads the page's own rules
 * (access_control, `#[IsGranted]`, read-only reviewer roles), so no template keeps a role list of its own.
 */
final class PageAccessExtension
{
    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(
        private readonly PageAccess $pages,
        private readonly RouterInterface $router,
        private readonly Security $security,
        private readonly ReadOnlyRoleSubscriber $readOnlyRoles,
    ) {
    }

    /** Fails open for a route that cannot be built without a record: the page still refuses on its own. */
    #[AsTwigFunction('route_accessible')]
    public function routeAccessible(string $route): bool
    {
        // Per person: one request serves one person, a long-lived process (tests, workers) may serve several.
        return $this->cache[($this->security->getUser()?->getUserIdentifier() ?? '') . ' ' . $route] ??= $this->decide($route);
    }

    private function decide(string $route): bool
    {
        try {
            $url = $this->router->generate($route);
        } catch (ExceptionInterface) {
            return true;
        }

        return $this->pages->allows($url);
    }

    /**
     * `url_accessible(path('app_x_edit', {id: x.id}))` for an action link (new, edit, quick capture): offered only where
     * the page behind it opens for this person by role, so a reader role is not led to a 403 (#1829). A rule about the
     * record itself is left to the page; a URL that is no page of this application is offered.
     */
    #[AsTwigFunction('url_accessible')]
    public function urlAccessible(string $url): bool
    {
        return $this->cache[($this->security->getUser()?->getUserIdentifier() ?? '') . ' url ' . $url] ??= $this->pages->mayOffer($url);
    }

    /** A reviewer role (auditor, top management, …) without manager rights: every write is refused, so no write button is offered. */
    #[AsTwigFunction('is_read_only_user')]
    public function isReadOnlyUser(): bool
    {
        return $this->readOnlyRoles->isReadOnlyUser();
    }
}
