<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Document;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Service\PolicyWizard\PolicyDpoStatementService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/** The data protection officer's statement on a policy with privacy text, before its approval (advice, no decision). */
#[RequiresModule('privacy')]
final class PolicyDpoStatementController extends AbstractController
{
    public function __construct(
        private readonly PolicyDpoStatementService $statements,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/document/{id}/dpo-statement', name: 'app_document_dpo_statement', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(PolicyDpoStatementService::ROLE)]
    public function record(Request $request, Document $document): Response
    {
        $this->denyAccessUnlessGranted('view', $document);
        if (!$this->isCsrfTokenValid('dpo_statement' . $document->getId(), $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        $user = $this->getUser();
        if (!$user instanceof User || $user->getTenant()?->getId() !== $document->getTenant()?->getId() || !$this->statements->isRequired($document)) {
            throw $this->createAccessDeniedException();
        }
        try {
            $this->statements->record($document, $user, $request->request->getString('statement'));
            $this->addFlash('success', $this->translator->trans('document.dpo_statement.recorded', [], 'document'));
        } catch (BusinessRuleException) {
            $this->addFlash('error', $this->translator->trans('document.dpo_statement.empty', [], 'document'));
        }

        return $this->redirectToRoute('app_document_show', ['id' => $document->getId(), '_fragment' => 'dpo-statement']);
    }
}
