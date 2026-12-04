<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\AuditProgram;
use App\Entity\User;
use App\Form\AuditProgramType;
use App\Lifecycle\Exception\ReasonRequiredException;
use App\Lifecycle\InvalidTransitionException;
use App\Lifecycle\LifecycleService;
use App\Repository\AuditProgramRepository;
use App\Security\Voter\RecordResponsibleVoter;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\TenantContext;
use App\Util\ListQuery;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * AuditProgramController — ISO 19011 §5.4 Audit Programme CRUD.
 *
 * RBAC: ROLE_AUDITOR required for read-actions.
 * Write actions (new/edit/archive) require ROLE_MANAGER. The programme owner
 * (RecordResponsibleVoter) may open and edit their programme without those roles.
 * Module gate: `audits`.
 */
#[Route('/audit-programs', name: 'app_audit_program_')]
class AuditProgramController extends AbstractController
{
    use LocalizedFlashTrait;
    use ModuleGatedControllerTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly AuditProgramRepository $auditProgramRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly ModuleConfigurationService $moduleService,
        private readonly LifecycleService $lifecycleService,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'audit_program';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    // ── Index ──────────────────────────────────────────────────────────────────

    #[Route('', name: 'index', methods: ['GET'])]
    #[IsGranted('ROLE_AUDITOR')]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        $tenant   = $this->tenantContext->getCurrentTenant();
        $base = fn (): ListQuery => ListQuery::of(
            $this->auditProgramRepository->createQueryBuilder('ap')->orderBy('ap.startDate', \SortDirection::Descending),
        )->tenants($tenant !== null ? [$tenant] : []);

        $counts       = $base();
        $statusCounts = [];
        foreach (['active', 'planning', 'completed'] as $status) {
            $n = $counts->countWhere('ap.status = :st', ['st' => $status]);
            if ($n > 0) {
                $statusCounts[$status] = $n;
            }
        }

        return $this->render('audit_program/index.html.twig', [
            'page' => $base()->search($request, ['ap.name', 'ap.description'])->page($request),
            'status_counts' => $statusCounts,
        ]);
    }

    // ── Show ───────────────────────────────────────────────────────────────────

    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    // The programme owner gets the review reminder, also without a reviewer role.
    #[IsGranted(new Expression(RecordResponsibleVoter::AUDITOR_OR_RESPONSIBLE), subject: 'auditProgram')]
    public function show(Request $request, AuditProgram $auditProgram): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('audit_program/_detail_modal.html.twig', [
                'program' => $auditProgram,
            ]);
        }

        return $this->render('audit_program/show.html.twig', [
            'program' => $auditProgram,
        ]);
    }

    // ── New ────────────────────────────────────────────────────────────────────

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        $program = new AuditProgram();
        $program->setTenant($this->tenantContext->getCurrentTenant());
        $program->setCreatedBy($this->getUser());

        $form = $this->createForm(AuditProgramType::class, $program);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($program);
            $this->entityManager->flush();

            $this->auditLogger->logCreate(
                'AuditProgram',
                $program->getId(),
                ['name' => $program->getName()],
            );

            $this->flashSuccess('audit_program.success.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->auditProgramStreamSave($program, true);
            }

            return $this->redirectToRoute('app_audit_program_show', [
                '_locale' => $request->getLocale(),
                'id'      => $program->getId(),
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('audit_program/_form_modal.html.twig', [
                'form'    => $form,
                'program' => $program,
            ], new Response(status: $status));
        }

        return $this->render('audit_program/new.html.twig', [
            'form'    => $form,
            'program' => $program,
        ], new Response(status: $status));
    }

    // ── Edit ───────────────────────────────────────────────────────────────────

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::MANAGER_OR_RESPONSIBLE), subject: 'auditProgram')]
    public function edit(Request $request, AuditProgram $auditProgram): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        $form = $this->createForm(AuditProgramType::class, $auditProgram);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $auditProgram->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->auditLogger->logUpdate(
                'AuditProgram',
                $auditProgram->getId(),
                [],
                ['name' => $auditProgram->getName()],
            );

            $this->flashSuccess('audit_program.success.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->auditProgramStreamSave($auditProgram, false);
            }

            return $this->redirectToRoute('app_audit_program_show', [
                '_locale' => $request->getLocale(),
                'id'      => $auditProgram->getId(),
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('audit_program/_form_modal.html.twig', [
                'form'    => $form,
                'program' => $auditProgram,
            ], new Response(status: $status));
        }

        return $this->render('audit_program/edit.html.twig', [
            'form'    => $form,
            'program' => $auditProgram,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal AuditProgram save (row replace/append). */
    private function auditProgramStreamSave(AuditProgram $program, bool $isNew): Response
    {
        return $this->render('audit_program/_stream_save.html.twig', [
            'program' => $program,
            'is_new'  => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    // ── Archive ────────────────────────────────────────────────────────────────

    #[Route('/{id}/archive', name: 'archive', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_MANAGER')]
    // Symfony does not interpolate "{id}" in a plain token id — the
    // expression builds the same id the template signs.
    #[IsCsrfTokenValid(new Expression('"archive-audit-program-" ~ args["auditProgram"].getId()'))]
    public function archive(Request $request, AuditProgram $auditProgram): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        // Status change goes through audit_program_lifecycle (audit-log row,
        // tenant guard, per-tenant role/reason overrides) — never setStatus().
        if (!$this->isGranted('lifecycle.audit_program_lifecycle.archive', $auditProgram)) {
            throw $this->createAccessDeniedException();
        }

        $reason = trim((string) $request->request->get('reason', ''));
        $user = $this->getUser();
        $now = new DateTimeImmutable();
        $auditProgram->setArchivedAt($now);
        $auditProgram->setUpdatedAt($now);

        try {
            $this->lifecycleService->transition(
                $auditProgram,
                'audit_program_lifecycle',
                'archive',
                $user instanceof User ? $user : null,
                $reason !== '' ? $reason : null,
            );
        } catch (ReasonRequiredException) {
            $this->entityManager->refresh($auditProgram);
            $this->flashError('audit_program.error.archive_reason_required');

            return $this->redirectToRoute('app_audit_program_show', [
                '_locale' => $request->getLocale(),
                'id'      => $auditProgram->getId(),
            ]);
        } catch (InvalidTransitionException) {
            $this->entityManager->refresh($auditProgram);
            $this->flashError('audit_program.error.archive_not_allowed');

            return $this->redirectToRoute('app_audit_program_show', [
                '_locale' => $request->getLocale(),
                'id'      => $auditProgram->getId(),
            ]);
        }

        $this->flashSuccess('audit_program.success.archived');

        return $this->redirectToRoute('app_audit_program_index', [
            '_locale' => $request->getLocale(),
        ]);
    }

    // ── Delete ─────────────────────────────────────────────────────────────────

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    #[IsCsrfTokenValid(new Expression('"delete-audit-program-" ~ args["auditProgram"].getId()'))]
    public function delete(Request $request, AuditProgram $auditProgram): Response
    {
        if ($redirect = $this->checkModuleActive('audits')) {
            return $redirect;
        }

        $name = $auditProgram->getName();
        $id = $auditProgram->getId();

        $this->entityManager->remove($auditProgram);
        $this->entityManager->flush();

        $this->auditLogger->logDelete('AuditProgram', $id, ['name' => $name]);
        $this->flashSuccess('audit_program.success.deleted');

        return $this->redirectToRoute('app_audit_program_index', ['_locale' => $request->getLocale()]);
    }
}
