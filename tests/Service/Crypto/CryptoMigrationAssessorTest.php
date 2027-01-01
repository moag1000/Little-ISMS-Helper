<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Entity\Asset;
use App\Entity\IsmsRegisterEntry;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Enum\RegisterType;
use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoMigrationAssessor;
use App\Service\Crypto\CryptoUse;
use App\Service\Crypto\QuantumLevel;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Deadlines as benchmark: BSI TR-02102-1 2026-01 (2.1: key agreement 2031, very high need 2030, signatures 2035) and
 * the BSI guideline of 11.09.2026 (high risk 2030, medium 2035).
 */
final class CryptoMigrationAssessorTest extends TestCase
{
    /** @return iterable<string, array{CryptoUse, ?QuantumLevel, string}> */
    public static function deadlines(): iterable
    {
        yield 'key high' => [CryptoUse::KeyEstablishment, QuantumLevel::High, '2030-12-31'];
        yield 'key medium' => [CryptoUse::KeyEstablishment, QuantumLevel::Medium, '2031-12-31'];
        yield 'key low' => [CryptoUse::KeyEstablishment, QuantumLevel::Low, '2031-12-31'];
        yield 'key unknown level' => [CryptoUse::KeyEstablishment, null, '2031-12-31'];
        yield 'signature high' => [CryptoUse::Signature, QuantumLevel::High, '2030-12-31'];
        yield 'signature medium' => [CryptoUse::Signature, QuantumLevel::Medium, '2035-12-31'];
        yield 'signature low' => [CryptoUse::Signature, QuantumLevel::Low, '2035-12-31'];
        yield 'both takes the stricter' => [CryptoUse::Both, QuantumLevel::Medium, '2031-12-31'];
        yield 'both high' => [CryptoUse::Both, QuantumLevel::High, '2030-12-31'];
    }

    #[Test]
    #[DataProvider('deadlines')]
    public function theDateFollowsUseAndLevel(CryptoUse $use, ?QuantumLevel $level, string $expected): void
    {
        self::assertSame($expected, CryptoMigrationAssessor::deadline($use, $level)->format('Y-m-d'));
    }

    #[Test]
    public function theLevelComesFromTheScale(): void
    {
        self::assertSame(QuantumLevel::High, QuantumLevel::fromScale(5));
        self::assertSame(QuantumLevel::High, QuantumLevel::fromScale(4));
        self::assertSame(QuantumLevel::Medium, QuantumLevel::fromScale(3));
        self::assertSame(QuantumLevel::Low, QuantumLevel::fromScale(2));
        self::assertNull(QuantumLevel::fromScale(null));
    }

    #[Test]
    public function aClassicalEntryWithAConfidentialAssetIsHighRisk(): void
    {
        $assessment = $this->assessor([7 => 5, 8 => 2])->assess($this->entry('RSA-2048', null, [7, 8]));

        self::assertTrue($assessment->needsMigration());
        self::assertSame(QuantumLevel::High, $assessment->level);
        self::assertSame('asset', $assessment->basis);
        self::assertTrue($assessment->levelKnown);
        self::assertSame('2030-12-31', $assessment->deadline?->format('Y-m-d'));
    }

    #[Test]
    public function mediumNeedWithLongRetentionIsHighRisk(): void
    {
        $assessment = $this->assessor([7 => 3], 3650)->assess($this->entry('RSA-2048', null, [7]));

        self::assertSame(QuantumLevel::High, $assessment->level);
        self::assertSame('retention', $assessment->basis);
        self::assertSame('2030-12-31', $assessment->deadline?->format('Y-m-d'));
    }

    #[Test]
    public function shortRetentionOrLowNeedDoesNotRaiseTheLevel(): void
    {
        $short = $this->assessor([7 => 3], 365)->assess($this->entry('RSA-2048', null, [7]));
        $low = $this->assessor([7 => 2], 7300)->assess($this->entry('RSA-2048', null, [7]));

        self::assertSame(QuantumLevel::Medium, $short->level);
        self::assertSame('asset', $short->basis);
        self::assertSame(QuantumLevel::Low, $low->level);
    }

    #[Test]
    public function theEnteredPriorityWinsOverTheAssets(): void
    {
        $assessment = $this->assessor([7 => 5])->assess($this->entry('ECDSA P-384', 2, [7]));

        self::assertSame(QuantumLevel::Low, $assessment->level);
        self::assertSame('priority', $assessment->basis);
        self::assertSame('2035-12-31', $assessment->deadline?->format('Y-m-d'));
    }

    #[Test]
    public function withoutAnyInputTheLatestDateAppliesAndSaysSo(): void
    {
        $assessment = $this->assessor([])->assess($this->entry('RSA-2048', null, []));

        self::assertNull($assessment->level);
        self::assertFalse($assessment->levelKnown, 'unknown stays its own state, not "low"');
        self::assertSame('2031-12-31', $assessment->deadline?->format('Y-m-d'));
    }

    #[Test]
    public function methodsOtherThanClassicalOweNothing(): void
    {
        foreach (['ML-KEM-768', 'X25519MLKEM768', 'AES-256-GCM', 'unbekannt'] as $text) {
            $assessment = $this->assessor([7 => 5])->assess($this->entry($text, 5, [7]));
            self::assertFalse($assessment->needsMigration(), $text);
            self::assertNull($assessment->deadline, $text);
        }
    }

    #[Test]
    public function obsoleteMethodsAreDueAtOnceWhateverTheLevel(): void
    {
        foreach (['3DES', 'RC4', 'MD5', 'SHA-1'] as $text) {
            $assessment = $this->assessor([7 => 1])->assess($this->entry($text, 1, [7]));
            self::assertTrue($assessment->needsMigration(), $text);
            self::assertSame((new \DateTimeImmutable('now'))->format('Y-m-d'), $assessment->deadline?->format('Y-m-d'), $text);
            self::assertNull($assessment->level, $text);
        }
    }

    #[Test]
    public function aHybridKeyExchangeDoesNotHideAClassicalSignature(): void
    {
        $assessment = $this->assessor([])->assess($this->entry('TLS 1.3, X25519MLKEM768, ECDSA P-256', 3, []));

        self::assertTrue($assessment->needsMigration());
        self::assertSame('2035-12-31', $assessment->deadline?->format('Y-m-d'), 'the signature part counts by its own date');
    }

    #[Test]
    public function otherRegistersAreNotAssessed(): void
    {
        $entry = (new IsmsRegisterEntry(RegisterType::MONITORING_SOURCE))->setTitle('SIEM')->setReference('RSA-2048');

        self::assertFalse($this->assessor([])->assess($entry)->needsMigration());
    }

    /** @param array<int, int> $confidentiality asset id => confidentiality value */
    private function assessor(array $confidentiality, ?int $retentionDays = null): CryptoMigrationAssessor
    {
        $assets = [];
        foreach ($confidentiality as $id => $value) {
            $asset = (new Asset())->setConfidentialityValue($value);
            if ($retentionDays !== null) {
                $asset->addProcessingActivity((new ProcessingActivity())->setRetentionPeriodDays($retentionDays));
            }
            $assets[] = $asset;
        }
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn($assets);
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new CryptoMigrationAssessor(new CryptoAlgorithmCatalogue(), $entityManager);
    }

    /** @param list<int> $assetIds */
    private function entry(string $method, ?int $priority, array $assetIds): IsmsRegisterEntry
    {
        $entry = (new IsmsRegisterEntry(RegisterType::CRYPTO_OBJECT))
            ->setTitle('Objekt')->setReference($method)->setRating($priority)->setTenant(new Tenant());
        $entry->replaceLinks('asset', $assetIds);

        return $entry;
    }
}
