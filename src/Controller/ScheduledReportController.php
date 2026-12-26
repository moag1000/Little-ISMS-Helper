<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Controller\Trait\InPageFormTrait;
use App\Entity\ScheduledReport;
use App\Form\ScheduledReportType;
use App\Repository\ScheduledReportRepository;
use App\Service\Report\ScheduledReportRunner;
use App\Service\Report\ScheduledReportSkippedException;
use App\Service\TenantContext;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Scheduled Report Controller
 *
 * Manages scheduled reports - create, edit, activate/deactivate, and trigger.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/reports/scheduled')]
#[IsGranted('ROLE_MANAGER')]
#[RequiresModule('scheduled_reports')]
class ScheduledReportController extends AbstractController
{
    use InPageFormTrait;

    public function __construct(
        private readonly ScheduledReportRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
        private readonly ScheduledReportRunner $runner,
        private readonly ?\Psr\Log\LoggerInterface $logger = null,
    ) {
    }

    #[Route('/', name: 'app_scheduled_report_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tenantId = $this->tenantContext->getCurrentTenantId();
        $statistics = $this->repository->getStatistics($tenantId);
        $dueReports = $tenantId !== null ? $this->repository->findDueReports($tenantId) : [];
        $list = ListQuery::of($this->repository->createQueryBuilder('sr')->orderBy('sr.name', \SortDirection::Ascending))
            ->search($request, ['sr.name', 'sr.reportType']);
        if ($tenantId === null) {
            $list->where('1 = 0');
        } else {
            $list->where('sr.tenantId = :tenantId', ['tenantId' => $tenantId]);
        }

        return $this->render('scheduled_report/index.html.twig', [
            'page' => $list->page($request),
            'statistics' => $statistics,
            'due_reports' => $dueReports,
        ]);
    }

    #[Route('/new', name: 'app_scheduled_report_new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        $report = new ScheduledReport();
        $report->setTenantId($this->tenantContext->getCurrentTenantId());
        $report->setCreatedBy($this->getUser());
        $report->setLocale($request->getLocale());

        $form = $this->createForm(ScheduledReportType::class, $report);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Calculate initial next run time
            $report->calculateNextRunAt();

            $this->entityManager->persist($report);
            $this->entityManager->flush();

            $this->addFlash('success', 'scheduled_report.flash.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->scheduledReportStreamSave($report, isNew: true);
            }
            return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('scheduled_report/_form_modal.html.twig', [
                'report' => $report,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('scheduled_report/new.html.twig', [
            'report' => $report,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/{id}', name: 'app_scheduled_report_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Request $request, ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('scheduled_report/_detail_modal.html.twig', [
                'report' => $report,
            ]);
        }

        return $this->render('scheduled_report/show.html.twig', [
            'report' => $report,
        ]);
    }

    #[Route('/{id}/edit', name: 'app_scheduled_report_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Request $request, ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        $form = $this->createForm(ScheduledReportType::class, $report);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Recalculate next run time if schedule changed
            $report->calculateNextRunAt();

            $this->entityManager->flush();

            $this->addFlash('success', 'scheduled_report.flash.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->scheduledReportStreamSave($report, isNew: false);
            }
            return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('scheduled_report/_form_modal.html.twig', [
                'report' => $report,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('scheduled_report/edit.html.twig', [
            'report' => $report,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/{id}/toggle', name: 'app_scheduled_report_toggle', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function toggle(Request $request, ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        if ($this->isCsrfTokenValid('toggle' . $report->getId(), $request->request->getString('_token'))) {
            $report->setIsActive(!$report->isActive());

            if ($report->isActive()) {
                // Calculate next run time when activating
                $report->calculateNextRunAt();
            }

            $this->entityManager->flush();

            $flashKey = $report->isActive() ? 'scheduled_report.flash.activated' : 'scheduled_report.flash.deactivated';
            $this->addFlash('success', $flashKey);
        }

        return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
    }

    #[Route('/{id}/trigger', name: 'app_scheduled_report_trigger', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_ADMIN')]
    public function trigger(Request $request, ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        if ($this->isCsrfTokenValid('trigger' . $report->getId(), $request->request->getString('_token'))) {
            [$outcome, $message] = $this->runner->run($report);
            match ($outcome) {
                ScheduledReportRunner::OUTCOME_SENT => $this->addFlash('success', 'scheduled_report.flash.triggered'),
                ScheduledReportRunner::OUTCOME_SKIPPED => $this->addFlash('warning', $message),
                default => $this->addFlash('error', 'scheduled_report.flash.trigger_failed'),
            };
        }

        return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
    }

    #[Route('/{id}/preview', name: 'app_scheduled_report_preview', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function preview(ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        try {
            $content = $this->runner->preview($report);
            $filename = $report->getReportType() . '_preview.' . ($report->getFormat() === 'pdf' ? 'pdf' : 'xlsx');
            $mimeType = $report->getFormat() === 'pdf'
                ? 'application/pdf'
                : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

            return new Response($content, Response::HTTP_OK, [
                'Content-Type' => $mimeType,
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        } catch (ScheduledReportSkippedException $e) {
            $this->addFlash('warning', $e->getMessage());
            return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
        } catch (\Throwable $e) {
            $this->logger?->warning('Scheduled report preview failed: {msg}', ['msg' => $e->getMessage()]);
            $this->addFlash('error', 'scheduled_report.flash.preview_failed');
            return $this->redirectToRoute('app_scheduled_report_show', ['id' => $report->getId()]);
        }
    }

    #[Route('/{id}/delete', name: 'app_scheduled_report_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, ScheduledReport $report): Response
    {
        $this->checkAccess($report);

        if ($this->isCsrfTokenValid('delete' . $report->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($report);
            $this->entityManager->flush();

            $this->addFlash('success', 'scheduled_report.flash.deleted');
        }

        return $this->redirectToRoute('app_scheduled_report_index');
    }

    /** Turbo Stream after a successful in-modal ScheduledReport save (row replace/append). */
    private function scheduledReportStreamSave(ScheduledReport $report, bool $isNew): Response
    {
        return $this->render('scheduled_report/_stream_save.html.twig', [
            'report' => $report,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    /**
     * Check if user has access to this report (tenant check)
     */
    private function checkAccess(ScheduledReport $report): void
    {
        if ($report->getTenantId() !== $this->tenantContext->getCurrentTenantId()) {
            throw $this->createAccessDeniedException('Access denied to this scheduled report.');
        }
    }
}
