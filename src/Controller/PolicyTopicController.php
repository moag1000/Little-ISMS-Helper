<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Document;
use App\Entity\User;
use App\Enum\DocumentStatus;
use App\Repository\DocumentRepository;
use App\Repository\PolicyTemplateRepository;
use App\Service\PolicyWizard\PolicyTranslationDomains;
use App\Service\PolicyWizard\SingleTopicPolicyRun;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Richtlinie erzeugen": one policy from what the organisation has recorded, without the
 * wizard steps ({@see SingleTopicPolicyRun}). Lands on the draft, where the document
 * lifecycle offers "Zur Prüfung" and "Freigeben".
 */
final class PolicyTopicController extends AbstractController
{
    public function __construct(
        private readonly SingleTopicPolicyRun $singleTopicRun,
        private readonly PolicyTemplateRepository $templates,
        private readonly TenantContext $tenantContext,
        private readonly TranslatorInterface $translator,
        private readonly DocumentRepository $documents,
    ) {
    }

    /** The form on the wizard page, embedded with render(controller(...)). */
    #[IsGranted('POLICY_WIZARD_RUN_TARGETED')]
    public function form(): Response
    {
        $topics = [];
        foreach ($this->templates->findActiveByStandard('iso27001') as $template) {
            $topic = $template->getTopic();
            if ($topic !== null) {
                $topics[$topic] = PolicyTranslationDomains::translate(
                    $this->translator,
                    $template->getTitleTranslationKey() ?? '',
                    'iso27001',
                ) ?? $topic;
            }
        }
        asort($topics);

        return $this->render('policy_wizard/_topic_generate.html.twig', ['topics' => $topics]);
    }

    #[Route('/policy-wizard/topic', name: 'app_policy_wizard_topic_generate', methods: ['POST'])]
    #[IsGranted('POLICY_WIZARD_RUN_TARGETED')]
    #[IsCsrfTokenValid('policy_wizard_topic', tokenKey: '_token')]
    public function generate(Request $request): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $user = $this->getUser();
        $topic = (string) $request->request->get('topic', '');
        $known = array_map(
            static fn ($template): ?string => $template->getTopic(),
            $this->templates->findActiveByStandard('iso27001'),
        );
        if ($tenant === null || !$user instanceof User || !\in_array($topic, $known, true)) {
            $this->addFlash('warning', 'policy_wizard.topic_generate.unknown');

            return $this->redirectToRoute('app_policy_wizard_index');
        }

        $documentIds = $this->singleTopicRun->generate($tenant, $user, $topic);
        if ($documentIds === []) {
            $this->addFlash('warning', 'policy_wizard.topic_generate.nothing');

            return $this->redirectToRoute('app_policy_wizard_index');
        }
        $document = $this->documents->find($documentIds[0]);
        // A policy in review is left as the reviewers got it (DocumentGenerator); say so instead of "generated".
        if ($document instanceof Document && $document->getStatus() === DocumentStatus::InReview->value) {
            $this->addFlash('warning', 'policy_wizard.topic_generate.in_review');
        } else {
            $this->addFlash('success', 'policy_wizard.topic_generate.done');
        }

        return $this->redirectToRoute('app_document_show', ['id' => $documentIds[0]]);
    }
}
