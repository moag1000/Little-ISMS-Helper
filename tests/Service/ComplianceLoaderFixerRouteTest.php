<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ComplianceLoaderFixerService;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Codes such as NIST-CSF-2.0 and PCI-DSS-4.0.1 must fit the route of the button that reloads them. */
final class ComplianceLoaderFixerRouteTest extends KernelTestCase
{
    #[Test]
    public function everyFrameworkCodeFitsTheRunRoute(): void
    {
        self::bootKernel();
        $codes = array_column(self::getContainer()->get(ComplianceLoaderFixerService::class)->getStatus(), 'code');
        $route = self::getContainer()->get('router')->getRouteCollection()->get('admin_loader_fixer_run_one')
            ?? self::getContainer()->get('router')->getRouteCollection()->get('admin_loader_fixer_run_one.de');
        self::assertNotNull($route);
        self::assertNotEmpty($codes);

        $pattern = '#^(?:' . $route->getRequirement('code') . ')$#';
        self::assertSame([], array_values(array_filter(
            $codes,
            static fn (string $code): bool => preg_match($pattern, $code) !== 1,
        )));
    }
}
