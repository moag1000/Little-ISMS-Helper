<?php

declare(strict_types=1);

namespace App\Exception\Security;

use App\Exception\AppException;

/**
 * A flush tried to change or remove a stored audit-log entry (S46, AL-34): the log is append-only.
 */
final class AuditLogAppendOnlyException extends AppException
{
}
