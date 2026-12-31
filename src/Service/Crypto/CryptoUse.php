<?php

declare(strict_types=1);

namespace App\Service\Crypto;

/** What a method is used for; the BSI deadline differs (key agreement 2031, signatures 2035). */
enum CryptoUse: string
{
    case KeyEstablishment = 'key_establishment';
    case Signature = 'signature';
    /** RSA and the like: the entry does not say which, so the stricter deadline applies. */
    case Both = 'both';
    case None = 'none';
}
