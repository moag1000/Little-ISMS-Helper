<?php

declare(strict_types=1);

namespace App\Tests\Service\Crypto;

use App\Service\Crypto\CbomException;
use App\Service\Crypto\CbomReader;
use App\Service\Crypto\CryptoAlgorithmCatalogue;
use App\Service\Crypto\CryptoFamily;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** A CBOM (CycloneDX 1.6) becomes inventory proposals whose method text the catalogue can classify. */
final class CbomReaderTest extends TestCase
{
    private const string BOM = <<<'JSON'
    {
      "bomFormat": "CycloneDX", "specVersion": "1.6",
      "components": [
        {"type": "library", "name": "openssl"},
        {"type": "cryptographic-asset", "bom-ref": "alg-rsa", "name": "RSA", "cryptoProperties": {"assetType": "algorithm", "algorithmProperties": {"primitive": "pke", "parameterSetIdentifier": "2048"}}},
        {"type": "cryptographic-asset", "bom-ref": "alg-mlkem", "name": "ML-KEM-768", "cryptoProperties": {"assetType": "algorithm", "algorithmProperties": {"primitive": "kem"}}},
        {"type": "cryptographic-asset", "bom-ref": "alg-aes", "name": "AES-256-GCM", "cryptoProperties": {"assetType": "algorithm"}},
        {"type": "cryptographic-asset", "bom-ref": "cert-1", "name": "portal.example", "description": "Kundenportal", "cryptoProperties": {"assetType": "certificate", "certificateProperties": {"signatureAlgorithmRef": "alg-rsa"}}},
        {"type": "cryptographic-asset", "bom-ref": "proto-1", "name": "TLS im Rechenzentrum", "cryptoProperties": {"assetType": "protocol", "protocolProperties": {"type": "tls", "version": "1.3", "cipherSuites": [{"name": "TLS_AES_256_GCM_SHA384", "algorithms": ["alg-aes", "alg-mlkem"]}]}}},
        {"type": "cryptographic-asset", "bom-ref": "key-1", "name": "Signierschluessel", "cryptoProperties": {"assetType": "related-crypto-material", "relatedCryptoMaterialProperties": {"type": "private-key", "size": 3072, "algorithmRef": "alg-rsa"}}},
        {"type": "cryptographic-asset", "name": "Mystery", "cryptoProperties": {"assetType": "unheard-of"}}
      ]
    }
    JSON;

    #[Test]
    public function itMapsEachAssetTypeToACategoryAndMethodText(): void
    {
        $result = (new CbomReader())->read(self::BOM);
        $byTitle = [];
        foreach ($result->proposals as $p) {
            $byTitle[$p->title] = $p;
        }

        self::assertSame(6, count($result->proposals));
        self::assertSame(2, $result->skipped, 'a plain library and an unknown asset type are counted, not guessed');
        self::assertSame('certificate', $byTitle['portal.example']->category);
        self::assertSame('RSA 2048', $byTitle['portal.example']->reference, 'the certificate names its signature method through the reference');
        self::assertSame('Kundenportal', $byTitle['portal.example']->description);
        self::assertSame('protocol', $byTitle['TLS im Rechenzentrum']->category);
        self::assertStringContainsString('TLS_AES_256_GCM_SHA384', (string) $byTitle['TLS im Rechenzentrum']->reference);
        self::assertStringContainsString('ML-KEM-768', (string) $byTitle['TLS im Rechenzentrum']->reference);
        self::assertSame('key', $byTitle['Signierschluessel']->category);
        self::assertSame('RSA 2048', $byTitle['Signierschluessel']->reference);
    }

    #[Test]
    public function theTextIsWhatTheCatalogueClassifies(): void
    {
        $result = (new CbomReader())->read(self::BOM);
        $catalogue = new CryptoAlgorithmCatalogue();
        $families = [];
        foreach ($result->proposals as $p) {
            $families[$p->title] = $catalogue->classify($p->reference)->family;
        }

        self::assertSame(CryptoFamily::Classical, $families['portal.example']);
        self::assertSame(CryptoFamily::Pqc, $families['TLS im Rechenzentrum'], 'symmetric suite plus ML-KEM: no classical part left');
        self::assertSame(CryptoFamily::Classical, $families['Signierschluessel']);
    }

    #[Test]
    public function theOriginIsStableSoASecondUploadAddsNothing(): void
    {
        $first = (new CbomReader())->read(self::BOM);
        $second = (new CbomReader())->read(self::BOM);

        self::assertSame(array_map(static fn ($p) => $p->origin, $first->proposals), array_map(static fn ($p) => $p->origin, $second->proposals));
        self::assertCount(6, array_unique(array_map(static fn ($p) => $p->origin, $first->proposals)));
    }

    /** @return iterable<string, array{string, string}> */
    public static function badFiles(): iterable
    {
        yield 'no json' => ['not json', CbomException::NOT_JSON];
        yield 'other format' => ['{"bomFormat": "SPDX", "components": []}', CbomException::NOT_CYCLONEDX];
        yield 'no components' => ['{"bomFormat": "CycloneDX"}', CbomException::NOT_CYCLONEDX];
        yield 'too large' => [str_repeat(' ', CbomReader::MAX_BYTES + 1), CbomException::TOO_LARGE];
        yield 'too many' => [
            json_encode(['bomFormat' => 'CycloneDX', 'components' => array_fill(0, CbomReader::MAX_COMPONENTS + 1, ['type' => 'library', 'name' => 'x'])], JSON_THROW_ON_ERROR),
            CbomException::TOO_MANY,
        ];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('badFiles')]
    public function foreignInputIsRefusedWithAReason(string $json, string $reason): void
    {
        try {
            (new CbomReader())->read($json);
            self::fail('expected a refusal');
        } catch (CbomException $e) {
            self::assertSame($reason, $e->getMessage());
        }
    }

    #[Test]
    public function controlCharactersAndLongValuesAreCut(): void
    {
        $json = json_encode(['bomFormat' => 'CycloneDX', 'components' => [[
            'type' => 'cryptographic-asset', 'name' => "Evil\n\x07" . str_repeat('x', 400), 'description' => str_repeat('d', 5000),
            'cryptoProperties' => ['assetType' => 'algorithm'],
        ]]], JSON_THROW_ON_ERROR);
        $p = (new CbomReader())->read($json)->proposals[0];

        self::assertLessThanOrEqual(255, mb_strlen($p->title));
        self::assertStringNotContainsString("\n", $p->title);
        self::assertLessThanOrEqual(2000, mb_strlen((string) $p->description));
        self::assertLessThanOrEqual(120, strlen($p->origin));
    }

    #[Test]
    public function everyReasonHasAGermanAndEnglishText(): void
    {
        $reasons = array_values((new \ReflectionClass(CbomException::class))->getConstants());
        self::assertCount(5, $reasons);
        foreach (['de', 'en'] as $locale) {
            $yaml = \Symfony\Component\Yaml\Yaml::parseFile(__DIR__ . '/../../../translations/register.' . $locale . '.yaml');
            foreach ($reasons as $key) {
                $node = $yaml;
                foreach (explode('.', (string) $key) as $part) {
                    $node = $node[$part] ?? null;
                }
                self::assertIsString($node, $key . ' is missing in ' . $locale);
            }
        }
    }
}
