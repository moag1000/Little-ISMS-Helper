<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use App\Enum\RegisterType;
use App\Service\Register\RegisterProposal;
use JsonException;

/**
 * Reads a crypto bill of materials (CBOM, CycloneDX 1.6, `cryptographic-asset` components) into register proposals
 * for the crypto inventory. Pure: no database, no file system, so the same answer comes out wherever it is called.
 *
 * Why: the BSI guideline "Umstellung auf PQC" (11.09.2026, section 4.6) names CBOMs as the way suppliers state their
 * cryptographic capabilities, and the inventory (section 4.3) needs exactly these facts. The reader only maps; what a
 * method means for the quantum deadline stays with {@see CryptoAlgorithmCatalogue}, applied to the method text.
 *
 * The file is foreign input: size, depth and component count are limited, every value is cut to what the entry can
 * hold, and a component of another type or an unknown asset type is counted as skipped, never guessed.
 *
 * Source (Ausgabestand): CycloneDX specification 1.6, object `cryptoProperties` (assetType, algorithmProperties,
 * certificateProperties, relatedCryptoMaterialProperties, protocolProperties), cyclonedx.org/docs/1.6/json/.
 */
final class CbomReader
{
    public const int MAX_BYTES = 2_097_152;

    public const int MAX_COMPONENTS = 2000;

    private const int MAX_DEPTH = 32;

    private const int MAX_NESTING = 8;

    /** @var array<string, array<string, mixed>> components by bom-ref, to resolve references between them */
    private array $byRef = [];

    /** @var list<array<string, mixed>> */
    private array $flat = [];

    /**
     * @throws CbomException when the text is no CycloneDX document or too large
     */
    public function read(string $json, string $fileName = ''): CbomResult
    {
        if (strlen($json) > self::MAX_BYTES) {
            throw new CbomException(CbomException::TOO_LARGE);
        }
        try {
            $document = json_decode($json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new CbomException(CbomException::NOT_JSON);
        }
        if (!is_array($document) || ($document['bomFormat'] ?? null) !== 'CycloneDX' || !is_array($document['components'] ?? null)) {
            throw new CbomException(CbomException::NOT_CYCLONEDX);
        }

        $this->byRef = [];
        $this->flat = [];
        $this->collect($document['components'], 0);
        if (count($this->flat) > self::MAX_COMPONENTS) {
            throw new CbomException(CbomException::TOO_MANY);
        }

        $origin = $this->origin($document, $fileName);
        $folded = $this->referencedAlgorithms();
        $proposals = [];
        $skipped = 0;
        $merged = 0;
        $seen = [];
        foreach ($this->flat as $component) {
            // a method that a certificate, key or protocol names is written there, not as an entry of its own
            $ref = $component['bom-ref'] ?? null;
            if (is_string($ref) && isset($folded[$ref]) && ($component['cryptoProperties']['assetType'] ?? null) === 'algorithm') {
                ++$merged;
                continue;
            }
            $proposal = $this->proposalOf($component, $origin);
            if ($proposal === null) {
                ++$skipped;
                continue;
            }
            if (isset($seen[$proposal->origin])) {
                continue;
            }
            $seen[$proposal->origin] = true;
            $proposals[] = $proposal;
        }

        return new CbomResult($proposals, $skipped, $merged);
    }

    /** @param array<mixed> $components */
    private function collect(array $components, int $depth): void
    {
        foreach ($components as $component) {
            if (!is_array($component)) {
                continue;
            }
            // stop reading early: a hostile file must not make the walk cost more than the limit allows
            if (count($this->flat) > self::MAX_COMPONENTS) {
                return;
            }
            $this->flat[] = $component;
            $ref = $component['bom-ref'] ?? null;
            if (is_string($ref) && $ref !== '') {
                $this->byRef[$ref] = $component;
            }
            if ($depth < self::MAX_NESTING && is_array($component['components'] ?? null)) {
                $this->collect($component['components'], $depth + 1);
            }
        }
    }

    /**
     * Where the entries come from: product, version, supplier of the described system and the file name, so that
     * "RSA" or "3DES" in the register says which system it belongs to.
     *
     * @param array<mixed> $document
     */
    private function origin(array $document, string $fileName): string
    {
        $metadata = is_array($document['metadata'] ?? null) ? $document['metadata'] : [];
        $product = is_array($metadata['component'] ?? null) ? $metadata['component'] : [];
        $supplier = is_array($product['supplier'] ?? null) ? self::text($product['supplier']['name'] ?? null) : '';
        $parts = array_filter([
            trim(self::text($product['name'] ?? null) . ' ' . self::text($product['version'] ?? null)),
            $supplier,
            self::text(basename(str_replace('\\', '/', $fileName))),
        ], static fn (string $p): bool => $p !== '');

        return $parts === [] ? '' : 'CBOM: ' . implode(' · ', $parts);
    }

    /** @return array<string, true> bom-refs of algorithms that another cryptographic asset names */
    private function referencedAlgorithms(): array
    {
        $refs = [];
        foreach ($this->flat as $component) {
            $props = $component['cryptoProperties'] ?? null;
            if (!is_array($props)) {
                continue;
            }
            $cert = is_array($props['certificateProperties'] ?? null) ? $props['certificateProperties'] : [];
            $material = is_array($props['relatedCryptoMaterialProperties'] ?? null) ? $props['relatedCryptoMaterialProperties'] : [];
            $protocol = is_array($props['protocolProperties'] ?? null) ? $props['protocolProperties'] : [];
            $named = [$cert['signatureAlgorithmRef'] ?? null, $cert['subjectPublicKeyRef'] ?? null, $material['algorithmRef'] ?? null];
            foreach (is_array($protocol['cipherSuites'] ?? null) ? $protocol['cipherSuites'] : [] as $suite) {
                foreach (is_array($suite) && is_array($suite['algorithms'] ?? null) ? $suite['algorithms'] : [] as $ref) {
                    $named[] = $ref;
                }
            }
            foreach ($named as $ref) {
                if (is_string($ref) && $ref !== '') {
                    $refs[$ref] = true;
                }
            }
        }

        return $refs;
    }

    /** @param array<string, mixed> $component */
    private function proposalOf(array $component, string $origin): ?RegisterProposal
    {
        if (($component['type'] ?? null) !== 'cryptographic-asset' || !is_array($component['cryptoProperties'] ?? null)) {
            return null;
        }
        $props = $component['cryptoProperties'];
        $assetType = self::text($props['assetType'] ?? null);
        $name = self::text($component['name'] ?? null);
        if ($name === '') {
            return null;
        }

        [$category, $methods] = match ($assetType) {
            'algorithm' => ['other', $this->algorithm($component)],
            'certificate' => ['certificate', $this->certificate($props['certificateProperties'] ?? null)],
            'protocol' => ['protocol', $this->protocol($props['protocolProperties'] ?? null, $name)],
            'related-crypto-material' => ['key', $this->material($props['relatedCryptoMaterialProperties'] ?? null, $name)],
            default => [null, []],
        };
        if ($category === null) {
            return null;
        }

        // the method text is what the catalogue reads: the name of the asset stays a title, the methods go to the text
        $reference = implode(', ', array_values(array_unique(array_filter($methods, static fn (string $m): bool => $m !== ''))));
        $identity = self::text($component['bom-ref'] ?? null);
        $description = trim(self::text($component['description'] ?? null) . ($origin !== '' ? "\n" . $origin : ''));

        return new RegisterProposal(
            RegisterType::CRYPTO_OBJECT,
            mb_substr($name, 0, 255),
            $description !== '' ? mb_substr($description, 0, 2000) : null,
            // stable per component, so a second upload of the same file adds nothing (origin is cut at 120 characters)
            'cbom.' . sha1($assetType . '|' . ($identity !== '' ? $identity : $name)),
            'register.source.cbom',
            category: $category,
            reference: $reference !== '' ? mb_substr($reference, 0, 255) : null,
            reviewBy: $assetType === 'certificate' ? self::dateOf($props['certificateProperties']['notValidAfter'] ?? null) : null,
        );
    }

    /**
     * @param array<string, mixed> $component
     * @return list<string>
     */
    private function algorithm(array $component): array
    {
        $props = is_array($component['cryptoProperties']['algorithmProperties'] ?? null) ? $component['cryptoProperties']['algorithmProperties'] : [];
        $parts = [self::text($component['name'] ?? null)];
        $set = self::text($props['parameterSetIdentifier'] ?? null);
        if ($set !== '' && !str_contains($parts[0], $set)) {
            $parts[0] .= ' ' . $set;
        }
        $curve = self::text($props['curve'] ?? null);
        // "X25519" + "Curve25519" name one thing: a curve that repeats the number of the method's own name is left out
        if ($curve !== '' && !self::sameNumber($parts[0], $curve)) {
            $parts[] = $curve;
        }

        return [trim(implode(' ', $parts))];
    }

    /** @return list<string> */
    private function certificate(mixed $props): array
    {
        if (!is_array($props)) {
            return [];
        }

        return [$this->nameOfRef($props['signatureAlgorithmRef'] ?? null), $this->nameOfRef($props['subjectPublicKeyRef'] ?? null)];
    }

    /** @return list<string> */
    private function material(mixed $props, string $name): array
    {
        if (!is_array($props)) {
            return [$name];
        }
        $algorithm = $this->nameOfRef($props['algorithmRef'] ?? null);
        $size = $props['size'] ?? null;

        // the key size completes the method only where the algorithm names no parameter set of its own ("RSA" + 3072)
        return [$algorithm !== '' && is_int($size) && preg_match('/\d/', $algorithm) !== 1 ? $algorithm . ' ' . $size : $algorithm];
    }

    /** @return list<string> */
    private function protocol(mixed $props, string $name): array
    {
        if (!is_array($props)) {
            return [$name];
        }
        $methods = [trim(strtoupper(self::text($props['type'] ?? null)) . ' ' . self::text($props['version'] ?? null))];
        foreach (is_array($props['cipherSuites'] ?? null) ? $props['cipherSuites'] : [] as $suite) {
            if (!is_array($suite)) {
                continue;
            }
            $methods[] = self::text($suite['name'] ?? null);
            foreach (is_array($suite['algorithms'] ?? null) ? $suite['algorithms'] : [] as $ref) {
                $methods[] = $this->nameOfRef($ref);
            }
        }

        return $methods;
    }

    private function nameOfRef(mixed $ref): string
    {
        if (!is_string($ref) || !isset($this->byRef[$ref])) {
            return '';
        }
        $target = $this->byRef[$ref];
        $type = $target['cryptoProperties']['assetType'] ?? null;
        if ($type === 'algorithm') {
            return $this->algorithm($target)[0];
        }
        // a key is named by its method, not by its own name ("Gateway-Schlüssel")
        if ($type === 'related-crypto-material') {
            return $this->material($target['cryptoProperties']['relatedCryptoMaterialProperties'] ?? null, '')[0] ?? '';
        }

        return self::text($target['name'] ?? null);
    }

    /** "2027-02-15T00:00:00Z" → "2027-02-15"; anything that is no date is nothing. */
    private static function dateOf(mixed $value): ?string
    {
        $text = self::text($value);
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $text, $m) !== 1 || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }

    /** Both texts carry the same run of at least three digits ("X25519", "Curve25519"). */
    private static function sameNumber(string $a, string $b): bool
    {
        preg_match_all('/\d{3,}/', $a, $inA);
        preg_match_all('/\d{3,}/', $b, $inB);

        return array_intersect($inA[0], $inB[0]) !== [];
    }

    /** A scalar as single-line text without control characters; anything else is empty. */
    private static function text(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }

        return trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) $value));
    }
}
