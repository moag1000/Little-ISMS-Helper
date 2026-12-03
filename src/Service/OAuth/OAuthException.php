<?php

declare(strict_types=1);

namespace App\Service\OAuth;

/** An OAuth error with its RFC 6749 error code (invalid_request, invalid_grant, ...). */
final class OAuthException extends \RuntimeException
{
    public function __construct(public readonly string $error, string $description, public readonly int $status = 400)
    {
        parent::__construct($description);
    }
}
