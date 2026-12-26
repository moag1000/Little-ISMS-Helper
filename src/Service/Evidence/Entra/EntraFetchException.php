<?php

declare(strict_types=1);

namespace App\Service\Evidence\Entra;

/** A retrieval from Microsoft failed. The message names the step and Microsoft's error code, never a secret or a name. */
final class EntraFetchException extends \RuntimeException
{
}
