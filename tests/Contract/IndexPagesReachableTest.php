<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Reachability contract: every list page (`*_index`, GET, no URL parameter) is linked from somewhere
 * outside its own module — the navigation, a hub, another module's page, a service catalogue
 * (search, admin hub, deadline link) or the configuration. A module whose only links come from its
 * own pages exists but nobody finds it (found 2026-12 for access review, answer library, DORA data
 * flows, departments).
 *
 * "Outside its own module" = not a template of a folder the route's controller renders from, and not
 * a controller. Routes come from the router, so a new list page is covered the day it exists; an
 * exception needs a reason below and may only shrink.
 */
final class IndexPagesReachableTest extends KernelTestCase
{
    /** route => why it is fine without an outside link */
    private const REACHED_OTHERWISE = [
        'app_compliance_framework_index' => 'framework management moved to admin_compliance_index; this list is reached from the framework pages',
        'admin_data_repair_duplicates_index' => 'sub-page of the data-repair hub (index.html.twig of the same folder links it)',
        'admin_data_repair_broken_refs_index' => 'sub-page of the data-repair hub (index.html.twig of the same folder links it)',
        'admin_data_repair_health_index' => 'sub-page of the data-repair hub (index.html.twig of the same folder links it)',
        'app_planning_index' => 'redirect to app_planning_admin (the page that is linked); the controller renders other pages, so the redirect stub is not told apart',
        'app_role_dashboard_index' => 'redirect to the persona dashboard (/dashboards); the controller renders the persona pages',
    ];

    #[Test]
    public function everyListPageIsLinkedFromOutsideItsModule(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $root = \dirname(__DIR__, 2);

        $templates = $this->read($root . '/templates', ['twig'], []);
        $others = $this->read($root . '/src', ['php'], ['/Controller/'])
            + $this->read($root . '/config', ['yaml'], [])
            + $this->read($root . '/assets', ['js'], ['/vendor/']);

        $unreached = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (!str_ends_with($name, '_index') || str_starts_with($name, '_')) {
                continue;
            }
            $methods = $route->getMethods();
            if (($methods !== [] && !\in_array('GET', $methods, true)) || str_contains($route->getPath(), '{')) {
                continue;
            }
            $class = explode('::', (string) $route->getDefault('_controller'))[0];
            if (!class_exists($class)) {
                continue;
            }
            $file = (string) (new \ReflectionClass($class))->getFileName();
            if (!str_contains($file, '/src/Controller/')) {
                continue;
            }
            preg_match_all("~'([\\w/]+)/\\w+\\.html\\.twig'~", (string) file_get_contents($file), $found);
            $ownFolders = array_values(array_unique($found[1]));
            if ($ownFolders === []) {
                continue; // redirect or JSON only: not a page
            }

            if (!$this->isLinked($name, $templates, $others, $ownFolders, $root . '/templates/') && !isset(self::REACHED_OTHERWISE[$name])) {
                $unreached[] = $name . ' (' . $route->getPath() . ')';
            }
        }

        sort($unreached);
        self::assertSame(
            [],
            $unreached,
            "List pages nobody links from outside their own module (add a navigation entry, a hub card, or a link on the page that leads there):\n" . implode("\n", $unreached),
        );
    }

    /**
     * @param array<string, string> $templates path => content
     * @param array<string, string> $others
     * @param list<string>          $ownFolders
     */
    private function isLinked(string $name, array $templates, array $others, array $ownFolders, string $templateRoot): bool
    {
        foreach ($templates as $path => $content) {
            if (str_contains($content, $name) && !\in_array(\dirname(substr($path, \strlen($templateRoot))), $ownFolders, true)) {
                return true;
            }
        }
        foreach ($others as $content) {
            if (str_contains($content, $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $extensions
     * @param list<string> $skip       path fragments to leave out
     *
     * @return array<string, string>
     */
    private function read(string $dir, array $extensions, array $skip): array
    {
        $out = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            $path = $file->getPathname();
            if (!\in_array($file->getExtension(), $extensions, true)) {
                continue;
            }
            foreach ($skip as $fragment) {
                if (str_contains($path, $fragment)) {
                    continue 2;
                }
            }
            $out[$path] = (string) file_get_contents($path);
        }

        return $out;
    }
}
