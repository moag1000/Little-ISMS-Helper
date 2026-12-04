<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\EvidenceReverificationTask;
use App\Entity\User;
use App\Repository\EvidenceReverificationTaskRepository;
use App\Service\AuditLogger;
use App\Service\Evidence\EvidenceCascadeInvalidationService;
use App\Util\ListQuery;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Evidence-Versioning — Reviewer Queue controller.
 *
 * Routes (no /{_locale}/ prefix — added by config/routes.yaml wrapper):
 *   GET  /evidence-reverification             — queue index
 *   GET  /evidence-reverification/{id}      — task show
 *   POST /evidence-reverification/{id}/complete — mark completed
 *   POST /evidence-reverification/{id}/skip     — mark skipped
 *
 * Document is a core feature (no module key) — no module gate required.
 */
#[IsGranted('ROLE_USER')]
class EvidenceReverificationController extends AbstractController
{
    public function __construct(
        private readonly EvidenceReverificationTaskRepository $taskRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly EvidenceCascadeInvalidationService $cascadeService,
        private readonly AuditLogger $auditLogger,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
    ) {
    }

    /**
     * Reviewer queue — all open tasks for the current tenant.
     */
    #[Route('/evidence-reverification', name: 'app_evidence_reverification_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        $user = $this->security->getUser();
        $tenant = $user instanceof User ? $user->getTenant() : null;

        if ($tenant === null) {
            throw $this->createAccessDeniedException();
        }

        $filter = $request->query->get('filter', 'open'); // open | all | mine | overdue
        $open = [EvidenceReverificationTask::STATUS_PENDING, EvidenceReverificationTask::STATUS_IN_PROGRESS];
        $qb = $this->taskRepository->createQueryBuilder('t');
        $list = ListQuery::of(match ($filter) {
            'all' => $qb->orderBy('t.createdAt', \SortDirection::Descending),
            'mine' => $qb->orderBy('t.dueDate', \SortDirection::Ascending),
            default => $qb->orderBy('t.dueDate', \SortDirection::Ascending)->addOrderBy('t.createdAt', \SortDirection::Ascending),
        })->tenants([$tenant]);
        match ($filter) {
            'all' => null,
            'mine' => $user instanceof User
                ? $list->where('t.assignedTo = :me', ['me' => $user])->in('t.status', $open)
                : $list->in('t.id', []),
            'overdue' => $list->in('t.status', $open)->where('t.dueDate IS NOT NULL AND t.dueDate < :today', ['today' => new \DateTimeImmutable('today')]),
            default => $list->in('t.status', $open),
        };
        $list->with('t.documentVersion', 'dv')->with('t.control', 'ctl')->with('t.assignedTo', 'au')
            ->search($request, ['dv.fileName', 'ctl.controlId', 'au.firstName', 'au.lastName']);

        $openCount = $this->taskRepository->countOpenByTenant($tenant);

        return $this->render('evidence_reverification/index.html.twig', [
            'page' => $list->page($request),
            'filter' => $filter,
            'open_count' => $openCount,
        ]);
    }

    /**
     * Task detail / show page.
     */
    #[Route('/evidence-reverification/{id}', name: 'app_evidence_reverification_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(EvidenceReverificationTask $task): Response
    {
        $this->denyAccessUnlessGranted('view', $task);

        return $this->render('evidence_reverification/show.html.twig', [
            'task' => $task,
        ]);
    }

    /**
     * Mark a task as completed and reset evidenceOutdated on the linked entity.
     */
    #[Route('/evidence-reverification/{id}/complete', name: 'app_evidence_reverification_complete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function complete(EvidenceReverificationTask $task, Request $request): Response
    {
        $this->denyAccessUnlessGranted('complete', $task);

        if (!in_array($task->getStatus(), [EvidenceReverificationTask::STATUS_PENDING, EvidenceReverificationTask::STATUS_IN_PROGRESS], true)) {
            $this->addFlash('error', $this->translator->trans('evidence_reverification.error.not_open', [], 'document'));
            return $this->redirectToRoute('app_evidence_reverification_show', ['id' => $task->getId()]);
        }

        if (!$this->isCsrfTokenValid('revtask_complete_' . $task->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', $this->translator->trans('evidence_reverification.error.invalid_token', [], 'document'));
            return $this->redirectToRoute('app_evidence_reverification_show', ['id' => $task->getId()]);
        }

        $notes = (string) $request->request->get('notes', '');
        $user = $this->security->getUser();
        $userEntity = $user instanceof User ? $user : null;

        $task->setStatus(EvidenceReverificationTask::STATUS_COMPLETED);
        $task->setCompletedAt(new DateTimeImmutable());
        $task->setNotes($notes !== '' ? $notes : null);

        // Reset evidenceOutdated on linked entity
        if ($task->getControl() !== null) {
            $this->cascadeService->markControlReverified($task->getControl(), $userEntity);
        }
        if ($task->getComplianceFulfillment() !== null) {
            $this->cascadeService->markFulfillmentReverified($task->getComplianceFulfillment(), $userEntity);
        }

        $this->entityManager->flush();

        // Audit event
        $this->auditLogger->logCustom(
            action: 'update',
            entityType: 'evidence_reverification.task',
            entityId: $task->getId(),
            oldValues: ['status' => 'in_progress'],
            newValues: ['status' => EvidenceReverificationTask::STATUS_COMPLETED, 'notes' => $notes],
            description: 'evidence_reverification.task_completed: task#' . $task->getId(),
        );

        $this->addFlash('success', $this->translator->trans('evidence_reverification.success.completed', [], 'document'));
        return $this->redirectToRoute('app_evidence_reverification_index');
    }

    /**
     * Mark a task as skipped (reviewer decides re-verification not needed).
     */
    #[Route('/evidence-reverification/{id}/skip', name: 'app_evidence_reverification_skip', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function skip(EvidenceReverificationTask $task, Request $request): Response
    {
        $this->denyAccessUnlessGranted('skip', $task);

        if (!in_array($task->getStatus(), [EvidenceReverificationTask::STATUS_PENDING, EvidenceReverificationTask::STATUS_IN_PROGRESS], true)) {
            $this->addFlash('error', $this->translator->trans('evidence_reverification.error.not_open', [], 'document'));
            return $this->redirectToRoute('app_evidence_reverification_show', ['id' => $task->getId()]);
        }

        if (!$this->isCsrfTokenValid('revtask_skip_' . $task->getId(), (string) $request->request->get('_token'))) {
            $this->addFlash('error', $this->translator->trans('evidence_reverification.error.invalid_token', [], 'document'));
            return $this->redirectToRoute('app_evidence_reverification_show', ['id' => $task->getId()]);
        }

        $notes = (string) $request->request->get('notes', '');

        $task->setStatus(EvidenceReverificationTask::STATUS_SKIPPED);
        $task->setCompletedAt(new DateTimeImmutable());
        $task->setNotes($notes !== '' ? $notes : null);

        $this->entityManager->flush();

        $this->auditLogger->logCustom(
            action: 'update',
            entityType: 'evidence_reverification.task',
            entityId: $task->getId(),
            oldValues: ['status' => 'pending'],
            newValues: ['status' => EvidenceReverificationTask::STATUS_SKIPPED, 'notes' => $notes],
            description: 'evidence_reverification.task_skipped: task#' . $task->getId(),
        );

        $this->addFlash('info', $this->translator->trans('evidence_reverification.success.skipped', [], 'document'));
        return $this->redirectToRoute('app_evidence_reverification_index');
    }
}
