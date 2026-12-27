<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\RoleLabelExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RoleLabelExtensionTest extends KernelTestCase
{
    #[Test]
    public function systemRolesGetTheirNameAndOthersKeepTheirs(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(RoleLabelExtension::class);

        self::assertSame('Administrator', $extension->label('ROLE_ADMIN'));
        self::assertSame('Leitung', $extension->label('ROLE_TOP_MGMT'));
        self::assertSame('Lieferanten-Prüfer', $extension->label('Lieferanten-Prüfer'));
        self::assertSame('ROLE_UNKNOWN_THING', $extension->label('ROLE_UNKNOWN_THING'));
    }

    /** #1661: the role list of the user form showed the English text stored with the system role. */
    #[Test]
    public function aSystemRoleDescriptionIsInTheLanguageOfThePage(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(RoleLabelExtension::class);

        self::assertSame('Basisrolle – nur lesender Zugriff', $extension->description('ROLE_USER', 'Basic user role - read-only access'));
        self::assertSame('Von Hand geschrieben', $extension->description('Lieferanten-Prüfer', 'Von Hand geschrieben'));
        self::assertSame('', $extension->description('Lieferanten-Prüfer', null));
    }
}
