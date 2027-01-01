<?php

declare(strict_types=1);

namespace App\Service\Crypto;

/**
 * Sorts the free text "Verfahren und Parameter" of a crypto inventory entry into a {@see CryptoFamily}.
 *
 * Pure and without configuration, so the entity, the assessor and the REST output read the same answer.
 * Order of the checks: quantum-safe and classical parts together are `Hybrid`; classical alone is the migration
 * case; symmetric methods and hashes are unaffected; DES, RC4, MD5 and SHA-1 are obsolete; anything else is
 * `Unknown` and stays visible as such.
 *
 * Sources (Ausgabestand):
 *  - classical vs. quantum-safe, hybrid: BSI TR-02102-1 Version 2026-01, chapters 2.1 to 2.4 (23.01.2026).
 *  - `nist` column: NIST "Cryptographic Algorithm Transitions" (csrc.nist.gov, 30.12.2026) for small curves and
 *    the larger classical methods; the joint statement ODNI/ONCD/NSA/CISA/NIST of 30.12.2026 for DSA, deprecated
 *    DH groups and pairing-based cryptography. Where those texts name no status the column stays empty.
 */
final class CryptoAlgorithmCatalogue
{
    /**
     * Date the method lists below were last checked against the sources above. Maintenance: when BSI TR-02102-1,
     * the NIST transitions page or the US statement change, re-read them, adjust the patterns and the tests, then
     * set this date. `CryptoAlgorithmCatalogueTest::theMethodListIsReviewedRegularly` fails when it is too old.
     */
    public const string REVIEWED = '2026-12-31';

    /** Months after which the review is overdue (the BSI revises its technical guideline about once a year). */
    public const int REVIEW_MAX_AGE_MONTHS = 15;

    /** Quantum-safe on their own (FIPS 203/204/205, stateful hash signatures, TR-02102-1 chapter 2.4 and 5.3.4). */
    private const string PQC = '/mlkem|kyber|mldsa|dilithium|slhdsa|sphincs|frodokem|mceliece|(?<![a-z])hqc|fndsa|falcon|xmss|(?<![a-z])(lms|hss)(?![a-z])|postquantum|pqc/';

    /** Key agreement and encryption that a quantum computer breaks. */
    private const string KEY = '/(?<![a-z])rsa|ecdh|x25519|x448|ecies|dlies|elgamal|ffdhe|modp|diffiehellman|(?<![a-z])dhe?(?![a-z])/';

    /** Signatures that a quantum computer breaks. */
    /** The post-quantum methods that establish keys, and those that sign: one covers only its own half of a hybrid. */
    private const string PQC_KEM = '/mlkem|kyber|frodokem|mceliece|(?<![a-z])hqc|postquantum|pqc/';

    private const string PQC_SIGNATURE = '/mldsa|dilithium|slhdsa|sphincs|fndsa|falcon|xmss|(?<![a-z])(lms|hss)(?![a-z])/';

    /** Key exchange names that are not also a signature (RSA is both). */
    private const string KEY_ONLY = '/ecdh|x25519|x448|ecies|dlies|elgamal|ffdhe|modp|diffiehellman|(?<![a-z])dhe?(?![a-z])/';

    private const string SIGNATURE = '/ecdsa|ed25519|ed448|eddsa|(?<![a-z])dsa|(?<![a-z])rsa/';

    /** Curves without a method name in the text: "P-256", "secp384r1", "Brainpool". */
    private const string CURVE = '/(?<!\d)p(224|256|384|521)(?!\d)|secp(224|256|384|521)r1|prime256v1|nistp(256|384|521)|brainpool|curve25519|(?<![a-z])ecc(?![a-z])/';

    private const string UNAFFECTED = '/(?<![a-z])aes|chacha|camellia|sha2|sha3|sha256|sha384|sha512|hmac|cmac|gcm|argon2|pbkdf2|scrypt|bcrypt|blake2|poly1305|(?<![a-z])ascon/';

    private const string OBSOLETE = '/(?<![a-z])(3des|tdea|rc4|rc2|md5|sha1|md4)(?![a-z])/';

    /** "DES" alone only in the joined text: in the word text it would match the German article "des". */
    private const string OBSOLETE_DES = '/(?<![a-z])des(?![a-z])/';

    /** Protocols and certificates: their key exchange and signature are not in the name, so the text must name them. */
    private const string PROTOCOL = '/(?<![a-z])(tls|ssl|ssh|ipsec|ikev?[12]?|vpn|wireguard|openvpn|https|smime|pgp|gpg|x509|zertifikat|certificate|cert)(?![a-z])|ssltls/';

    public function classify(?string $reference): CryptoClassification
    {
        $joined = self::normalise((string) $reference);
        // the joined text finds "ecdsap256", the word text keeps the boundary in "AES-256-GCM, RSA-3072"
        $text = $joined === '' ? '' : $joined . ' ' . self::words((string) $reference);
        if ($text === '') {
            return new CryptoClassification(CryptoFamily::Unknown);
        }

        $pqc = preg_match(self::PQC, $text) === 1;
        $key = preg_match(self::KEY, $text) === 1;
        $signature = preg_match(self::SIGNATURE, $text) === 1;
        $curve = preg_match(self::CURVE, $text) === 1;
        $classical = $key || $signature || $curve;

        if ($pqc && $classical) {
            // "X25519MLKEM768, ECDSA P-256" is hybrid only in the key exchange: the signature stays classical and
            // is the strictest open statement (#1778). Only what the post-quantum part does not cover counts.
            $openKey = preg_match(self::PQC_KEM, $text) !== 1
                && (preg_match(self::KEY_ONLY, $text) === 1 || ($key && preg_match(self::PQC_SIGNATURE, $text) !== 1));
            $openSignature = $signature && preg_match(self::PQC_SIGNATURE, $text) !== 1;
            if ($openKey || $openSignature) {
                $use = $openKey && $openSignature ? CryptoUse::Both : ($openSignature ? CryptoUse::Signature : CryptoUse::KeyEstablishment);

                return new CryptoClassification(CryptoFamily::Classical, $use, self::nistOf($text), 'hybrid_open');
            }

            return new CryptoClassification(CryptoFamily::Hybrid);
        }
        if ($pqc) {
            return new CryptoClassification(CryptoFamily::Pqc);
        }
        if ($classical) {
            return new CryptoClassification(CryptoFamily::Classical, self::useOf($key, $signature, $text), self::nistOf($text));
        }
        // "TLS 1.3 with AES-256-GCM" says nothing about the key exchange: not "unaffected", but to be named
        if (preg_match(self::PROTOCOL, $text) === 1) {
            return new CryptoClassification(CryptoFamily::Unknown, hint: 'protocol');
        }
        // "SHA-1" must not be read as the unaffected hash family
        if (preg_match(self::OBSOLETE, $text) === 1 || preg_match(self::OBSOLETE_DES, $joined) === 1) {
            return new CryptoClassification(CryptoFamily::Obsolete);
        }
        if (preg_match(self::UNAFFECTED, $text) === 1) {
            return new CryptoClassification(CryptoFamily::Unaffected);
        }

        return new CryptoClassification(CryptoFamily::Unknown);
    }

    /** Examples per family for the help text: what a layperson may type, grouped the way the register sorts it. */
    public static function examples(): array
    {
        return [
            CryptoFamily::Classical->value => ['RSA-2048', 'ECDSA P-256', 'Ed25519', 'X25519', 'DH-2048', 'DSA'],
            CryptoFamily::Hybrid->value => ['X25519MLKEM768', 'SecP256r1MLKEM768', 'ML-KEM-768 + X25519'],
            CryptoFamily::Pqc->value => ['ML-KEM-768', 'ML-DSA-65', 'SLH-DSA', 'XMSS'],
            CryptoFamily::Unaffected->value => ['AES-256-GCM', 'ChaCha20-Poly1305', 'SHA-256', 'HMAC-SHA-256'],
            CryptoFamily::Obsolete->value => ['3DES', 'RC4', 'MD5', 'SHA-1'],
        ];
    }

    /** Lower case with the separators turned into word gaps ("TLS 1.3" and "aes-256-gcm, rsa" keep their boundaries). */
    private static function words(string $reference): string
    {
        $words = (string) preg_replace('/[\s_\-.\/+,;:()]+/u', ' ', mb_strtolower($reference));

        // "ML-DSA" and "SLH-DSA" must stay one word, or the "DSA" in them reads as the classical signature
        return (string) preg_replace('/(?<![a-z])(ml|slh|fn|ml) (dsa|kem)/', '$1$2', $words);
    }

    /** Lower case, without separators: "ECDSA P-256" and "ecdsa_p256" read the same. */
    private static function normalise(string $reference): string
    {
        $text = mb_strtolower($reference);
        // keep "ML-KEM" and "SHA-1" apart from neighbouring digits and words, drop only separators
        return (string) preg_replace('/[\s_\-.\/+,]+/u', '', $text);
    }

    private static function useOf(bool $key, bool $signature, string $text): CryptoUse
    {
        // a bare curve name says nothing about the use
        if ($key && $signature) {
            return CryptoUse::Both;
        }
        if ($signature) {
            return CryptoUse::Signature;
        }
        if ($key) {
            return CryptoUse::KeyEstablishment;
        }

        return preg_match(self::CURVE, $text) === 1 ? CryptoUse::Both : CryptoUse::None;
    }

    private static function nistOf(string $text): ?string
    {
        if (preg_match('/(?<![a-z])dsa|pairing/', $text) === 1) {
            return 'immediate';
        }
        if (preg_match('/(?<!\d)p(224|256)(?!\d)|secp(224|256)r1|prime256v1|nistp256|ed25519/', $text) === 1) {
            return 'small_curve';
        }
        if (preg_match('/(?<![a-z])rsa|(?<!\d)p(384|521)(?!\d)|secp(384|521)r1|nistp(384|521)|ed448|ffdhe/', $text) === 1) {
            return 'standard';
        }

        return null;
    }
}
