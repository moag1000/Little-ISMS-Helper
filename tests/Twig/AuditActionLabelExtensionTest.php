<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use App\Twig\AuditActionLabelExtension;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AuditActionLabelExtensionTest extends KernelTestCase
{
    #[Test]
    public function knownCodesGetTheirTextAndUnknownCodesAreMadeReadable(): void
    {
        self::bootKernel();
        $extension = self::getContainer()->get(AuditActionLabelExtension::class);

        self::assertSame('Datenbank-Migration fehlgeschlagen', $extension->label('admin.schema.migrate.failed'));
        self::assertSame('Angelegt', $extension->label('create'));
        self::assertSame('Sso · account · linked', $extension->label('sso.account.linked'));
        self::assertSame('Some new action', $extension->label('some_new_action'));
    }
}
