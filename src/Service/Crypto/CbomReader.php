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
    public function read(string $json): CbomResult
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

        $proposals = [];
        $skipped = 0;
        $seen = [];
        foreach ($this->flat as $component) {
            $proposal = $this->proposalOf($component);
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

        return new CbomResult($proposals, $skipped);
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

    /** @param array<string, mixed> $component */
    private function proposalOf(array $component): ?RegisterProposal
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
        $description = self::text($component['description'] ?? null);

        return new RegisterProposal(
            RegisterType::CRYPTO_OBJECT,
            mb_substr($name, 0, 255),
            $description !== '' ? mb_substr($description, 0, 2000) : null,
            // stable per component, so a second upload of the same file adds nothing (origin is cut at 120 characters)
            'cbom.' . sha1($assetType . '|' . ($identity !== '' ? $identity : $name)),
            'register.source.cbom',
            category: $category,
            reference: $reference !== '' ? mb_substr($reference, 0, 255) : null,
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
        if (self::text($props['curve'] ?? null) !== '') {
            $parts[] = self::text($props['curve']);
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
        $methods = [trim(self::text($props['type'] ?? null) . ' ' . self::text($props['version'] ?? null))];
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
        if (($target['cryptoProperties']['assetType'] ?? null) === 'algorithm') {
            return $this->algorithm($target)[0];
        }

        return self::text($target['name'] ?? null);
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
