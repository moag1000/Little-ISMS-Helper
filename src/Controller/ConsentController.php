<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Controller\Trait\BulkActionTrait;
use App\Entity\Consent;
use App\Entity\User;
use App\Enum\ConsentStatus;
use App\Form\ConsentType;
use App\Lifecycle\LifecycleService;
use App\Repository\ConsentRepository;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use App\Util\ListQuery;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use App\Security\PersonalDataVisibility;
use App\Security\Voter\PersonalDataRecordVoter;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/consent', requirements: ['_locale' => 'de|en'])]
class ConsentController extends AbstractController
{
    use ModuleGatedControllerTrait;
    use BulkActionTrait;
    use LocalizedFlashTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly ConsentRepository $consentRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        private readonly ModuleConfigurationService $moduleService,
        private readonly LifecycleService $lifecycleService,
        private readonly PersonalDataVisibility $visibility,
        private readonly ?AuditLogger $auditLogger = null,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'consent';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    #[Route('/', name: 'app_consent_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        // Get filter parameters
        $status = $request->query->get('status');
        $verified = $request->query->get('verified');
        $processingActivityId = $request->query->get('processingActivity');

        // Build query
        $list = ListQuery::of($this->consentRepository->createQueryBuilder('c')->orderBy('c.documentedAt', \SortDirection::Descending))
            ->with('c.processingActivity', 'pa');

        if ($tenant) {
            $list->tenants([$tenant]);
        }

        $list->equals('c.status', $status ?: null);

        if (in_array($verified, ['verified', 'unverified'], true)) {
            $list->where('c.isVerifiedByDpo = :verified', ['verified' => $verified === 'verified']);
        }

        $list->equals('c.processingActivity', $processingActivityId ?: null);

        // S37a: list and detail page follow one read rule (manager, DPO, the responsible). Managers read every row
        // (SQL paging); anyone else is cut to the rows the voter grants, then paged the same way.
        if (!$this->isGranted('ROLE_MANAGER')) {
            $list->in('c.id', array_map(
                \App\Util\EntityId::of(...),
                $this->visibility->readable($list->all()),
            ));
        }

        // Chip counts before the free-text search, as before (the search only narrows the table).
        $statusCount = static fn (ConsentStatus $s): int => $list->countWhere('c.status = :cs', ['cs' => $s->value]);
        $activeCount = $statusCount(ConsentStatus::Active);
        $pendingCount = $statusCount(ConsentStatus::PendingVerification);
        $revokedCount = $statusCount(ConsentStatus::Revoked);

        return $this->render('consent/index.html.twig', [
            'page' => $list->search($request, ['c.dataSubjectIdentifier', 'pa.name'])->page($request),
            'active_count' => $activeCount,
            'pending_count' => $pendingCount,
            'revoked_count' => $revokedCount,
        ]);
    }

    #[Route('/new', name: 'app_consent_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $consent = new Consent();
        $tenant = $this->tenantContext->getCurrentTenant();

        if ($tenant) {
            $consent->setTenant($tenant);
        }

        $form = $this->createForm(ConsentType::class, $consent);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $currentUser = $this->security->getUser();

            if ($currentUser instanceof User) {
                // Set documented by current user
                $consent->setDocumentedBy($currentUser);
                $consent->setDocumentedAt(new DateTimeImmutable());

                // Auto-verify if user has DPO role
                if ($this->isGranted('ROLE_DPO')) {
                    $consent->setIsVerifiedByDpo(true);
                    $consent->setVerifiedBy($currentUser);
                    $consent->setVerifiedAt(new DateTimeImmutable());
                    $this->entityManager->persist($consent);
                    $this->entityManager->flush();
                    $this->lifecycleService->transition($consent, 'consent_lifecycle', 'verify', $currentUser);
                } else {
                    // pending_verification is the workflow initial_marking — no transition needed
                    $this->entityManager->persist($consent);
                    $this->entityManager->flush();
                }

                $this->flashSuccess('consent.success.created');

                if ($this->isTurboFrameRequest($request)) {
                    return $this->consentStreamSave($consent, isNew: true);
                }
                return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
            }
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('consent/_form_modal.html.twig', [
                'consent' => $consent,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('consent/form.html.twig', [
            'consent' => $consent,
            'form' => $form,
            'is_edit' => false,
        ], new Response(status: $status));
    }

    #[Route('/{id}', name: 'app_consent_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PersonalDataRecordVoter::VIEW, subject: 'consent')]
    public function show(Request $request, Consent $consent): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        // In-modal → condensed read-only detail; direct URL → full page (fallback).
        if ($this->isTurboFrameRequest($request)) {
            $canEdit = in_array(
                $consent->getStatus(),
                [ConsentStatus::PendingVerification->value, ConsentStatus::Active->value],
                true,
            );

            return $this->render('consent/_detail_modal.html.twig', [
                'consent' => $consent,
                'canEdit' => $canEdit,
            ]);
        }

        return $this->render('consent/show.html.twig', [
            'consent' => $consent,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_consent_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function edit(Request $request, Consent $consent): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        // Only allow editing if pending or active
        if (!in_array($consent->getStatus(), [ConsentStatus::PendingVerification->value, ConsentStatus::Active->value], true)) {
            $this->addFlash('error', $this->translator->trans('consent.error.cannot_edit_status', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        $form = $this->createForm(ConsentType::class, $consent);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $consent->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->flashSuccess('consent.success.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->consentStreamSave($consent, isNew: false);
            }
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('consent/_form_modal.html.twig', [
                'consent' => $consent,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('consent/form.html.twig', [
            'consent' => $consent,
            'form' => $form,
            'is_edit' => true,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal Consent save (row replace/append). */
    private function consentStreamSave(Consent $consent, bool $isNew): Response
    {
        return $this->render('consent/_stream_save.html.twig', [
            'consent' => $consent,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    #[Route('/{id}/verify', name: 'app_consent_verify', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_DPO')]
    public function verify(Request $request, Consent $consent): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('verify' . $consent->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('consent.error.invalid_token', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        if ($consent->isVerifiedByDpo()) {
            $this->addFlash('warning', $this->translator->trans('consent.warning.already_verified', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        $currentUser = $this->security->getUser();

        if ($currentUser instanceof User) {
            $consent->setIsVerifiedByDpo(true);
            $consent->setVerifiedBy($currentUser);
            $consent->setVerifiedAt(new DateTimeImmutable());
            $consent->setUpdatedAt(new DateTimeImmutable());

            $this->entityManager->flush();
            $this->lifecycleService->transition($consent, 'consent_lifecycle', 'verify', $currentUser);

            $this->addFlash('success', $this->translator->trans('consent.success.verified', [], 'consent'));
        }

        return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
    }

    #[Route('/{id}/revoke', name: 'app_consent_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    // S15: the transition's roles decide (consent.yaml revoke: DPO or manager, tenant overrides apply).
    #[IsGranted('lifecycle.consent_lifecycle.revoke', subject: 'consent')]
    public function revoke(Request $request, Consent $consent): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('revoke' . $consent->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('consent.error.invalid_token', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        if ($consent->isRevoked()) {
            $this->addFlash('warning', $this->translator->trans('consent.warning.already_revoked', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        $currentUser = $this->security->getUser();

        if ($currentUser instanceof User) {
            $revocationMethod = $request->request->get('revocation_method', 'other');
            $revocationMethod = is_string($revocationMethod)
                && in_array($revocationMethod, ['email', 'written_form', 'oral', 'website', 'phone', 'in_person', 'other'], true)
                ? $revocationMethod : 'other';
            // The revoke modal posts `revocationReason`; accept the legacy name as fallback
            $revocationNotes = $request->request->get('revocationReason', $request->request->get('revocation_notes', ''));
            $revocationNotes = is_string($revocationNotes) ? trim($revocationNotes) : '';

            if ($revocationNotes === '') {
                $this->addFlash('error', $this->translator->trans('consent.error.revocation_reason_required', [], 'consent'));

                return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
            }

            // The status step (which needs the reason) and the withdrawal fields are written in ONE
            // transaction: a refused step leaves nothing behind (a half-written withdrawal read
            // "revoked" in the dates and "active" in the status, #1650).
            try {
                $this->entityManager->wrapInTransaction(function () use ($consent, $currentUser, $revocationMethod, $revocationNotes): void {
                    $this->lifecycleService->transition($consent, 'consent_lifecycle', 'revoke', $currentUser, $revocationNotes);

                    // Single source of truth — sets revocation AND withdrawal groups
                    // atomically (GDPR Art. 7(3)); the edit form no longer offers a
                    // divergent withdrawal path.
                    $consent->recordWithdrawal($revocationMethod, $revocationNotes);
                    $consent->setRevocationDocumentedBy($currentUser);
                    $consent->setUpdatedAt(new DateTimeImmutable());
                    $consent->setNotes(sprintf(
                        "%s\n\n[%s] Widerruf dokumentiert von %s %s\nMethode: %s\n%s",
                        $consent->getNotes() ?? '',
                        (new DateTimeImmutable())->format('Y-m-d H:i'),
                        $currentUser->getFirstName(),
                        $currentUser->getLastName(),
                        $revocationMethod,
                        $revocationNotes
                    ));
                    $this->entityManager->flush();
                });
            } catch (\RuntimeException|\DomainException) {
                $this->entityManager->clear();
                $this->addFlash('error', $this->translator->trans('consent.error.revocation_failed', [], 'consent'));

                return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
            }

            $this->addFlash('success', $this->translator->trans('consent.success.revoked', [], 'consent'));
        }

        return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
    }

    #[Route('/{id}/delete', name: 'app_consent_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_DPO')]
    public function delete(Request $request, Consent $consent): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('delete' . $consent->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('consent.error.invalid_token', [], 'consent'));
            return $this->redirectToRoute('app_consent_show', ['id' => $consent->getId()]);
        }

        $this->entityManager->remove($consent);
        $this->entityManager->flush();

        $this->addFlash('success', $this->translator->trans('consent.success.deleted', [], 'consent'));
        return $this->redirectToRoute('app_consent_index');
    }

    /**
     * Bulk CSV export of selected consents.
     * Module-gated: privacy. ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/bulk-export', name: 'app_consent_bulk_export', methods: ['POST'])]
    #[IsGranted(new \Symfony\Component\ExpressionLanguage\Expression(\App\Security\PrivacyExportAccess::RULE))]
    public function bulkExport(Request $request): StreamedResponse|Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $data = json_decode($request->getContent(), true);
        if (!$this->isCsrfTokenValid('bulk_action', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Invalid CSRF token'], 403);
        }
        $ids  = $data['ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            return $this->json(['error' => 'No items selected'], 400);
        }

        $consents = [];
        foreach ($ids as $rawId) {
            $consent = $this->consentRepository->find((int) $rawId);
            if ($consent === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($consent, $this->tenantContext)) {
                continue;
            }
            $consents[] = $consent;
        }

        if ($consents === []) {
            return $this->json(['error' => 'No exportable consents'], 404);
        }

        $headers = ['ID', 'Data Subject Identifier', 'Identifier Type', 'Status', 'Granted At', 'Consent Method', 'Expires At'];

        return $this->streamCsvExport(
            $consents,
            $headers,
            static function (Consent $c): array {
                return [
                    (string) $c->getId(),
                    (string) $c->getDataSubjectIdentifier(),
                    (string) $c->getIdentifierType(),
                    (string) $c->getStatus(),
                    $c->getGrantedAt()?->format('Y-m-d') ?? '',
                    (string) $c->getConsentMethod(),
                    $c->getExpiresAt()?->format('Y-m-d') ?? '',
                ];
            },
            'consents-export',
            'Consent',
            $this->auditLogger,
        );
    }
}
