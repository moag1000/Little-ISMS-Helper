<?php

declare(strict_types=1);

namespace App\Service\Audit;

/**
 * A record whose audit entries should say WHICH one in words, not only "ComplianceMapping #17": the description of
 * the entry (created, updated, deleted) carries this label, so the trail stays readable after the record is gone.
 */
interface AuditLabelledInterface
{
    public function getAuditLabel(): string;
}
