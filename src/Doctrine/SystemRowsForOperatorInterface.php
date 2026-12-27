<?php

declare(strict_types=1);

namespace App\Doctrine;

/**
 * Marker for entities whose rows without an organisation (written by the system: the post-update run, the command
 * line, jobs) belong to the instance, not to an organisation. {@see TenantFilter} shows them to the instance operator
 * (super admin) in addition to the chosen organisation's rows, and to nobody else.
 */
interface SystemRowsForOperatorInterface
{
}
