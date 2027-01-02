<?php

declare(strict_types=1);

namespace App\Service\Crypto;

/**
 * How a cryptographic method stands against a quantum computer. `Unknown` is a state of its own: a method the
 * catalogue does not know is never shown as harmless.
 */
enum CryptoFamily: string
{
    /** Broken by a large quantum computer (RSA, Diffie-Hellman, elliptic curves, DSA): the migration case. */
    case Classical = 'classical';
    /** Classical and quantum-safe method combined (BSI TR-02102-1, remark 2.4). */
    case Hybrid = 'hybrid';
    /** Quantum-safe on its own (ML-KEM, ML-DSA, SLH-DSA, …). */
    case Pqc = 'pqc';
    /** Symmetric method or hash: not the subject of the quantum migration. */
    case Unaffected = 'unaffected';
    /** Broken or withdrawn long before quantum computers (DES, RC4, MD5, SHA-1): replace today. */
    case Obsolete = 'obsolete';
    case Unknown = 'unknown';

    /** Only these entries owe a migration. */
    public function needsMigration(): bool
    {
        // Obsolete methods are due at once (their own wording: "replace immediately"), classical ones by the deadline
        return $this === self::Classical || $this === self::Obsolete;
    }
}
