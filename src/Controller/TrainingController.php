<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Service\BulkDeleteService;
use Exception;
use App\Controller\Trait\BulkActionTrait;
use App\Controller\Trait\InPageFormTrait;
use App\Entity\Training;
use App\Entity\TrainingParticipation;
use App\Enum\TrainingStatus;
use App\Entity\User;
use App\Form\TrainingType;
use App\Repository\TrainingParticipationRepository;
use App\Repository\TrainingRepository;
use App\Repository\UserRepository;
use App\Service\AuditLogger;
use App\Service\Clone\TrainingCloner;
use App\Service\FileUploadSecurityService;
use App\Service\Prefill\RecordPrefill;
use App\Service\TenantContext;
use App\Util\ListQuery;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[RequiresModule('training')]
class TrainingController extends AbstractController
{
    use BulkActionTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly TrainingRepository $trainingRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
        private readonly TenantContext $tenantContext,
        private readonly ?TrainingParticipationRepository $participationRepository = null,
        private readonly ?UserRepository $userRepository = null,
        private readonly ?AuditLogger $auditLogger = null,
        // File-Upload statt Freitext-Pfade.
        private readonly ?FileUploadSecurityService $fileUploadSecurityService = null,
        private readonly ?string $projectDir = null,
        private readonly ?TrainingCloner $trainingCloner = null,
        private readonly ?RecordPrefill $recordPrefill = null,
    ) {
    }
    #[Route('/training', name: 'app_training_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();
        $view = $request->query->get('view', 'inherited');

        $list = ListQuery::of($this->trainingRepository->createQueryBuilder('t')->orderBy('t.scheduledDate', \SortDirection::Descending));
        if ($tenant) {
            $list->tenants(ListQuery::viewTenants($tenant, $view === 'own' || $view === 'subsidiaries' ? $view : 'inherited'));
            $inheritanceInfo = [
                'hasParent' => $tenant->getParent() !== null,
                'hasSubsidiaries' => $tenant->getSubsidiaries()->count() > 0,
                'currentView' => $view
            ];
        } else {
            $inheritanceInfo = ['hasParent' => false, 'hasSubsidiaries' => false, 'currentView' => 'own'];
        }

        // ?participant=<user id>: trainings that person takes part in (NIS-2 board-training reminder, W1).
        $participantUser = $this->userRepository?->find($request->query->getInt('participant'));
        $participant = $participantUser !== null && $participantUser->getTenant() === $tenant ? (int) $participantUser->getId() : 0;
        if ($participant > 0) {
            $list->where(
                'EXISTS (SELECT 1 FROM ' . TrainingParticipation::class . ' tp WHERE tp.training = t AND tp.user = :participantId)',
                ['participantId' => $participant],
            );
        }
        $list->leftJoin('t.trainerUser', 'tu')
            ->leftJoin('t.trainerPerson', 'tpers')
            ->search($request, ['t.title', 't.trainingType', 'tu.firstName', 'tu.lastName', 'tpers.fullName']);

        $upcoming = $this->trainingRepository->findUpcoming();
        $statistics = [
            'total' => $list->countWhere(),
            'upcoming' => count($upcoming),
            'completed' => $list->countWhere('t.status = :completedStatus', ['completedStatus' => TrainingStatus::Completed->value]),
            'mandatory' => $list->countWhere('t.mandatory = :isMandatory', ['isMandatory' => true]),
        ];

        return $this->render('training/index.html.twig', [
            'page' => $list->page($request),
            'upcoming' => $upcoming,
            'statistics' => $statistics,
            'inheritanceInfo' => $inheritanceInfo,
            'currentTenant' => $tenant,
            'participantFilter' => $participant > 0 ? $participantUser : null,
        ]);
    }
    #[Route('/training/new', name: 'app_training_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request): Response
    {
        $training = new Training();
        $training->setTenant($this->tenantContext->getCurrentTenant());
        $this->recordPrefill?->boardTraining($training, $request, $training->getTenant());

        $form = $this->createForm(TrainingType::class, $training);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Persist uploaded material files.
            $this->processMaterialFileUploads($training, $form->get('materialFiles')->getData());

            $this->entityManager->persist($training);
            $this->entityManager->flush();

            // Sync participantUsers → TrainingParticipation rows.
            $this->syncParticipantUsersToParticipationRows($training);

            $this->addFlash('success', $this->translator->trans('training.success.created', [], 'messages'));

            if ($this->isTurboFrameRequest($request)) {
                return $this->trainingStreamSave($training, isNew: true);
            }
            return $this->redirectToRoute('app_training_show', ['id' => $training->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('training/_form_modal.html.twig', [
                'training' => $training,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('training/new.html.twig', [
            'training' => $training,
            'form' => $form,
        ], new Response(status: $status));
    }
    /**
     * Dependency-check endpoint for the Aurora bulk-delete-confirmation modal.
     * Trainings have no blocking FK relations — returns empty dependencies.
     */
    // @csrf-exempt: read-only dependency check for the bulk-delete confirmation modal
    #[Route('/training/bulk-delete-check', name: 'app_training_bulk_delete_check', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkDeleteCheck(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = (array) ($data['ids'] ?? []);
        return new JsonResponse(['dependencies' => [], 'checked_count' => count($ids)]);
    }

    #[Route('/training/bulk-delete', name: 'app_training_bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function bulkDelete(Request $request, BulkDeleteService $bulkDeleteService): JsonResponse
    {
        return $this->handleBulkDelete(
            $request,
            $bulkDeleteService,
            'Training',
            $this->security->getUser(),
            fn (int $id): ?object => $this->trainingRepository->find($id),
        );
    }
    #[Route('/training/{id}', name: 'app_training_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(\App\Security\Voter\TrainingVoter::VIEW, 'training')]
    public function show(Request $request, Training $training): Response
    {
        if ($this->isTurboFrameRequest($request)) {
            return $this->render('training/_detail_modal.html.twig', [
                'training' => $training,
            ]);
        }

        return $this->render('training/show.html.twig', [
            'training' => $training,
        ]);
    }
    /**
     * Clone a Training. Open to ROLE_USER. Keeps
     * content template (trainer, materials, control/requirement coverage),
     * resets schedule + attendance data.
     */
    #[Route('/training/{id}/clone', name: 'app_training_clone', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(\App\Security\Voter\TrainingVoter::VIEW, 'training')]
    public function clone(Request $request, Training $training): Response
    {
        if (!$this->isCsrfTokenValid('clone_training_' . $training->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if ($this->trainingCloner === null) {
            throw $this->createNotFoundException('Training clone service is not available.');
        }

        $clone = $this->trainingCloner->clone(
            $training,
            null,
            trim((string) $request->request->get('title_override', '')) ?: null,
        );
        $this->entityManager->flush();

        $this->auditLogger?->logCreate(
            entityType: 'Training',
            entityId: $clone->getId(),
            newValues: ['cloned_from_id' => $training->getId(), 'title' => $clone->getTitle()],
            description: 'Cloned from Training #' . $training->getId(),
        );

        $this->addFlash('success', $this->translator->trans('training.clone.success', [], 'training'));
        return $this->redirectToRoute('app_training_edit', ['id' => $clone->getId()]);
    }

    #[Route('/training/{id}/edit', name: 'app_training_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(\App\Security\Voter\TrainingVoter::EDIT, 'training')]
    public function edit(Request $request, Training $training): Response
    {
        $form = $this->createForm(TrainingType::class, $training);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Persist uploaded material files.
            $this->processMaterialFileUploads($training, $form->get('materialFiles')->getData());
            $this->entityManager->flush();
            // Sync participantUsers → TrainingParticipation rows.
            $this->syncParticipantUsersToParticipationRows($training);

            $this->addFlash('success', $this->translator->trans('training.success.updated', [], 'messages'));

            if ($this->isTurboFrameRequest($request)) {
                return $this->trainingStreamSave($training, isNew: false);
            }
            return $this->redirectToRoute('app_training_show', ['id' => $training->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('training/_form_modal.html.twig', [
                'training' => $training,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('training/edit.html.twig', [
            'training' => $training,
            'form' => $form,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal Training save (row replace/append). */
    private function trainingStreamSave(Training $training, bool $isNew): Response
    {
        return $this->render('training/_stream_save.html.twig', [
            'training' => $training,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    /**
     * File-Upload statt Freitext-Pfade.
     *
     * Validate every uploaded file via {@see FileUploadSecurityService}
     * (MIME / magic-byte / extension / size whitelist), move to
     * `var/uploads/training-materials/` (outside the web root) and append the resulting
     * metadata entry to {@see Training::$materialFiles}. Invalid files
     * are silently skipped with a flash-error to avoid aborting the
     * whole save — the existing entity changes still persist.
     *
     * @param iterable<int, UploadedFile|null>|UploadedFile|null $uploaded
     */
    private function processMaterialFileUploads(Training $training, mixed $uploaded): void
    {
        if ($uploaded === null) {
            return;
        }
        if ($this->fileUploadSecurityService === null || $this->projectDir === null) {
            return; // Defensive: services not wired (unit-test scenario).
        }
        $files = is_iterable($uploaded) ? $uploaded : [$uploaded];
        $uploadDir = (new \App\Service\Upload\ProtectedUploads($this->projectDir))->directory('training-materials');
        foreach ($files as $uploadedFile) {
            if (!$uploadedFile instanceof UploadedFile) {
                continue;
            }
            try {
                $this->fileUploadSecurityService->validateUploadedFile($uploadedFile);
                $safeFilename = $this->fileUploadSecurityService->generateSafeFilename($uploadedFile);
                $originalName = $uploadedFile->getClientOriginalName();
                $mimeType = $uploadedFile->getMimeType() ?? 'application/octet-stream';
                $fileSize = (int) $uploadedFile->getSize();
                $uploadedFile->move($uploadDir, $safeFilename);

                $training->addMaterialFile([
                    'filename'     => $safeFilename,
                    'originalName' => $originalName,
                    'mimeType'     => $mimeType,
                    'size'         => $fileSize,
                    'uploadedAt'   => (new DateTimeImmutable())->format(DATE_ATOM),
                ]);
            } catch (FileException $e) {
                $this->addFlash(
                    'error',
                    $this->translator->trans('training.error.material_upload_failed', [
                        '%file%' => $uploadedFile->getClientOriginalName(),
                        '%reason%' => $e->getMessage(),
                    ])
                );
            }
        }
    }

    /**
     * DataReuse — Form-Submit-Sync for Training.participantUsers.
     *
     * For every User selected in the typed multi-select, create a
     * TrainingParticipation row (idempotent on (training_id, user_id)). Cross-
     * tenant users are skipped silently. No row is removed when the user is
     * deselected — TrainingParticipation has audit-trail value (Art. 33 +
     * ISO 27001 §7.3) and must be soft-cancelled via status=waived elsewhere.
     */
    private function syncParticipantUsersToParticipationRows(Training $training): void
    {
        if ($this->participationRepository === null) {
            return;
        }
        $tenant = $training->getTenant();
        if ($tenant === null) {
            return;
        }
        $selected = $training->getParticipantUsers();
        if ($selected->isEmpty()) {
            return;
        }
        $created = 0;
        foreach ($selected as $user) {
            if (!$user instanceof User) {
                continue;
            }
            if ($user->getTenant() !== $tenant) {
                continue; // tenant isolation
            }
            $existing = $this->participationRepository->findOneBy([
                'training' => $training,
                'user' => $user,
            ]);
            if ($existing instanceof TrainingParticipation) {
                continue;
            }
            $row = new TrainingParticipation();
            $row->setTenant($tenant);
            $row->setTraining($training);
            $row->setUser($user);
            $row->setStatus(TrainingParticipation::STATUS_PENDING);
            $row->setAssignmentSource('manual:edit_form');
            $this->entityManager->persist($row);
            $created++;
        }
        if ($created > 0) {
            $this->entityManager->flush();
        }
    }
    #[Route('/training/{id}/delete', name: 'app_training_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, Training $training): Response
    {
        if ($this->isCsrfTokenValid('delete'.$training->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($training);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('training.success.deleted', [], 'messages'));
        }

        return $this->redirectToRoute('app_training_index');
    }
    /**
     * Mandatory-Training audience picker.
     *
     * GET shows a User-multi-select pre-filled with the current tenant's
     * active users (optionally filtered by department / role hint); POST
     * persists TrainingParticipation rows (status=pending) for each
     * selected user (ISO 27001 A.6.3 Awareness).
     * Tenant-isolated; only Users in the same tenant as the Training are
     * offered.
     */
    #[Route('/training/{id}/audience-picker', name: 'app_training_audience_picker', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(new Expression('is_granted("ROLE_MANAGER") and is_granted("edit", subject)'), 'training')]
    public function audiencePicker(Request $request, Training $training): Response
    {
        $tenant = $training->getTenant();
        $currentTenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null || $tenant !== $currentTenant) {
            throw $this->createNotFoundException();
        }
        if (!$training->isMandatory()) {
            $this->addFlash('warning', $this->translator->trans('training.mandatory_audience.flash_not_mandatory', [], 'alva'));
            return $this->redirectToRoute('app_training_show', ['id' => $training->getId()]);
        }

        if ($request->isMethod('POST') && $this->participationRepository !== null && $this->userRepository !== null) {
            if (!$this->isCsrfTokenValid('audience_picker_' . $training->getId(), (string) $request->request->get('_token'))) {
                $this->addFlash('error', $this->translator->trans('common.csrf_invalid', [], 'messages'));
                return $this->redirectToRoute('app_training_audience_picker', ['id' => $training->getId()]);
            }

            $userIds = array_filter(
                (array) $request->request->all('user_ids'),
                static fn ($id): bool => is_string($id) && ctype_digit($id),
            );

            $created = 0;
            foreach ($userIds as $id) {
                $u = $this->userRepository->find((int) $id);
                if (!$u instanceof User || $u->getTenant() !== $tenant) {
                    continue;
                }
                // Idempotent: skip if a participation row already exists.
                $existing = $this->participationRepository->findOneBy([
                    'training' => $training,
                    'user' => $u,
                ]);
                if ($existing instanceof TrainingParticipation) {
                    continue;
                }
                $row = new TrainingParticipation();
                $row->setTenant($tenant);
                $row->setTraining($training);
                $row->setUser($u);
                $row->setStatus(TrainingParticipation::STATUS_PENDING);
                $row->setAssignmentSource('manual:audience_picker');
                $this->entityManager->persist($row);
                $created++;
            }
            if ($created > 0) {
                $this->entityManager->flush();
            }

            $this->addFlash('success', $this->translator->trans(
                'training.mandatory_audience.flash_saved',
                ['%count%' => $created],
                'alva',
            ));

            return $this->redirectToRoute('app_training_show', ['id' => $training->getId()]);
        }

        // Tenant-scoped active users
        $candidates = $this->userRepository !== null
            ? $this->userRepository->findBy(['tenant' => $tenant, 'isActive' => true], ['email' => 'ASC']) // @bounded-load: audience picker offers the active users of one organisation (a selection list, not a record list)
            : [];
        $alreadyAssignedIds = [];
        if ($this->participationRepository !== null) {
            foreach ($this->participationRepository->findBy(['training' => $training]) as $p) {
                $u = $p->getUser();
                if ($u !== null && $u->getId() !== null) {
                    $alreadyAssignedIds[] = $u->getId();
                }
            }
        }

        return $this->render('training/audience_picker.html.twig', [
            'training' => $training,
            'candidates' => $candidates,
            'already_assigned_ids' => $alreadyAssignedIds,
        ]);
    }


    /**
     * Bulk CSV export of selected trainings.
     * ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/training/bulk-export', name: 'app_training_bulk_export', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function bulkExport(Request $request): StreamedResponse|Response
    {
        $data = json_decode($request->getContent(), true);
        if (!$this->isCsrfTokenValid('bulk_action', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Invalid CSRF token'], 403);
        }
        $ids  = $data['ids'] ?? [];
        if (!is_array($ids) || $ids === []) {
            return $this->json(['error' => 'No items selected'], 400);
        }

        $trainings = [];
        foreach ($ids as $rawId) {
            $training = $this->trainingRepository->find((int) $rawId);
            if ($training === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($training, $this->tenantContext)) {
                continue;
            }
            $trainings[] = $training;
        }

        if ($trainings === []) {
            return $this->json(['error' => 'No exportable trainings'], 404);
        }

        $headers = ['ID', 'Title', 'Status', 'Trainer'];

        return $this->streamCsvExport(
            $trainings,
            $headers,
            static function (Training $t): array {
                return [
                    (string) $t->getId(),
                    (string) $t->getTitle(),
                    (string) $t->getStatus(),
                    (string) $t->getEffectiveTrainer(),
                ];
            },
            'trainings-export',
            'Training',
            $this->auditLogger,
        );
    }

    /**
     * Bulk assign selected trainings to a trainer user (sets trainerUser).
     * ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/training/bulk-assign', name: 'app_training_bulk_assign', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkAssign(Request $request): JsonResponse
    {
        $data     = json_decode($request->getContent(), true);
        if (!$this->isCsrfTokenValid('bulk_action', (string) ($data['_token'] ?? ''))) {
            return $this->json(['error' => 'Invalid CSRF token'], 403);
        }
        $ids      = $data['ids'] ?? [];
        $assignId = (int) ($data['assignee_id'] ?? 0);

        if (!is_array($ids) || $ids === [] || $assignId === 0) {
            return $this->json(['error' => 'No items selected or no assignee'], 400);
        }

        $assignee = $this->userRepository?->find($assignId);

        if (!$assignee instanceof User) {
            return $this->json(['error' => 'Assignee not found'], 404);
        }
        if (!$this->isInBulkContextScope($assignee, $this->tenantContext)) {
            return $this->json(['error' => 'Assignee tenant mismatch'], 403);
        }

        $trainings = [];
        foreach ($ids as $rawId) {
            $training = $this->trainingRepository->find((int) $rawId);
            if ($training === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($training, $this->tenantContext)) {
                continue;
            }
            $trainings[] = $training;
        }

        $result = $this->applyBulkAssign(
            $trainings,
            static function (Training $t, User $u): void {
                $t->setTrainerUser($u);
            },
            $assignee,
            'Training',
            $this->auditLogger,
        );

        if ($result['changed'] > 0) {
            $this->entityManager->flush();
        }

        return $this->json($result);
    }
}
