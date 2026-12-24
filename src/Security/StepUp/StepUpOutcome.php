<?php

declare(strict_types=1);

namespace App\Security\StepUp;

enum StepUpOutcome: string
{
    case Ok = 'ok';
    /** Nothing was submitted. */
    case Missing = 'missing';
    case Invalid = 'invalid';
    case Throttled = 'throttled';
    /** The account has neither a local password nor an active second factor: there is nothing to prove with. */
    case Unavailable = 'unavailable';

    /** Translation key (domain `mfa`) for the flash that tells the person why the change did not happen. */
    public function flashKey(): string
    {
        return 'mfa.step_up.error.' . $this->value;
    }
}
