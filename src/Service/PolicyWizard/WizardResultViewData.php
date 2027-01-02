<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Repository\DocumentRepository;

/**
 * View data of the policy wizard result page (generated documents with workflow state and a
 * body snippet). Moved verbatim from PolicyWizardController::complete(); read-only.
 */
final readonly class WizardResultViewData
{
    public const SNIPPET_LENGTH = 280;

    public function __construct(
        private DocumentRepository $documentRepository,
        private CrossCoverageCalculator $crossCoverageCalculator,
    ) {
    }

    /**
     * Hydrate Document rows so the result template can render real titles, standard badges and
     * view/PDF links. Empty input (sandbox / targeted re-run without diff) skips the lookup.
     *
     * @param array<int|string, mixed> $documentIds
     * @return list<array<string, mixed>>
     */
    public function resultDocuments(array $documentIds): array
    {
        $resultDocuments = [];
        if ($documentIds === []) {
            return $resultDocuments;
        }

        foreach ($this->documentRepository->findBy(['id' => $documentIds]) as $doc) {
            $workflow = $this->crossCoverageCalculator->findActiveWorkflowFor($doc);
            $body = $doc->getEffectivePolicyBody();
            $bodyChars = is_string($body) && $body !== '' ? mb_strlen($body) : 0;
            $resultDocuments[] = [
                'id' => $doc->getId(),
                'title' => $doc->getOriginalFilename() ?: $doc->getFilename() ?: ('Document #' . $doc->getId()),
                'standard' => $doc->getGeneratedFromTemplate()?->getStandard(),
                'workflow_id' => $workflow?->getId(),
                'workflow_status' => $workflow?->getStatus(),
                'approval_history' => $workflow?->getApprovalHistory() ?? [],
                'body_snippet' => is_string($body) ? self::snippet($body) : null,
                'body_chars' => $bodyChars,
            ];
        }

        return $resultDocuments;
    }

    /**
     * First ~280 characters of a policy body with Markdown heading/bullet/quote markers and
     * whitespace runs stripped; null for an empty body.
     */
    public static function snippet(string $body): ?string
    {
        if ($body === '') {
            return null;
        }

        $stripped = preg_replace('/^#+\s+|^\*+\s*|^>\s+/m', '', $body) ?? $body;
        $stripped = preg_replace('/\s+/', ' ', $stripped) ?? $stripped;
        $stripped = trim($stripped);

        return mb_strlen($stripped) > self::SNIPPET_LENGTH
            ? mb_substr($stripped, 0, self::SNIPPET_LENGTH) . '…'
            : $stripped;
    }
}
