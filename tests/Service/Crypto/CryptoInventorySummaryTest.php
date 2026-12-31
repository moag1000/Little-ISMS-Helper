<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Entity\IsmsRegisterEntry;
use App\Entity\Tenant;
use App\Enum\RegisterType;
use App\Repository\IsmsRegisterEntryRepository;
use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoInventorySummary;
use App\Service\Crypto\CryptoMigrationAssessor;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** An empty or unsorted inventory is its own state and never reads as "nothing to do". */
final class CryptoInventorySummaryTest extends TestCase
{
    /** @return iterable<string, array{list<string>, string, int, int}> */
    public static function inventories(): iterable
    {
        yield 'empty' => [[], 'empty', 0, 0];
        yield 'nothing sorted' => [['TLS 1.3', 'Eigenbau'], 'unsorted', 2, 0];
        yield 'partly sorted' => [['RSA-2048', 'Eigenbau'], 'partial', 2, 1];
        yield 'all sorted' => [['RSA-2048', 'AES-256-GCM'], 'complete', 2, 1];
    }

    /** @param list<string> $methods */
    #[Test]
    #[DataProvider('inventories')]
    public function theStateFollowsWhatCouldBeSorted(array $methods, string $state, int $total, int $classical): void
    {
        $entries = [];
        foreach ($methods as $method) {
            $entries[] = (new IsmsRegisterEntry(RegisterType::CRYPTO_OBJECT))->setTitle('x')->setReference($method)->setTenant(new Tenant());
        }
        $repository = $this->createStub(IsmsRegisterEntryRepository::class);
        $repository->method('findByType')->willReturn($entries);
        $assessor = new CryptoMigrationAssessor(new CryptoAlgorithmCatalogue(), $this->createStub(EntityManagerInterface::class));

        $summary = (new CryptoInventorySummary($repository, $assessor))->summarize(new Tenant());

        self::assertSame($state, $summary['state']);
        self::assertSame($total, $summary['total']);
        self::assertSame($classical, $summary['classical']);
        self::assertSame($classical > 0 ? 2031 : null, $summary['earliestYear']);
    }
}
