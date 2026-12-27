<?php

declare(strict_types=1);

namespace App\Lifecycle\FourEyes;

use App\Entity\FourEyesApprovalRequest;
use App\Entity\User;

/**
 * The two questions every place that shows a counter-sign request asks (#1656): may this person confirm it, and
 * what does it say in words. One implementation ({@see LifecycleCountersign}); the inbox, Mein Tag and the live
 * counter depend on this contract.
 */
interface CountersignDecisions
{
    public function mayConfirm(FourEyesApprovalRequest $request, User $user): bool;

    /**
     * @return array{process: string, record: string, link: ?string, from: ?string, to: ?string, reason: ?string}
     */
    public function describe(FourEyesApprovalRequest $request): array;
}
