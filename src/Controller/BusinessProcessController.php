<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Component\Security\Core\User\UserInterface;
use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\BusinessProcess;
use App\Form\BusinessProcessType;
use App\Repository\BusinessProcessRepository;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Service\ModuleConfigurationService;
use App\Enum\RiskStatus;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
class BusinessProcessController extends AbstractController
{
    use LocalizedFlashTrait;
    use ModuleGatedControllerTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
        private readonly ModuleConfigurationService $moduleService,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'business_process';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }
    #[Route('/bcm/business-process', name: 'app_business_process_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        // Get current user's tenant
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();

        // Get view filter parameter
        $view = $request->query->get('view', 'own'); // Default: inherited

        // View filter: own / subsidiaries / inherited (own + ancestors); without organisation every row.
        $list = ListQuery::of($this->businessProcessRepository->createQueryBuilder('bp')->orderBy('bp.name', \SortDirection::Ascending));
        if ($tenant) {
            $list->tenants(ListQuery::viewTenants($tenant, in_array($view, ['orphaned', 'all'], true) ? 'inherited' : $view));
            $inheritanceInfo = [
                'hasParent' => $tenant->getParent() !== null,
                'hasSubsidiaries' => $tenant->getSubsidiaries()->count() > 0,
                'currentView' => $view
            ];
        } else {
            $inheritanceInfo = [
                'hasParent' => false,
                'hasSubsidiaries' => false,
                'currentView' => 'own'
            ];
        }

        // Criticality filter (was a separate /bcm list before; one list now).
        $criticality = (string) $request->query->get('criticality', '');
        $list->equals('bp.criticality', $criticality)
            ->ismsScope($request)
            ->leftJoin('bp.processOwnerUser', 'ou')
            ->leftJoin('bp.processOwnerPerson', 'op')
            ->search($request, ['bp.name', 'bp.description', 'ou.firstName', 'ou.lastName', 'op.fullName']);

        // Summary chips count the list as shown (view applied).
        $criticalCount = $list->countWhere('bp.criticality = :crit', ['crit' => 'critical']);
        $withRisksCount = $list->countWhere(
            'EXISTS (SELECT 1 FROM ' . BusinessProcess::class . ' bpr JOIN bpr.identifiedRisks rk WHERE bpr.id = bp.id AND rk.status NOT IN (:handled))',
            ['handled' => array_map(static fn (RiskStatus $s): string => $s->value, array_filter(RiskStatus::cases(), static fn (RiskStatus $s): bool => $s->isHandled()))],
        );

        return $this->render('business_process/index.html.twig', [
            'page' => $list->page($request),
            'critical_count' => $criticalCount,
            'with_risks_count' => $withRisksCount,
            'inheritanceInfo' => $inheritanceInfo,
            'currentTenant' => $tenant,
            'current_criticality' => $criticality,
        ]);
    }
    #[Route('/bcm/business-process/new', name: 'app_business_process_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        $businessProcess = new BusinessProcess();

        // Set tenant from current user
        $user = $this->security->getUser();
        if ($user instanceof UserInterface && $user->getTenant()) {
            $businessProcess->setTenant($user->getTenant());
        }
        // UX-P1 T4.11 — pre-fill owner with the current user so the typical
        // single-tenant single-admin flow doesn't force a re-pick.
        if ($user instanceof \App\Entity\User && $businessProcess->getProcessOwnerUser() === null) {
            $businessProcess->setProcessOwnerUser($user);
        }

        $form = $this->createForm(BusinessProcessType::class, $businessProcess);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($businessProcess);
            $this->entityManager->flush();

            $this->flashSuccess('business_process.success.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->businessProcessStreamSave($businessProcess, isNew: true);
            }
            return $this->redirectToRoute('app_business_process_show', ['id' => $businessProcess->getId()], Response::HTTP_SEE_OTHER);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('business_process/_form_modal.html.twig', [
                'business_process' => $businessProcess,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('business_process/new.html.twig', [
            'business_process' => $businessProcess,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/bcm/business-process/{id}', name: 'app_business_process_show', methods: ['GET'])]
    public function show(Request $request, BusinessProcess $businessProcess): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        // In-modal → condensed read-only detail; direct URL → full page (fallback).
        if ($this->isTurboFrameRequest($request)) {
            return $this->render('business_process/_detail_modal.html.twig', [
                'business_process' => $businessProcess,
            ]);
        }

        // Calculate additional metrics for display
        $metrics = [
            'business_impact_score' => $businessProcess->getBusinessImpactScore(),
            'suggested_availability' => $businessProcess->getSuggestedAvailabilityValue(),
            'process_risk_level' => $businessProcess->getProcessRiskLevel(),
            'criticality_aligned' => $businessProcess->isCriticalityAligned(),
            'active_risks' => $businessProcess->getActiveRiskCount(),
            'unmitigated_high_risks' => $businessProcess->hasUnmitigatedHighRisks(),
            'suggested_rto' => $businessProcess->getSuggestedRTO(),
        ];

        return $this->render('business_process/show.html.twig', [
            'business_process' => $businessProcess,
            'metrics' => $metrics,
        ]);
    }
    #[Route('/bcm/business-process/{id}/edit', name: 'app_business_process_edit', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function edit(Request $request, BusinessProcess $businessProcess, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        $form = $this->createForm(BusinessProcessType::class, $businessProcess);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            $this->flashSuccess('business_process.success.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->businessProcessStreamSave($businessProcess, isNew: false);
            }
            return $this->redirectToRoute('app_business_process_index', [], Response::HTTP_SEE_OTHER);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('business_process/_form_modal.html.twig', [
                'business_process' => $businessProcess,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('business_process/edit.html.twig', [
            'business_process' => $businessProcess,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/bcm/business-process/{id}', name: 'app_business_process_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, BusinessProcess $businessProcess, EntityManagerInterface $entityManager, TranslatorInterface $translator): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        if ($this->isCsrfTokenValid('delete'.$businessProcess->getId(), $request->request->getString('_token'))) {
            $entityManager->remove($businessProcess);
            $entityManager->flush();

            $this->flashSuccess('business_process.success.deleted');
        }

        return $this->redirectToRoute('app_business_process_index', [], Response::HTTP_SEE_OTHER);
    }
    #[Route('/bcm/business-process/{id}/bia', name: 'app_business_process_bia', methods: ['GET'])]
    public function bia(BusinessProcess $businessProcess): Response
    {
        if ($redirect = $this->checkModuleActive('bcm')) {
            return $redirect;
        }

        // Business Impact Analysis view
        $biaData = [
            'rto' => $businessProcess->getRto(),
            'rpo' => $businessProcess->getRpo(),
            'mtpd' => $businessProcess->getMtpd(),
            'financial_impact_hour' => $businessProcess->getFinancialImpactPerHour(),
            'financial_impact_day' => $businessProcess->getFinancialImpactPerDay(),
            'reputational_impact' => $businessProcess->getReputationalImpact(),
            'regulatory_impact' => $businessProcess->getRegulatoryImpact(),
            'operational_impact' => $businessProcess->getOperationalImpact(),
            'business_impact_score' => $businessProcess->getBusinessImpactScore(),
            'suggested_availability' => $businessProcess->getSuggestedAvailabilityValue(),
        ];

        return $this->render('business_process/bia.html.twig', [
            'business_process' => $businessProcess,
            'bia_data' => $biaData,
        ]);
    }
    /** Turbo Stream after a successful in-modal BusinessProcess save (row replace/append). */
    private function businessProcessStreamSave(BusinessProcess $businessProcess, bool $isNew): Response
    {
        return $this->render('business_process/_stream_save.html.twig', [
            'business_process' => $businessProcess,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }
}
