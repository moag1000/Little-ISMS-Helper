<?php

declare(strict_types=1);

namespace App\Service\Crypto;

use RuntimeException;

/** A CBOM that cannot be read; the message is the translation key of the reason (domain `register`). */
final class CbomException extends RuntimeException
{
    public const string NO_FILE = 'register.cbom.error.no_file';

    public const string TOO_LARGE = 'register.cbom.error.too_large';

    public const string NOT_JSON = 'register.cbom.error.not_json';

    public const string NOT_CYCLONEDX = 'register.cbom.error.not_cyclonedx';

    public const string TOO_MANY = 'register.cbom.error.too_many';
}
