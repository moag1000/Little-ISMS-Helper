<?php

declare(strict_types=1);

namespace App\Twig;

use App\Security\BulkActionAccess;
use Twig\Attribute\AsTwigFunction;

/** `bulk_action_allowed()` for the bulk-action bar (#1597). */
final class BulkActionExtension
{
    public function __construct(private readonly BulkActionAccess $access)
    {
    }

    /** Whether the signed-in person may call the bar action's route; $endpoint null = the page's own path. */
    #[AsTwigFunction('bulk_action_allowed')]
    public function allowed(string $action, ?string $endpoint = null): bool
    {
        return $this->access->allows($action, $endpoint);
    }
}
