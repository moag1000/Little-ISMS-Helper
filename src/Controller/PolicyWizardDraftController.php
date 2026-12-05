<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\WizardRun;
use App\Repository\WizardRunRepository;
use App\Security\Voter\PolicyWizardVoter;
use App\Service\PolicyWizard\WizardStepKeys;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Als Entwurf sichern" in the policy wizard: the raw values of the current step are stored with the
 * run, without validation and without advancing. No effect on the run's inputs (the generator never
 * reads them); the step shows them again as its defaults. A deliberate click, not an autosave.
 */
final class PolicyWizardDraftController extends AbstractController
{
    /** Upper bound of a saved draft (raw form values of one step). */
    private const int MAX_DRAFT_BYTES = 65536;

    public function __construct(
        private readonly WizardRunRepository $wizardRunRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/policy-wizard/run/{runId}/step/{step}/draft', name: 'app_policy_wizard_step_draft', methods: ['POST'], requirements: ['runId' => '\d+', 'step' => '[a-z_]+'])]
    #[IsGranted('POLICY_WIZARD_RUN_FULL')]
    #[IsCsrfTokenValid('policy_wizard_step', tokenKey: '_token')]
    public function stepDraft(int $runId, string $step, Request $request): Response
    {
        $run = $this->wizardRunRepository->find($runId);
        $attribute = match ($run?->getMode()) {
            WizardStepKeys::MODE_TARGETED => PolicyWizardVoter::RUN_TARGETED,
            WizardStepKeys::MODE_SANDBOX => PolicyWizardVoter::RUN_SANDBOX,
            default => PolicyWizardVoter::RUN_FULL,
        };
        if (!$run instanceof WizardRun || !$this->isGranted($attribute, $run->getTenant()) || $run->getStep() !== $step) {
            $this->addFlash('warning', $this->translator->trans('policy_wizard.error.access_denied', [], 'policy_wizard'));

            return $this->redirectToRoute('app_policy_wizard_index');
        }

        $values = $request->request->all();
        unset($values['_token']);
        if (\strlen((string) json_encode($values)) > self::MAX_DRAFT_BYTES) {
            $this->addFlash('warning', $this->translator->trans('policy_wizard.draft.too_large', [], 'policy_wizard'));
        } else {
            $run->setDraftFor($step, $values);
            $this->entityManager->flush();
            $this->addFlash('success', $this->translator->trans('policy_wizard.draft.saved', [], 'policy_wizard'));
        }

        return $this->redirectToRoute('app_policy_wizard_step_show', ['runId' => $run->getId(), 'step' => $step]);
    }
}
