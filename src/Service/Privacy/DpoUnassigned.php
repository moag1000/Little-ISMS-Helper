<?php

declare(strict_types=1);

namespace App\Service\Privacy;

use App\Entity\Tenant;

/** An organisation in which nobody holds ROLE_DPO (duty of {@see DpoUnassignedSource}). */
final readonly class DpoUnassigned
{
    public function __construct(
        public Tenant $tenant,
    ) {
    }
}
