<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Entity\IsmsRegisterEntry;
use App\Entity\Tenant;
use App\Enum\RegisterType;
use App\Repository\IsmsRegisterEntryRepository;
use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoMigrationAssessor;
use App\Service\Crypto\CryptoMigrationSource;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** The duty exists for classical methods only, carries the BSI date and ends with the migration or the archive. */
final class CryptoMigrationSourceTest extends TestCase
{
    #[Test]
    public function onlyClassicalEntriesAreOpenAndCarryTheDate(): void
    {
        $classical = $this->entry('RSA-2048')->setRating(5);
        $hybrid = $this->entry('X25519MLKEM768');
        $source = $this->source([$classical, $hybrid]);

        self::assertSame([$classical], [...$source->findOpen(new Tenant())]);
        self::assertEquals(new DateTimeImmutable('2030-12-31'), $source->dueDateOf($classical));
        self::assertFalse($source->isCompleted($classical));
        self::assertTrue($source->isCompleted($hybrid), 'naming a hybrid method ends the duty');
        self::assertTrue($source->supports($classical));
        self::assertFalse($source->supports(new IsmsRegisterEntry(RegisterType::ROLE)));
    }

    #[Test]
    public function anArchivedEntryOwesNothing(): void
    {
        $entry = $this->entry('RSA-2048');
        $entry->archive(new DateTimeImmutable('2026-12-31'));

        self::assertTrue($this->source([])->isCompleted($entry));
    }

    /** @param list<IsmsRegisterEntry> $entries */
    private function source(array $entries): CryptoMigrationSource
    {
        $repository = $this->createStub(IsmsRegisterEntryRepository::class);
        $repository->method('findByType')->willReturn($entries);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($this->createStub(\Doctrine\ORM\EntityRepository::class));

        return new CryptoMigrationSource($repository, new CryptoMigrationAssessor(new CryptoAlgorithmCatalogue(), $entityManager));
    }

    private function entry(string $method): IsmsRegisterEntry
    {
        return (new IsmsRegisterEntry(RegisterType::CRYPTO_OBJECT))->setTitle('Objekt')->setReference($method)->setTenant(new Tenant());
    }
}
