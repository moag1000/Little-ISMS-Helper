<?php

declare(strict_types=1);

namespace App\Tests\Security;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * One rule per action, and the page offers the action only to who may do it: a template that shows a link to a route
 * inside `{% if is_granted('ROLE_X') %}` must not lead a holder of ROLE_X into a 403 because the route asks for more.
 * Both sides are read from metadata (the template's condition, the route's `#[IsGranted('ROLE_…')]`), so a new button
 * or a tightened route is checked the day it exists.
 *
 * Only role-only rules are compared (a rule on a record, a voter or an expression is the voters' own tests).
 */
final class ActionOfferedOnlyWhereRouteAllowsTest extends KernelTestCase
{
    /** template => [route => why the mismatch is intended] */
    private const REVIEWED = [];

    #[Test]
    public function aPageOffersNoActionItsViewerIsRefused(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        $hierarchy = self::getContainer()->get(RoleHierarchyInterface::class);

        $required = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            $controller = $route->getDefault('_controller');
            if (!\is_string($controller) || !str_contains($controller, '::')) {
                continue;
            }
            [$class, $method] = explode('::', $controller);
            if (!class_exists($class) || !method_exists($class, $method)) {
                continue;
            }
            $roles = [];
            foreach ([new \ReflectionClass($class), new \ReflectionMethod($class, $method)] as $reflector) {
                foreach ($reflector->getAttributes(IsGranted::class) as $attribute) {
                    $arguments = $attribute->getArguments();
                    $value = $arguments[0] ?? $arguments['attribute'] ?? null;
                    if (\is_string($value) && str_starts_with($value, 'ROLE_') && !isset($arguments['subject'])) {
                        $roles[] = $value;
                    }
                }
            }
            if ($roles !== []) {
                $required[$name] = array_values(array_unique($roles));
            }
        }

        $checked = 0;
        $mismatches = [];
        $root = \dirname(__DIR__, 2) . '/templates';
        foreach ((new Finder())->files()->in($root)->name('*.twig') as $file) {
            $source = $file->getContents();
            preg_match_all("~\{%\s*if\s+is_granted\('(ROLE_[A-Z_]+)'\)\s*%\}(.*?)\{%\s*(?:endif|else)~s", $source, $blocks, PREG_SET_ORDER);
            foreach ($blocks as $block) {
                preg_match_all("~path\('([a-z0-9_]+)'~", $block[2], $paths);
                foreach (array_unique($paths[1]) as $route) {
                    if (!isset($required[$route])) {
                        continue;
                    }
                    ++$checked;
                    $held = $hierarchy->getReachableRoleNames([$block[1]]);
                    foreach ($required[$route] as $need) {
                        if (!\in_array($need, $held, true) && !isset(self::REVIEWED[$file->getRelativePathname()][$route])) {
                            $mismatches[] = sprintf('%s offers %s to %s, the route needs %s', $file->getRelativePathname(), $route, $block[1], $need);
                        }
                    }
                }
            }
        }

        self::assertGreaterThan(50, $checked, 'template discovery found too few offered actions — the discovery is broken');
        sort($mismatches);
        self::assertSame([], $mismatches, "Actions offered to a role the route refuses (align the condition with the route, or the route with the action):\n" . implode("\n", $mismatches));
    }
}
