<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Entity\Asset;
use App\Entity\Tenant;
use App\Exception\Import\ImportRowInvalidException;
use App\Service\Import\ImportEntityWriter;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * G1a (Welle 13): the bulk import writes through generic setters (`'set' . ucfirst($column)`). A setter carrying
 * #[OnlyCalledFrom] — a lifecycle status, a fulfilment value — is refused at run time, so the rule on the method
 * holds for the import as for every caller in code (Gate 107 accepts the generic setter on that ground).
 */
final class ImportEntityWriterGuardedSetterTest extends TestCase
{
    #[Test]
    public function aStatusColumnRefusesTheRow(): void
    {
        $this->expectException(ImportRowInvalidException::class);
        $this->expectExceptionMessage('Field "status" is set by its workflow, not by an import.');

        (new ImportEntityWriter())->create('Asset', ['name' => 'x', 'status' => 'retired'], new Tenant());
    }

    #[Test]
    public function aColumnRepeatingTheCurrentStatusIsSkipped(): void
    {
        $asset = new Asset();
        (new ImportEntityWriter())->update($asset, ['name' => 'Server', 'status' => 'active'], new Tenant());
        (new ImportEntityWriter())->update($asset, ['status' => ''], new Tenant());

        self::assertSame('active', $asset->getStatus());
        self::assertSame('Server', $asset->getName());
    }

    #[Test]
    public function anOrdinaryColumnIsWritten(): void
    {
        $asset = new Asset();
        (new ImportEntityWriter())->update($asset, ['name' => 'Server'], new Tenant());

        self::assertSame('Server', $asset->getName());
    }
}
