<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Document;

/** A policy waiting for the data protection officer's statement (duty of {@see PolicyDpoStatementSource}). */
final readonly class PolicyDpoStatementRequest
{
    public function __construct(
        public Document $document,
    ) {
    }
}
