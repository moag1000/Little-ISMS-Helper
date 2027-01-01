<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoFamily;
use App\Service\Crypto\CryptoUse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The classification decides who gets a migration duty. Each row is a method as an organisation would type it;
 * the table is the contract (BSI TR-02102-1 2026-01, chapters 2.1 to 2.4).
 */
final class CryptoAlgorithmCatalogueTest extends TestCase
{
    /** @return iterable<string, array{string, CryptoFamily, CryptoUse, ?string}> */
    public static function methods(): iterable
    {
        yield 'RSA' => ['RSA-2048', CryptoFamily::Classical, CryptoUse::Both, 'standard'];
        yield 'RSA lowercase' => ['rsa 3072', CryptoFamily::Classical, CryptoUse::Both, 'standard'];
        yield 'ECDSA P-256' => ['ECDSA P-256', CryptoFamily::Classical, CryptoUse::Signature, 'small_curve'];
        yield 'ECDSA P-384' => ['ecdsa_p384', CryptoFamily::Classical, CryptoUse::Signature, 'standard'];
        yield 'Ed25519' => ['Ed25519', CryptoFamily::Classical, CryptoUse::Signature, 'small_curve'];
        yield 'X25519' => ['X25519', CryptoFamily::Classical, CryptoUse::KeyEstablishment, null];
        yield 'ECDH' => ['ECDHE secp256r1', CryptoFamily::Classical, CryptoUse::KeyEstablishment, 'small_curve'];
        yield 'DH' => ['DH-2048', CryptoFamily::Classical, CryptoUse::KeyEstablishment, null];
        yield 'DHE' => ['DHE', CryptoFamily::Classical, CryptoUse::KeyEstablishment, null];
        yield 'finite field DH' => ['ffdhe2048', CryptoFamily::Classical, CryptoUse::KeyEstablishment, 'standard'];
        yield 'DSA alone is not ECDSA' => ['DSA-3072', CryptoFamily::Classical, CryptoUse::Signature, 'immediate'];
        yield 'bare curve' => ['P-256', CryptoFamily::Classical, CryptoUse::Both, 'small_curve'];
        yield 'ML-KEM' => ['ML-KEM-768', CryptoFamily::Pqc, CryptoUse::None, null];
        yield 'ML-DSA' => ['ML-DSA-65', CryptoFamily::Pqc, CryptoUse::None, null];
        yield 'SLH-DSA' => ['SLH-DSA-128s', CryptoFamily::Pqc, CryptoUse::None, null];
        yield 'XMSS' => ['XMSS', CryptoFamily::Pqc, CryptoUse::None, null];
        yield 'hybrid group' => ['X25519MLKEM768', CryptoFamily::Hybrid, CryptoUse::None, null];
        yield 'hybrid written out' => ['ML-KEM-768 + X25519', CryptoFamily::Hybrid, CryptoUse::None, null];
        yield 'hybrid NIST group' => ['SecP256r1MLKEM768', CryptoFamily::Hybrid, CryptoUse::None, null];
        yield 'AES' => ['AES-256-GCM', CryptoFamily::Unaffected, CryptoUse::None, null];
        yield 'SHA-256' => ['SHA-256', CryptoFamily::Unaffected, CryptoUse::None, null];
        yield 'ChaCha' => ['ChaCha20-Poly1305', CryptoFamily::Unaffected, CryptoUse::None, null];
        yield 'SHA-1 is obsolete, not unaffected' => ['SHA-1', CryptoFamily::Obsolete, CryptoUse::None, null];
        yield '3DES' => ['3DES', CryptoFamily::Obsolete, CryptoUse::None, null];
        yield 'MD5' => ['MD5', CryptoFamily::Obsolete, CryptoUse::None, null];
        // realistic entries: spellings, several methods in one entry, protocols, certificates
        yield 'spelling with spaces and case' => ['Rsa 4096 Bit', CryptoFamily::Classical, CryptoUse::Both, 'standard'];
        yield 'German free text around the method' => ['Signatur mit ECDSA (P-384), Hash SHA-384', CryptoFamily::Classical, CryptoUse::Signature, 'standard'];
        yield 'several methods, one classical' => ['AES-256-GCM, RSA-3072', CryptoFamily::Classical, CryptoUse::Both, 'standard'];
        yield 'several methods, all unaffected' => ['AES-256-GCM, SHA-384, HMAC', CryptoFamily::Unaffected, CryptoUse::None, null];
        yield 'certificate with key and signature' => ['X.509, RSA-2048, SHA-256', CryptoFamily::Classical, CryptoUse::Both, 'standard'];
        yield 'protocol with named methods' => ['TLS 1.3, X25519, ECDSA P-256', CryptoFamily::Classical, CryptoUse::Both, 'small_curve'];
        yield 'hybrid key exchange, classical signature' => ['TLS 1.3, X25519MLKEM768, ECDSA P-256', CryptoFamily::Classical, CryptoUse::Signature, 'small_curve'];
        yield 'post-quantum key exchange, classical certificate' => ['ML-KEM-768 + RSA-2048 Zertifikat', CryptoFamily::Classical, CryptoUse::Signature, 'standard'];
        yield 'post-quantum signature, classical key exchange' => ['ML-DSA-65 + X25519', CryptoFamily::Classical, CryptoUse::KeyEstablishment, null];
        yield 'hybrid signature is hybrid' => ['ML-DSA-65 + ECDSA P-256', CryptoFamily::Hybrid, CryptoUse::None, null];
        yield 'protocol with hybrid group' => ['TLS 1.3 mit X25519MLKEM768', CryptoFamily::Hybrid, CryptoUse::None, null];
        yield 'TLS 1.3 alone is not a method' => ['TLS 1.3', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'TLS with symmetric cipher only is not unaffected' => ['TLS 1.3 AES-256-GCM', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'SSH alone' => ['SSH', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'certificate alone' => ['Server-Zertifikat', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'IPsec IKEv2 alone' => ['IPsec IKEv2', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'TLS version alone says nothing' => ['TLS 1.2', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'free text' => ['Hersteller-Verfahren', CryptoFamily::Unknown, CryptoUse::None, null];
        yield 'empty' => ['', CryptoFamily::Unknown, CryptoUse::None, null];
    }

    #[Test]
    #[DataProvider('methods')]
    public function sortsTheMethod(string $text, CryptoFamily $family, CryptoUse $use, ?string $nist): void
    {
        $result = (new CryptoAlgorithmCatalogue())->classify($text);

        self::assertSame($family, $result->family, $text);
        self::assertSame($use, $result->use, $text);
        self::assertSame($nist, $result->nist, $text);
    }

    #[Test]
    public function nothingIsHarmlessByDefault(): void
    {
        self::assertSame(CryptoFamily::Unknown, (new CryptoAlgorithmCatalogue())->classify(null)->family);
        // obsolete methods "belong replaced at once" (#1778): they are due, not waved through
        foreach ([CryptoFamily::Classical, CryptoFamily::Obsolete] as $family) {
            self::assertTrue($family->needsMigration(), $family->value);
        }
        foreach ([CryptoFamily::Hybrid, CryptoFamily::Pqc, CryptoFamily::Unaffected, CryptoFamily::Unknown] as $family) {
            self::assertFalse($family->needsMigration(), $family->value);
        }
    }

    /** The examples of the help text are classified as the help says they are. */
    #[Test]
    public function helpExamplesAreClassifiedAsShown(): void
    {
        $catalogue = new CryptoAlgorithmCatalogue();
        foreach (CryptoAlgorithmCatalogue::examples() as $family => $examples) {
            foreach ($examples as $example) {
                self::assertSame($family, $catalogue->classify($example)->family->value, $example);
            }
        }
    }

    /** REST and MCP show the family the register pages use; other registers show none. */
    #[Test]
    public function theEntryExposesTheFamilyForRestAndMcp(): void
    {
        $crypto = (new \App\Entity\IsmsRegisterEntry(\App\Enum\RegisterType::CRYPTO_OBJECT))->setReference('RSA-2048');
        $other = (new \App\Entity\IsmsRegisterEntry(\App\Enum\RegisterType::MONITORING_SOURCE))->setReference('RSA-2048');

        self::assertSame('classical', $crypto->getQuantumFamily());
        self::assertNull($other->getQuantumFamily());
        self::assertSame('unknown', (new \App\Entity\IsmsRegisterEntry(\App\Enum\RegisterType::CRYPTO_OBJECT))->getQuantumFamily());
    }

    #[Test]
    public function aProtocolWithoutMethodCarriesTheHint(): void
    {
        $catalogue = new CryptoAlgorithmCatalogue();

        self::assertSame('protocol', $catalogue->classify('TLS 1.3')->hint);
        self::assertNull($catalogue->classify('RSA-2048')->hint);
        self::assertNull($catalogue->classify('Hersteller-Verfahren')->hint);
    }

    /** Makes a stale method list noticeable: the sources move (TR-02102-1 yearly, NIST and US texts at will). */
    #[Test]
    public function theMethodListIsReviewedRegularly(): void
    {
        $reviewed = new \DateTimeImmutable(CryptoAlgorithmCatalogue::REVIEWED);
        $limit = $reviewed->modify('+' . CryptoAlgorithmCatalogue::REVIEW_MAX_AGE_MONTHS . ' months');

        self::assertLessThanOrEqual(
            $limit,
            new \DateTimeImmutable('today'),
            'The method list of CryptoAlgorithmCatalogue was last checked on ' . CryptoAlgorithmCatalogue::REVIEWED
            . '. Re-read BSI TR-02102-1, the NIST transitions page and the US statement, adjust patterns, tests and '
            . 'REVIEWED (see the class comment).',
        );
    }
}
