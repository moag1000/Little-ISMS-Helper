<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use RuntimeException;

/** A CBOM that cannot be read; the message is the translation suffix `register.cbom.error.<reason>`. */
final class CbomException extends RuntimeException
{
}
