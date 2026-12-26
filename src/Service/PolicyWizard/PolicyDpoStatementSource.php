<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Entity\Tenant;
use App\Repository\DocumentRepository;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use DateTimeInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Mein Tag" for the data protection officer: a policy with privacy text is in review and waits for the statement
 * (the guard blocks its approval until then). Ends with the statement, or when the text is changed back to review.
 */
final class PolicyDpoStatementSource implements DeadlineSource
{
    public function __construct(
        private readonly DocumentRepository $documents,
        private readonly PolicyDpoStatementService $statements,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function slug(): string
    {
        return 'policy_dpo_statement';
    }

    public function label(): string
    {
        return 'DSB-Stellungnahme zu Richtlinie';
    }

    public function requiredModule(): string
    {
        return 'privacy';
    }

    /** @return list<PolicyDpoStatementRequest> */
    public function findOpen(Tenant $tenant): iterable
    {
        $open = [];
        foreach ($this->documents->findBy(['tenant' => $tenant, 'status' => 'in_review']) as $document) {
            if ($this->statements->isOpen($document)) {
                $open[] = new PolicyDpoStatementRequest($document);
            }
        }

        return $open;
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        return null;
    }

    public function titleOf(object $item): string
    {
        assert($item instanceof PolicyDpoStatementRequest);

        return $this->translator->trans('my_day.policy_dpo_statement_title', ['%title%' => (string) ($item->document->getOriginalFilename() ?? $item->document->getFilename())], 'my_day');
    }

    public function isCompleted(object $item): bool
    {
        assert($item instanceof PolicyDpoStatementRequest);

        return !$this->statements->isOpen($item->document);
    }

    public function refId(object $item): int
    {
        assert($item instanceof PolicyDpoStatementRequest);

        return (int) $item->document->getId();
    }

    public function supports(object $item): bool
    {
        return $item instanceof PolicyDpoStatementRequest;
    }

    public function responsibleOf(object $item): Responsibility
    {
        // The statement is the officer's; admins do not inherit ROLE_DPO and would get a 403 on the form.
        return Responsibility::roles('ROLE_DPO')->withoutAdminFallback();
    }

    public function linkOf(object $item): RecordLink
    {
        assert($item instanceof PolicyDpoStatementRequest);

        return new RecordLink('app_document_show', ['id' => (int) $item->document->getId(), '_fragment' => 'dpo-statement']);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'policy_dpo_statement', leadDays: null, normReference: 'DSGVO Art. 39 Abs. 1 lit. a');
    }
}
