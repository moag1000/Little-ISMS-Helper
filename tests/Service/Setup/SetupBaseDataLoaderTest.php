<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\Compliance\FrameworkLoaderRegistry;
use App\Service\ComplianceFrameworkLoaderService;
use App\Service\Setup\SetupBaseDataLoader;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** Step 9 loads what step 8 asked for; a catalogue that cannot be loaded is reported, not swallowed. */
final class SetupBaseDataLoaderTest extends KernelTestCase
{
    #[Test]
    public function aFrameworkThatCannotBeLoadedIsReported(): void
    {
        self::bootKernel();
        $beats = 0;

        $result = self::getContainer()->get(SetupBaseDataLoader::class)->import(
            [],
            ['NO-SUCH-FRAMEWORK'],
            false,
            static function () use (&$beats): void {
                ++$beats;
            },
        );

        self::assertCount(1, $result['errors']);
        self::assertStringContainsString('NO-SUCH-FRAMEWORK', $result['message']);
        self::assertSame(3, $beats);
    }

    #[Test]
    public function everyFrameworkTheWizardOffersHasALoader(): void
    {
        self::bootKernel();
        $registry = self::getContainer()->get(FrameworkLoaderRegistry::class);
        $offered = array_column(
            self::getContainer()->get(ComplianceFrameworkLoaderService::class)->getAvailableFrameworks(),
            'code',
        );

        self::assertSame([], array_values(array_filter($offered, static fn (string $c): bool => !$registry->has($c))));
    }
}
