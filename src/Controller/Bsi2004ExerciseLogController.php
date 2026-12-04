<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\BCExercise;
use App\Entity\Bsi2004ExerciseLog;
use App\Form\Bsi2004ExerciseLogType;
use App\Repository\BCExerciseRepository;
use App\Repository\Bsi2004ExerciseLogRepository;
use App\Security\Voter\AuditWorkVoter;
use App\Security\Voter\Bsi2004ExerciseLogVoter;
use App\Service\AuditLogger;
use App\Service\Bsi2004ExerciseLogService;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/bcm/exercise-log', name: 'bcm_exercise_log_')]
class Bsi2004ExerciseLogController extends AbstractController
{
    use ModuleGatedControllerTrait;

    public function __construct(
        private readonly Bsi2004ExerciseLogRepository $logRepository,
        private readonly BCExerciseRepository $exerciseRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly Bsi2004ExerciseLogService $logService,
        private readonly AuditLogger $auditLogger,
        private readonly TenantContext $tenantContext,
        private readonly TranslatorInterface $translator,
        private readonly ModuleConfigurationService $moduleService,
    ) {
    }

    // -------------------------------------------------------------------------
    // Index: list all logs for tenant
    // -------------------------------------------------------------------------

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        $overdueLogs = $tenant !== null
            ? $this->logRepository->findImprovementActionsOverdue($tenant)
            : [];

        // Alva-hint deep-link: focus=improvement_overdue narrows to EXACTLY the
        // logs Bsi2004ImprovementActionOverdueRule counts (shared finder).
        $list = ListQuery::of($this->logRepository->createQueryBuilder('l')->orderBy('l.createdAt', \SortDirection::Descending))
            ->tenants($tenant !== null ? [$tenant] : [])
            ->leftJoin('l.bcExercise', 'e')
            ->search($request, ['e.name', 'l.exerciseType', 'l.overallRating']);
        if ($request->query->get('focus') === 'improvement_overdue' && $tenant !== null) {
            $list->in('l.id', array_map(static fn (Bsi2004ExerciseLog $l): ?int => $l->getId(), $overdueLogs));
        }

        return $this->render('bcm/exercise_log/index.html.twig', [
            'page'         => $list->page($request),
            'overdueCount' => count($overdueLogs),
            'focus'        => $request->query->get('focus'),
        ]);
    }

    // -------------------------------------------------------------------------
    // New: create log for a given BCExercise
    // -------------------------------------------------------------------------

    #[Route('/new/{exerciseId}', name: 'new', requirements: ['exerciseId' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(#[MapEntity(id: 'exerciseId')] BCExercise $exercise, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        // Same rule as editing the log it creates: the log inherits the
        // exercise's tenant, so ask Bsi2004ExerciseLogVoter::EDIT for an
        // unsaved log of that tenant (SUPER_ADMIN everywhere, everyone else
        // inside the own organisation). An exercise without a tenant would
        // yield an unscopable orphan log: fail closed for everyone.
        $exerciseTenant = $exercise->getTenant();
        $probe = (new Bsi2004ExerciseLog())->setTenant($exerciseTenant);
        if ($exerciseTenant === null || !$this->isGranted(Bsi2004ExerciseLogVoter::EDIT, $probe)) {
            throw $this->createAccessDeniedException('Cross-tenant access denied.');
        }

        if ($exercise->hasExerciseLog()) {
            $this->addFlash('warning', $this->translator->trans('bsi_200_4_exercise.error.log_already_exists', [], 'bsi_200_4_exercise'));
            return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $exercise->getExerciseLog()?->getId()]);
        }

        $log = $this->logService->createFromExercise($exercise);

        $form = $this->createForm(Bsi2004ExerciseLogType::class, $log);

        // Pre-fill unmapped fields from entity
        $form->get('objectivesText')->setData(implode("\n", $log->getObjectives()));
        $form->get('participantsText')->setData(
            implode(', ', array_column($log->getParticipants(), 'name'))
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyUnmappedFields($form, $log);

            $this->entityManager->persist($log);
            $this->entityManager->flush();

            $this->auditLogger->logCustom(
                AuditLogger::ACTION_BSI_2004_LOG_CREATED,
                'Bsi2004ExerciseLog',
                $log->getId(),
                null,
                ['exercise_id' => $exercise->getId()],
                sprintf('BSI-200-4 Logbuch für Übung "%s" erstellt.', $exercise->getName() ?? '?')
            );

            $this->addFlash('success', $this->translator->trans('bsi_200_4_exercise.action.created', [], 'bsi_200_4_exercise'));
            return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('bcm/exercise_log/new.html.twig', [
            'exercise' => $exercise,
            'log'      => $log,
            'form'     => $form,
        ], new Response(status: $status));
    }

    // -------------------------------------------------------------------------
    // Show: full log detail
    // -------------------------------------------------------------------------

    #[Route('/{id}', name: 'show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted(Bsi2004ExerciseLogVoter::VIEW, subject: 'log')]
    public function show(#[MapEntity(id: 'id')] Bsi2004ExerciseLog $log): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        return $this->render('bcm/exercise_log/show.html.twig', [
            'log' => $log,
        ]);
    }

    // -------------------------------------------------------------------------
    // Edit: edit log (only if not yet submitted)
    // -------------------------------------------------------------------------

    #[Route('/{id}/edit', name: 'edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(Bsi2004ExerciseLogVoter::EDIT, subject: 'log')]
    public function edit(#[MapEntity(id: 'id')] Bsi2004ExerciseLog $log, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        $form = $this->createForm(Bsi2004ExerciseLogType::class, $log);

        // Pre-fill unmapped fields
        $form->get('objectivesText')->setData(implode("\n", $log->getObjectives()));
        $form->get('participantsText')->setData(
            implode(', ', array_column($log->getParticipants(), 'name'))
        );

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->applyUnmappedFields($form, $log);

            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('bsi_200_4_exercise.action.saved', [], 'bsi_200_4_exercise'));
            return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('bcm/exercise_log/edit.html.twig', [
            'log'  => $log,
            'form' => $form,
        ], new Response(status: $status));
    }

    // -------------------------------------------------------------------------
    // Submit: finalize log
    // -------------------------------------------------------------------------

    #[Route('/{id}/submit', name: 'submit', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    #[IsGranted(Bsi2004ExerciseLogVoter::EDIT, subject: 'log')]
    public function submit(#[MapEntity(id: 'id')] Bsi2004ExerciseLog $log, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('bsi_log_submit_' . $log->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('bsi_200_4_exercise.error.invalid_token', [], 'bsi_200_4_exercise'));
            return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
        }

        $user = $this->getUser();
        if (!$user instanceof \App\Entity\User) {
            throw $this->createAccessDeniedException();
        }

        $this->logService->markComplete($log, $user);

        $this->addFlash('success', $this->translator->trans('bsi_200_4_exercise.action.submitted', [], 'bsi_200_4_exercise'));
        return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
    }

    // -------------------------------------------------------------------------
    // Confirm: auditor confirms
    // -------------------------------------------------------------------------

    #[Route('/{id}/confirm', name: 'confirm', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(AuditWorkVoter::AUDIT_WORK)] // S27: auditors and managers, not the read-only reviewer roles
    #[IsGranted(Bsi2004ExerciseLogVoter::CONFIRM, subject: 'log')]
    public function confirm(#[MapEntity(id: 'id')] Bsi2004ExerciseLog $log, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('bsi_log_confirm_' . $log->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('bsi_200_4_exercise.error.invalid_token', [], 'bsi_200_4_exercise'));
            return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
        }

        $user = $this->getUser();
        if (!$user instanceof \App\Entity\User) {
            throw $this->createAccessDeniedException();
        }

        $this->logService->confirmByAuditor($log, $user);

        $this->addFlash('success', $this->translator->trans('bsi_200_4_exercise.action.confirmed', [], 'bsi_200_4_exercise'));
        return $this->redirectToRoute('bcm_exercise_log_show', ['id' => $log->getId()]);
    }

    // -------------------------------------------------------------------------
    // Calendar: 12-month forward view
    // -------------------------------------------------------------------------

    #[Route('/calendar', name: 'calendar', methods: ['GET'])]
    #[IsGranted('ROLE_MANAGER')]
    public function calendar(): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        $tenant = $this->tenantContext->getCurrentTenant();

        // Load BCExercises scheduled within the next 12 months
        $now  = new \DateTime();
        $end  = (new \DateTime())->modify('+12 months');

        // Own tenant only; a SUPER_ADMIN without tenant context sees all.
        $allExercises = $tenant !== null || $this->isGranted('ROLE_SUPER_ADMIN')
            ? $this->exerciseRepository->findUpcoming($tenant)
            : [];

        // Filter to max 12-month forward window
        $exercises = array_filter(
            $allExercises,
            static fn (BCExercise $ex): bool =>
                $ex->getExerciseDate() !== null
                && $ex->getExerciseDate() >= $now
                && $ex->getExerciseDate() <= $end
        );

        // Group by month (Y-m key)
        $byMonth = [];
        foreach ($exercises as $ex) {
            /** @var BCExercise $ex */
            $key = $ex->getExerciseDate()?->format('Y-m') ?? 'unknown';
            $byMonth[$key][] = $ex;
        }
        ksort($byMonth);

        return $this->render('bcm/exercise_log/calendar.html.twig', [
            'byMonth'   => $byMonth,
            'rangeFrom' => $now,
            'rangeTo'   => $end,
        ]);
    }

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    private function applyUnmappedFields(\Symfony\Component\Form\FormInterface $form, Bsi2004ExerciseLog $log): void
    {
        // Objectives from textarea → JSON array
        $objText = (string) $form->get('objectivesText')->getData();
        $objectives = array_values(array_filter(
            array_map('trim', explode("\n", $objText)),
            static fn (string $l): bool => $l !== ''
        ));
        $log->setObjectives($objectives);

        // Participants from comma-separated textarea → JSON array
        $partText = (string) $form->get('participantsText')->getData();
        $participants = [];
        foreach (explode(',', $partText) as $name) {
            $name = trim($name);
            if ($name !== '') {
                $participants[] = ['name' => $name];
            }
        }
        $log->setParticipants($participants);

        // ImprovementActions from collection sub-form
        $actionsData = [];
        /** @var \Symfony\Component\Form\FormInterface $child */
        foreach ($form->get('improvementActionsCollection') as $child) {
            $data = $child->getData();
            if (is_array($data) && !empty($data['description'])) {
                $actionsData[] = $data;
            }
        }
        $log->setImprovementActions($actionsData !== [] ? $actionsData : null);
    }
}
