<?php

declare(strict_types=1);

namespace App\Service\Deadline;

/**
 * A {@see DeadlineSource} that can say which table it reads, so {@see ObligationInbox} skips it when one
 * probe query shows the organisation has no matching record (W12: most organisations leave most of the ~55
 * duty types empty, and each empty type cost a query). A source whose records come from more than the
 * probed class, or that must always run, returns null.
 */
interface ProbesExistence
{
    public function existenceProbe(): ?ExistenceProbe;
}
