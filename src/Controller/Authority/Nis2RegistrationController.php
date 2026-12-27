<?php

declare(strict_types=1);

namespace App\Controller\Authority;

use App\Attribute\RequiresModule;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\Tenant;
use App\Form\Authority\Nis2RegistrationProfileType;
use App\Security\Voter\Authority\Nis2RegistrationProfileVoter;
use App\Service\AuditLogger;
use App\Service\Authority\Nis2BsiRegistrationService;
use App\Service\ModuleConfigurationService;
use App\Service\Nis2\Nis2ApplicabilityAssessor;
use App\Service\TenantContext;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * NIS-2 BSI-Portal Yearly Re-Registration Controller.
 *
 * Routes:
 *  GET  /authority/nis2-registration         — index: profile overview
 *  GET  /authority/nis2-registration/edit    — edit form
 *  POST /authority/nis2-registration/edit    — save form
 *  GET  /authority/nis2-registration/export  — download BSI-Portal JSON
 *  POST /authority/nis2-registration/mark-reported — the people the deadline reaches confirm the BSI submission
 *
 * Module gate: nis2_dora
 * RBAC: ROLE_MANAGER or a named contact of the profile for VIEW/EDIT/EXPORT;
 * the same people for MARK_REPORTED (whoever the deadline reaches closes it)
 */
// @no-module-gate-required: every action checks nis2_dora (the duty's module; the profile rows are hub data of eu_authority_reporting)
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/authority/nis2-registration', name: 'nis2_registration_')]
// ROLE_USER here; Nis2RegistrationProfileVoter decides per action (manager,
// or a named contact of the profile).
#[IsGranted('ROLE_USER')]
final class Nis2RegistrationController extends AbstractController
{
    use ModuleGatedControllerTrait;

    public function __construct(
        private readonly Nis2BsiRegistrationService $registrationService,
        private readonly Nis2ApplicabilityAssessor $assessor,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly ModuleConfigurationService $moduleService,
        private readonly TranslatorInterface $translator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    // ─── Index ────────────────────────────────────────────────────────────────

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        $profile = $this->profileFor($tenant);
        $this->denyAccessUnlessGranted(Nis2RegistrationProfileVoter::VIEW, $profile);

        $validationErrors = $this->registrationService->validate($profile);

        $proposal = $profile->applicability($this->assessor);

        return $this->render('authority/nis2_registration/index.html.twig', [
            'profile' => $profile,
            'proposal' => $proposal,
            'missingLabels' => array_map(
                fn (string $key): string => $this->translator->trans('nis2_applicability.input.' . $key, [], 'nis2_applicability'),
                $proposal->missing,
            ),
            'validationErrors' => $validationErrors,
            'isComplete' => $validationErrors === [],
        ]);
    }

    // ─── Edit ─────────────────────────────────────────────────────────────────

    #[Route('/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        $profile = $this->profileFor($tenant);
        $this->denyAccessUnlessGranted(Nis2RegistrationProfileVoter::EDIT, $profile);

        $form = $this->createForm(Nis2RegistrationProfileType::class, $profile);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // T4: the page view wrote nothing; the first valid save writes the draft (id for the audit log).
            $this->registrationService->save($profile);
            // NIS-2 Art. 3 (4): the profile notes a change of reported data itself at flush.
            $this->auditLogger->logCustom(
                action: AuditLogger::ACTION_NIS2_REGISTRATION_UPDATED,
                entityType: 'Nis2RegistrationProfile',
                entityId: $profile->getId(),
                description: sprintf(
                    'NIS-2 registration profile updated by %s',
                    $this->getUser()?->getUserIdentifier() ?? 'unknown'
                ),
            );

            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans(
                'eu_authorities.nis2_registration.success.saved',
                [],
                'eu_authorities'
            ));

            return $this->redirectToRoute('nis2_registration_index');
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('authority/nis2_registration/edit.html.twig', [
            'profile' => $profile,
            'form' => $form,
        ], new Response(status: $status));
    }

    // ─── JSON Export ──────────────────────────────────────────────────────────

    #[Route('/export', name: 'export_json', methods: ['GET'])]
    public function exportJson(): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        $profile = $this->profileFor($tenant);
        $this->denyAccessUnlessGranted(Nis2RegistrationProfileVoter::EXPORT, $profile);

        $errors = $this->registrationService->validate($profile);
        if ($errors !== []) {
            $this->addFlash('danger', $this->translator->trans(
                'eu_authorities.nis2_registration.error.profile_incomplete',
                [],
                'eu_authorities'
            ));
            return $this->redirectToRoute('nis2_registration_index');
        }

        $json = $this->registrationService->exportToJson($profile);

        $this->auditLogger->logCustom(
            action: AuditLogger::ACTION_NIS2_REGISTRATION_EXPORTED,
            entityType: 'Nis2RegistrationProfile',
            entityId: $profile->getId(),
            description: sprintf(
                'NIS-2 registration profile exported as JSON by %s',
                $this->getUser()?->getUserIdentifier() ?? 'unknown'
            ),
        );

        $filename = sprintf(
            'nis2-registration-%s-%s.json',
            preg_replace('/[^a-z0-9]+/i', '-', $tenant->getName() ?? 'export'),
            (new DateTimeImmutable())->format('Ymd')
        );

        return new Response(
            content: $json,
            status: 200,
            headers: [
                'Content-Type' => 'application/json; charset=utf-8',
                'Content-Disposition' => ResponseHeaderBag::DISPOSITION_ATTACHMENT . '; filename="' . $filename . '"',
            ]
        );
    }

    // ─── Mark Reported ────────────────────────────────────────────────────────

    #[Route('/mark-reported', name: 'mark_reported', methods: ['POST'])]
    #[IsCsrfTokenValid('nis2_mark_reported')]
    public function markReported(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException('No tenant context available.');
        }

        $profile = $this->profileFor($tenant);
        $this->denyAccessUnlessGranted(Nis2RegistrationProfileVoter::MARK_REPORTED, $profile);

        $confirmationNumber = trim((string) $request->request->get('confirmation_number', ''));

        if ($confirmationNumber === '') {
            $this->addFlash('danger', $this->translator->trans(
                'eu_authorities.nis2_registration.error.confirmation_number_required',
                [],
                'eu_authorities'
            ));
            return $this->redirectToRoute('nis2_registration_index');
        }

        $this->registrationService->markReported($profile, $confirmationNumber);

        $this->addFlash('success', $this->translator->trans(
            'eu_authorities.nis2_registration.success.reported',
            ['%number%' => $confirmationNumber],
            'eu_authorities'
        ));

        return $this->redirectToRoute('nis2_registration_index');
    }

    /**
     * Managers open (and on first visit create) the profile; a named contact
     * without a manager role only reaches an existing one — never creates it.
     */
    private function profileFor(Tenant $tenant): Nis2RegistrationProfile
    {
        if ($this->isGranted('ROLE_MANAGER')) {
            // T4: unsaved until a valid submit — a page view writes nothing.
            return $this->registrationService->draftProfile($tenant);
        }

        return $this->registrationService->findProfile($tenant)
            ?? throw $this->createAccessDeniedException();
    }
}
