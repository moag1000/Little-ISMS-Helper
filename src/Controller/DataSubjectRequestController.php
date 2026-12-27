<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Security\PersonalDataVisibility;
use App\Security\Voter\PersonalDataRecordVoter;
use App\Security\Voter\RecordResponsibleVoter;
use App\Service\BulkDeleteService;
use RuntimeException;
use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Controller\Trait\BulkActionTrait;
use App\Entity\DataSubjectRequest;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Lifecycle\FourEyes\LifecycleCountersign;
use App\Lifecycle\InvalidTransitionException;
use App\Enum\DataSubjectRequestStatus;
use App\Form\DataSubjectRequestType;
use App\Repository\CommentRepository;
use App\Repository\DataSubjectRequestRepository;
use App\Service\AuditLogger;
use App\Service\DataSubjectRequestService;
use App\Service\ModuleConfigurationService;
use App\Service\PersonalDataExportService;
use App\Service\TenantContext;
use App\Util\ListPage;
use Exception;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/data-subject-request', name: 'app_data_subject_request_')]
#[IsGranted('ROLE_USER')]
#[RequiresModule('privacy')]
class DataSubjectRequestController extends AbstractController
{
    use \App\Controller\Trait\LocalizedFlashTrait;
    use ModuleGatedControllerTrait;
    use BulkActionTrait;
    use InPageFormTrait;

    protected function getFlashDomain(): string
    {
        return 'data_subject_request';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    public function __construct(
        private readonly DataSubjectRequestService $dataSubjectRequestService,
        private readonly TranslatorInterface $translator,
        private readonly ModuleConfigurationService $moduleService,
        private readonly Security $security,
        private readonly PersonalDataVisibility $personalData,
        private readonly LifecycleCountersign $countersign,
        private readonly ?TenantContext $tenantContext = null,
        private readonly ?CommentRepository $commentRepository = null,
        private readonly ?DataSubjectRequestRepository $dataSubjectRequestRepository = null,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly ?PersonalDataExportService $personalDataExportService = null,
        private readonly ?\App\Service\Privacy\PersonErasure $personErasure = null,
    ) {
    }

    /**
     * List all data subject requests with filtering
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $filterStatus = $request->query->get('status');
        $filterStatus = is_string($filterStatus) && $filterStatus !== '' ? $filterStatus : null;
        $filterType = $request->query->get('type');
        $filterType = is_string($filterType) && $filterType !== '' ? $filterType : null;

        if ($filterStatus === 'overdue') {
            $requests = $this->dataSubjectRequestService->findOverdue();
        } elseif ($filterStatus !== null) {
            $requests = $this->dataSubjectRequestService->findByStatus($filterStatus);
        } else {
            $requests = $this->dataSubjectRequestService->findAll();
        }

        // Apply type filter in-memory if set
        if ($filterType !== null) {
            $requests = array_values(array_filter(
                $requests,
                fn (DataSubjectRequest $r): bool => $r->getRequestType() === $filterType
            ));
        }

        // S33: the list follows the detail page's rule (managers, DPO, the responsible).
        $requests = $this->personalData->readable($requests);

        $openStatuses = ['received', 'identity_verification', 'in_progress', 'extended'];
        // #1599: overdue count and average over every request only for who may read every request.
        $statistics = $this->personalData->mayReadOrganisationFigures()
            ? $this->dataSubjectRequestService->getStatistics()
            : ['overdue_count' => 0, 'avg_response_time' => null];

        return $this->render('data_subject_request/index.html.twig', [
            'page' => ListPage::fromRequest(
                $requests,
                $request,
                static fn (DataSubjectRequest $r): array => [(string) $r->getId(), $r->getDataSubjectName(), $r->getDataSubjectEmail()],
            ),
            'open_count' => count(array_filter($requests, static fn (DataSubjectRequest $r): bool => in_array($r->getStatus(), $openStatuses, true))),
            'overdue_count' => $statistics['overdue_count'],
            'avg_response_time' => $statistics['avg_response_time'],
            'current_status' => $filterStatus,
            'current_type' => $filterType,
        ]);
    }

    /**
     * Create a new data subject request
     */
    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $dsr = new DataSubjectRequest();
        // The organisation is validated with the form, so it is set before, not only when saving (#1649).
        $dsr->setTenant($this->tenantContext?->getCurrentTenant());

        $form = $this->createForm(DataSubjectRequestType::class, $dsr);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->dataSubjectRequestService->create($dsr);

            $this->flashSuccess('dsr.flash.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->dsrStreamSave($dsr, isNew: true);
            }
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('data_subject_request/_form_modal.html.twig', [
                'dsr' => $dsr,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('data_subject_request/new.html.twig', [
            'form' => $form,
        ], new Response(status: $status));
    }

    /**
     * Show data subject request details
     */
    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(PersonalDataRecordVoter::VIEW, subject: 'dsr')]
    public function show(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        // GDPR Art. 5(2) accountability: who opened which request (no content logged).
        $this->auditLogger?->logView('DataSubjectRequest', $dsr->getId());

        // In-modal → condensed read-only detail; direct URL → full page (fallback).
        if ($this->isTurboFrameRequest($request)) {
            return $this->render('data_subject_request/_detail_modal.html.twig', [
                'dsr' => $dsr,
            ]);
        }

        // V4 LB-4: Comment-Thread adoption — load thread for this DataSubjectRequest.
        $comments = [];
        $tenant = $this->tenantContext?->getCurrentTenant();
        if ($this->commentRepository !== null && $tenant !== null && $dsr->getId() !== null) {
            $comments = $this->commentRepository->findThread($tenant, 'DataSubjectRequest', $dsr->getId());
        }

        return $this->render('data_subject_request/show.html.twig', [
            'dsr' => $dsr,
            'comments' => $comments,
        ]);
    }

    /**
     * Edit a data subject request
     */
    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function edit(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        if (in_array($dsr->getStatus(), [DataSubjectRequestStatus::Completed->value, DataSubjectRequestStatus::Rejected->value], true)) {
            $this->flashError('dsr.flash.cannot_edit_terminal');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $form = $this->createForm(DataSubjectRequestType::class, $dsr);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->dataSubjectRequestService->update($dsr);

            $this->flashSuccess('dsr.flash.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->dsrStreamSave($dsr, isNew: false);
            }
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('data_subject_request/_form_modal.html.twig', [
                'dsr' => $dsr,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('data_subject_request/edit.html.twig', [
            'dsr' => $dsr,
            'form' => $form,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal DataSubjectRequest save (row replace/append). */
    private function dsrStreamSave(DataSubjectRequest $dsr, bool $isNew): Response
    {
        return $this->render('data_subject_request/_stream_save.html.twig', [
            'dsr' => $dsr,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    /**
     * Mark request as completed
     */
    #[Route('/{id}/complete', name: 'complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function complete(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('complete' . $dsr->getId(), $token)) {
            $this->flashError('dsr.flash.invalid_csrf');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $responseDescription = $request->request->getString('response_description');
        if ($responseDescription === '') {
            $this->flashError('dsr.flash.response_required');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        try {
            $this->dataSubjectRequestService->complete($dsr, $responseDescription);
            $this->flashSuccess('dsr.flash.completed');
        } catch (RuntimeException|\DomainException $e) {
            $this->addFlash('error', $this->refusalText($e));
        }

        return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
    }

    /**
     * Structured, machine-readable personal-data export (GDPR Art. 15 + 20).
     * Identity-gated like complete() — releasing the subject's data to an
     * unverified person would itself be a breach (Art. 12(6)).
     * ROLE_MANAGER (incl. DPO) like complete(): releasing the bundle is part of
     * answering the request, not something every reader of the record may do.
     */
    #[Route('/{id}/export-personal-data', name: 'export_personal_data', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function exportPersonalData(DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        if (!$dsr->isIdentityVerified()) {
            $this->flashError('dsr.flash.identity_required_for_export');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $payload = $this->personalDataExportService->buildExport($dsr);
        $json = $this->personalDataExportService->toJson($payload);

        $this->auditLogger?->logExport(
            'DataSubjectRequest',
            $dsr->getId(),
            'Personal-data export (GDPR Art. 15/20) generated',
        );

        $response = new Response($json);
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set(
            'Content-Disposition',
            sprintf('attachment; filename="personal-data-export-%d.json"', $dsr->getId()),
        );

        return $response;
    }

    /**
     * Art. 17 for people without an account: anonymise the matching person records
     * (never deletes, the access log stays as security evidence). Identity-gated
     * like the export; accounts are erased through the user administration.
     */
    #[Route('/{id}/erase-persons', name: 'erase_persons', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function erasePersons(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $back = $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        if (!$this->isCsrfTokenValid('erase_persons' . $dsr->getId(), $request->request->getString('_token'))) {
            $this->flashError('dsr.flash.invalid_csrf');
            return $back;
        }
        if ($dsr->getRequestType() !== 'erasure' || !$dsr->isIdentityVerified()) {
            $this->flashError('dsr.flash.identity_required_for_export');
            return $back;
        }
        $tenant = $dsr->getTenant();
        $email = $dsr->getDataSubjectEmail();
        if ($this->personErasure === null || $tenant === null || $email === null || $email === '') {
            $this->flashError('dsr.flash.erase_persons_no_match');
            return $back;
        }

        $result = $this->personErasure->eraseByEmail($tenant, $email);
        if ($result['erased'] === 0 && $result['skipped_linked'] === 0) {
            $this->flashError('dsr.flash.erase_persons_no_match');
            return $back;
        }
        $this->flashSuccess('dsr.flash.erase_persons_done', ['%erased%' => $result['erased'], '%linked%' => $result['skipped_linked']]);

        return $back;
    }

    /**
     * Reject a request (Art. 12(5): manifestly unfounded or excessive)
     */
    #[Route('/{id}/reject', name: 'reject', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function reject(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('reject' . $dsr->getId(), $token)) {
            $this->flashError('dsr.flash.invalid_csrf');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $rejectionReason = $request->request->getString('rejection_reason');
        if ($rejectionReason === '') {
            $this->flashError('dsr.flash.rejection_reason_required');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        try {
            $actor = $this->security->getUser();
            // Rejecting is a four-eyes step: ask for the second person the way the status menu does.
            if ($actor instanceof User && $this->countersign->requestIfNeeded($dsr, 'data_subject_request_lifecycle', 'reject', $actor, $rejectionReason) !== null) {
                $this->flashInfo('dsr.flash.countersign_requested');
                return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
            }
            $this->dataSubjectRequestService->reject($dsr, $rejectionReason, $actor instanceof User ? $actor : null);
            $this->flashSuccess('dsr.flash.rejected');
        } catch (RuntimeException|\DomainException $e) {
            $this->addFlash('error', $this->refusalText($e));
        }

        return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
    }

    /**
     * Extend deadline to 90 days (Art. 12(3))
     */
    #[Route('/{id}/extend', name: 'extend', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'dsr')]
    public function extend(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('extend' . $dsr->getId(), $token)) {
            $this->flashError('dsr.flash.invalid_csrf');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        $extensionReason = $request->request->getString('extension_reason');
        if ($extensionReason === '') {
            $this->flashError('dsr.flash.extension_reason_required');
            return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
        }

        try {
            $this->dataSubjectRequestService->extend($dsr, $extensionReason);
            $this->flashSuccess('dsr.flash.extended');
        } catch (RuntimeException|\DomainException $e) {
            $this->addFlash('error', $this->refusalText($e));
        }

        return $this->redirectToRoute('app_data_subject_request_show', ['id' => $dsr->getId()]);
    }

    /**
     * Delete a data subject request
     */
    #[Route('/{id}/delete', name: 'delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function delete(Request $request, DataSubjectRequest $dsr): Response
    {
        if ($redirect = $this->checkModuleActive('privacy')) {
            return $redirect;
        }

        $token = $request->request->getString('_token');
        if (!$this->isCsrfTokenValid('delete' . $dsr->getId(), $token)) {
            $this->flashError('dsr.flash.invalid_csrf');
            return $this->redirectToRoute('app_data_subject_request_index');
        }

        $this->dataSubjectRequestService->delete($dsr);

        $this->flashSuccess('dsr.flash.deleted');

        return $this->redirectToRoute('app_data_subject_request_index');
    }

    /**
     * Dependency-check endpoint for the Aurora bulk-delete-confirmation modal.
     * DataSubjectRequests are terminal — returns empty dependencies.
     */
    // @csrf-exempt: read-only dependency check for the bulk-delete confirmation modal
    #[Route('/bulk-delete-check', name: 'bulk_delete_check', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkDeleteCheck(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = (array) ($data['ids'] ?? []);
        return new JsonResponse(['dependencies' => [], 'checked_count' => count($ids)]);
    }

    #[Route('/bulk-delete', name: 'bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkDelete(Request $request, BulkDeleteService $bulkDeleteService): JsonResponse
    {
        if ($this->checkModuleActive('privacy') instanceof Response) {
            return $this->json(['error' => 'Privacy module not active'], 403);
        }

        return $this->handleBulkDelete(
            $request,
            $bulkDeleteService,
            'DataSubjectRequest',
            $this->security->getUser(),
            fn (int $id): ?object => $this->dataSubjectRequestService->findById($id),
            deleter: fn (DataSubjectRequest $dsr) => $this->dataSubjectRequestService->delete($dsr, flush: false),
            auditValues: fn (DataSubjectRequest $dsr): array => $this->dataSubjectRequestService->deletionAuditValues($dsr),
        );
    }

    /**
     * Bulk CSV export of selected data subject requests.
     * Module-gated: privacy. ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/bulk-export', name: 'bulk_export', methods: ['POST'])]
    #[IsGranted(new Expression(\App\Security\PrivacyExportAccess::RULE))]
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

        $dsrs = [];
        foreach ($ids as $rawId) {
            $dsr = $this->dataSubjectRequestRepository?->find((int) $rawId);
            if ($dsr === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($dsr, $this->tenantContext)) {
                continue;
            }
            $dsrs[] = $dsr;
        }

        if ($dsrs === []) {
            return $this->json(['error' => 'No exportable data subject requests'], 404);
        }

        $headers = ['ID', 'Request Type', 'Status', 'Data Subject Name', 'Received At', 'Deadline At'];

        return $this->streamCsvExport(
            $dsrs,
            $headers,
            static function (DataSubjectRequest $d): array {
                return [
                    (string) $d->getId(),
                    (string) $d->getRequestType(),
                    (string) $d->getStatus(),
                    (string) $d->getDataSubjectName(),
                    $d->getReceivedAt()?->format('Y-m-d') ?? '',
                    $d->getDeadlineAt()?->format('Y-m-d') ?? '',
                ];
            },
            'data-subject-requests-export',
            'DataSubjectRequest',
            $this->auditLogger,
        );
    }

    /**
     * A refusal in the person's language (#1698): the workflow's and the service's own messages are English and name
     * raw status codes. A rule with a code has its text under `business_rule.<code>`; anything else is shown as thrown.
     */
    private function refusalText(\Throwable $e): string
    {
        $translator = $this->getTranslator();
        if ($e instanceof InvalidTransitionException) {
            $status = $translator->trans('status_word.' . strtolower($e->fromStatus), [], 'status_words');

            return $translator->trans('dsr.flash.transition_not_possible', ['%status%' => $status], 'data_subject_request');
        }
        if ($e instanceof BusinessRuleException && $e->getRuleCode() !== null) {
            $key = 'business_rule.' . $e->getRuleCode();
            $text = $translator->trans($key, $e->getMessageParams(), 'workflows');
            if ($text !== $key) {
                return $text;
            }
        }

        return $e->getMessage();
    }
}
