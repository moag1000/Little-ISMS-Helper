<?php

declare(strict_types=1);

namespace App\Security\Authority;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * S47: who may switch ON a flow that sends organisation data to somebody outside it (external
 * AI endpoint, assistant connection over MCP, online geocoding): the instance super admin, or a
 * person who holds ROLE_DPO as assigned role (not through ROLE_ADMIN). Narrowing is free for
 * every admin. One rule for all three switches, so they cannot drift apart.
 */
final readonly class ExternalFlowApproval
{
    public function __construct(
        private Security $security,
        private ExplicitRole $explicitRole,
    ) {
    }

    public function maySwitchOn(): bool
    {
        $user = $this->security->getUser();

        return $this->security->isGranted('ROLE_SUPER_ADMIN')
            || ($user instanceof User && $this->explicitRole->holdsAssigned($user, 'ROLE_DPO'));
    }
}
