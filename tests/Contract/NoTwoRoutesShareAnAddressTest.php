<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * #1713: two controllers answered GET /compliance/framework/{id}; the second page (with "recalculate") could never
 * be reached. One address and method, one route.
 */
final class NoTwoRoutesShareAnAddressTest extends KernelTestCase
{
    #[Test]
    public function noPathAndMethodBelongsToTwoRoutes(): void
    {
        self::bootKernel();
        $seen = [];
        $doubles = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            // API Platform writes one route per response format on the same address; they are one resource.
            if (str_starts_with((string) $name, 'api_') || str_starts_with((string) $name, '_api_')) {
                continue;
            }
            $methods = $route->getMethods() ?: ['ANY'];
            $path = (string) preg_replace('/\{[^}]+\}/', '{}', $route->getPath());
            foreach ($methods as $method) {
                $key = $method . ' ' . $path;
                if (isset($seen[$key])) {
                    $doubles[] = $key . ' → ' . $seen[$key] . ', ' . $name;
                } else {
                    $seen[$key] = $name;
                }
            }
        }

        self::assertSame([], $doubles);
    }
}
