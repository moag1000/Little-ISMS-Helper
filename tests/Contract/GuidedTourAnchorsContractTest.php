<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Service\GuidedTourService;
use App\Tests\Stub\PersonaResolverFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Every tour step points at something that exists: its URL matches a route, and
 * every selector it names is a `[data-tour="x"]` anchor that sits in the
 * templates the route's controller renders (transitively through
 * extends/include/embed/import). Tours and steps are discovered from
 * GuidedTourService itself, so a new tour or step is covered without an edit here.
 * A step without target is an error: a tour shows places, it does not lecture.
 */
final class GuidedTourAnchorsContractTest extends KernelTestCase
{
    #[Test]
    public function everyTourStepPointsAtARouteAndAnAnchorThatExists(): void
    {
        self::bootKernel();
        $router = self::getContainer()->get(RouterInterface::class);
        $service = new GuidedTourService(PersonaResolverFactory::create(), urlGenerator: $router);
        $templateDir = self::getContainer()->getParameter('kernel.project_dir') . '/templates/';

        $problems = [];
        $checked = 0;
        foreach (GuidedTourService::ALL_TOURS as $tour) {
            foreach ($service->stepsFor($tour) as $step) {
                $where = $tour . '/' . $step['id'];
                $target = $step['target'] ?? null;
                if ($target === null || $target === '') {
                    $problems[] = $where . ': no place to point at';
                    continue;
                }
                ++$checked;
                if (empty($step['url'])) {
                    $problems[] = $where . ': target without a page (url missing or no route)';
                    continue;
                }
                $path = parse_url($step['url'], PHP_URL_PATH);
                try {
                    $match = $router->match($path);
                } catch (\Throwable) {
                    $problems[] = $where . ': ' . $path . ' matches no route';
                    continue;
                }
                $templates = $this->templatesOf((string) $match['_controller'], $templateDir);
                $page = '';
                foreach ($templates as $file) {
                    $page .= file_get_contents($file);
                }
                foreach (array_map('trim', explode(',', $target)) as $selector) {
                    if (!preg_match('/^\[(data-tour)="([a-z0-9-]+)"\]$/', $selector, $m)) {
                        $problems[] = $where . ': selector ' . $selector . ' is not a [data-tour="…"] anchor';
                        continue;
                    }
                    if (!str_contains($page, $m[1] . '="' . $m[2] . '"')) {
                        $problems[] = $where . ': anchor ' . $selector . ' is in no template of ' . $match['_route'];
                    }
                }
            }
        }

        self::assertGreaterThan(0, $checked, 'No step with a target found — discovery is broken.');
        self::assertSame([], $problems, "Tour steps without a place to point at:\n" . implode("\n", $problems));
    }

    /** @return list<string> template files the controller (class file) renders, with everything they pull in */
    private function templatesOf(string $controller, string $templateDir): array
    {
        $class = explode('::', $controller)[0];
        $source = (new \ReflectionClass($class))->getFileName();
        $queue = $this->templateNames((string) file_get_contents($source));
        $seen = [];
        while ($queue !== []) {
            $name = array_pop($queue);
            if (isset($seen[$name]) || !is_file($templateDir . $name)) {
                continue;
            }
            $seen[$name] = $templateDir . $name;
            array_push($queue, ...$this->templateNames((string) file_get_contents($templateDir . $name)));
        }

        return array_values($seen);
    }

    /** @return list<string> */
    private function templateNames(string $text): array
    {
        preg_match_all('/[\'"]([\w\/\-]+(?:\.[\w\-]+)*\.html\.twig)[\'"]/', $text, $m);

        return array_values(array_unique($m[1]));
    }
}
