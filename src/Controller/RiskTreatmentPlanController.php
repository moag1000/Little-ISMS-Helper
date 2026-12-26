<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use DateTimeImmutable;
use App\Controller\Trait\InPageFormTrait;
use App\Entity\RiskTreatmentPlan;
use App\Util\ListQuery;
use App\Form\RiskTreatmentPlanType;
use App\Repository\AuditLogRepository;
use App\Repository\RiskTreatmentPlanRepository;
use App\Service\Prefill\RecordPrefill;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[RequiresModule('risk_treatment_plans')]
class RiskTreatmentPlanController extends AbstractController
{
    use InPageFormTrait;

    public function __construct(
        private readonly RiskTreatmentPlanRepository $riskTreatmentPlanRepository,
        private readonly AuditLogRepository $auditLogRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly TenantContext $tenantContext,
        private readonly RecordPrefill $recordPrefill,
    ) {
    }
    #[Route('/risk-treatment-plan', name: 'app_risk_treatment_plan_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        // Get filter parameters
        $status = $request->query->get('status');
        $priority = $request->query->get('priority');
        $responsiblePerson = $request->query->get('responsible_person');
        $overdueOnly = $request->query->get('overdue_only');

        // S31: filter, count and page in SQL
        $currentTenant = $this->tenantContext->getCurrentTenant();
        $list = ListQuery::of($this->riskTreatmentPlanRepository->createQueryBuilder('p')->orderBy('p.id', \SortDirection::Ascending))
            ->with('p.risk', 'pr')
            ->with('p.responsiblePersonUser', 'pu')
            ->with('p.responsiblePerson', 'pp');
        if ($currentTenant !== null) {
            $list->tenants([$currentTenant]);
        }
        $list->equals('p.status', $status)->equals('p.priority', $priority);
        $list->contains(["CONCAT(pu.firstName, ' ', pu.lastName)", 'pp.fullName'], $responsiblePerson);
        $list->search($request, ['p.title', 'pr.title', "CONCAT(pu.firstName, ' ', pu.lastName)", 'pp.fullName']);

        $now = new DateTimeImmutable();
        $overdueDql = "p.status NOT IN ('completed', 'cancelled') AND p.targetCompletionDate < :overdue_now";
        if ($overdueOnly === '1') {
            $list->where($overdueDql, ['overdue_now' => $now]);
        }

        // Filter to approaching deadlines (due within N days, not overdue)
        $approachingDays = $request->query->get('approaching');
        if ($approachingDays !== null && is_numeric($approachingDays)) {
            $futureDate = (new DateTimeImmutable())->modify('+' . \App\Util\BoundedQuery::clamp($approachingDays, 0, 3650) . ' days');
            $list->where('p.targetCompletionDate >= :approach_from AND p.targetCompletionDate <= :approach_to', [
                'approach_from' => $now,
                'approach_to' => $futureDate,
            ]);
        }

        return $this->render('risk_treatment_plan/index.html.twig', [
            'page' => $list->page($request),
            'overdue_count' => $list->countWhere($overdueDql, ['overdue_now' => $now]),
            'in_progress_count' => $list->countWhere('p.status = :st_progress', ['st_progress' => 'in_progress']),
            'completed_count' => $list->countWhere('p.status = :st_completed', ['st_completed' => 'completed']),
        ]);
    }
    #[Route('/risk-treatment-plan/new', name: 'app_risk_treatment_plan_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request): Response
    {
        $riskTreatmentPlan = new RiskTreatmentPlan();
        $riskTreatmentPlan->setTenant($this->tenantContext->getCurrentTenant());
        // "Maßnahme ableiten" from a risk page: ?fromRisk= (same tenant only)
        $this->recordPrefill->treatmentPlan($riskTreatmentPlan, $request, $this->tenantContext->getCurrentTenant());

        $form = $this->createForm(RiskTreatmentPlanType::class, $riskTreatmentPlan);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($riskTreatmentPlan);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('risk_treatment_plan.success.created', [], 'messages'));

            if ($this->isTurboFrameRequest($request)) {
                return $this->riskTreatmentPlanStreamSave($riskTreatmentPlan, isNew: true);
            }
            return $this->redirectToRoute('app_risk_treatment_plan_show', ['id' => $riskTreatmentPlan->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('risk_treatment_plan/_form_modal.html.twig', [
                'plan' => $riskTreatmentPlan,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('risk_treatment_plan/new.html.twig', [
            'plan' => $riskTreatmentPlan,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/risk-treatment-plan/{id}', name: 'app_risk_treatment_plan_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(Request $request, RiskTreatmentPlan $riskTreatmentPlan): Response
    {
        // In-modal → condensed read-only detail; direct URL → full page (fallback).
        if ($this->isTurboFrameRequest($request)) {
            return $this->render('risk_treatment_plan/_detail_modal.html.twig', [
                'plan' => $riskTreatmentPlan,
            ]);
        }

        // Get audit log history for this plan (last 10 entries)
        $auditLogs = $this->auditLogRepository->findByEntity('RiskTreatmentPlan', $riskTreatmentPlan->getId());
        $recentAuditLogs = array_slice($auditLogs, 0, 10);

        return $this->render('risk_treatment_plan/show.html.twig', [
            'plan' => $riskTreatmentPlan,
            'auditLogs' => $recentAuditLogs,
            'totalAuditLogs' => count($auditLogs),
        ]);
    }
    #[Route('/risk-treatment-plan/{id}/edit', name: 'app_risk_treatment_plan_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, RiskTreatmentPlan $riskTreatmentPlan): Response
    {
        $form = $this->createForm(RiskTreatmentPlanType::class, $riskTreatmentPlan);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $riskTreatmentPlan->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('risk_treatment_plan.success.updated', [], 'messages'));

            if ($this->isTurboFrameRequest($request)) {
                return $this->riskTreatmentPlanStreamSave($riskTreatmentPlan, isNew: false);
            }
            return $this->redirectToRoute('app_risk_treatment_plan_show', ['id' => $riskTreatmentPlan->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('risk_treatment_plan/_form_modal.html.twig', [
                'plan' => $riskTreatmentPlan,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('risk_treatment_plan/edit.html.twig', [
            'plan' => $riskTreatmentPlan,
            'form' => $form,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal RiskTreatmentPlan save (row replace/append). */
    private function riskTreatmentPlanStreamSave(RiskTreatmentPlan $plan, bool $isNew): Response
    {
        return $this->render('risk_treatment_plan/_stream_save.html.twig', [
            'plan' => $plan,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }
    #[Route('/risk-treatment-plan/{id}/delete', name: 'app_risk_treatment_plan_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, RiskTreatmentPlan $riskTreatmentPlan): Response
    {
        if ($this->isCsrfTokenValid('delete'.$riskTreatmentPlan->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($riskTreatmentPlan);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('risk_treatment_plan.success.deleted', [], 'messages'));
        }

        return $this->redirectToRoute('app_risk_treatment_plan_index');
    }
}
