<?php

declare(strict_types=1);

namespace App\Security\Token;

/**
 * Bearer tokens in links nobody logs in for (supplier questionnaire, Trust Center).
 *
 * The database holds only the SHA-256 of the token (S37b, T18): a leaked copy of the
 * table, a backup or a read-only SQL account then yields no working link. The token
 * itself is 192–256 random bits, so a plain unsalted hash is enough — there is nothing
 * to guess or brute-force; the lookup stays one indexed equality on the hash.
 *
 * The clear text exists once, in the moment {@see self::issue()} returns it (the admin
 * sees the link right then); after that only the hash is known.
 */
final class PublicLinkToken
{
    /** Hex length of a stored hash. */
    public const int HASH_LENGTH = 64;

    /** @param positive-int $bytes random bytes (hex doubles the length of the token) */
    public static function issue(int $bytes = 32): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /**
     * A hash no token produces: stored in place of a link that must not work (revoked, or
     * restored from a file — a backup never brings a link back to life).
     */
    public static function unusable(): string
    {
        return self::hash(random_bytes(32));
    }

    public static function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(?string $storedHash, #[\SensitiveParameter] string $token): bool
    {
        return $storedHash !== null && $storedHash !== '' && hash_equals($storedHash, self::hash($token));
    }
}
