<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Asset;
use App\Entity\Tenant;
use DateTimeImmutable;
use App\Entity\ComplianceFramework;
use App\Form\ComplianceFrameworkType;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Service\ComplianceRequirementFulfillmentService;
use App\Service\TenantContext;
use App\Util\ListPage;
use App\Service\Tisax\RequirementLevelMetadataLoader;
use App\Service\Tisax\TisaxMaturityAssessmentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Security\Voter\TenantScopedAdminVoter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[RequiresModule('compliance')]
class ComplianceFrameworkController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ComplianceRequirementFulfillmentService $complianceRequirementFulfillmentService,
        private readonly TenantContext $tenantContext,
        private readonly TranslatorInterface $translator,
        private readonly TisaxMaturityAssessmentService $tisaxMaturityAssessmentService,
        private readonly ComplianceRequirementFulfillmentRepository $fulfillmentRepository,
        private readonly ?RequirementLevelMetadataLoader $metadataLoader = null,
    ) {}
    #[Route('/compliance/framework', name: 'app_compliance_framework_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        $filters = [
            'active' => $request->query->get('active'),
            'mandatory' => $request->query->get('mandatory'),
            'industry' => $request->query->get('industry'),
        ];

        $queryBuilder = $this->complianceFrameworkRepository->createQueryBuilder('f')
            ->orderBy('f.name', \SortDirection::Ascending);

        // Apply filters
        if ($filters['active'] !== null && $filters['active'] !== '') {
            $queryBuilder->andWhere('f.active = :active')
                ->setParameter('active', $filters['active'] === '1');
        }

        if ($filters['mandatory'] !== null && $filters['mandatory'] !== '') {
            $queryBuilder->andWhere('f.mandatory = :mandatory')
                ->setParameter('mandatory', $filters['mandatory'] === '1');
        }

        if (isset($filters['industry']) && ($filters['industry'] !== '' && $filters['industry'] !== '0')) {
            $queryBuilder->andWhere('f.applicableIndustry = :industry')
                ->setParameter('industry', $filters['industry']);
        }

        $frameworks = $queryBuilder->getQuery()->getResult();

        // Get unique industries for filter
        $industries = $this->complianceFrameworkRepository->createQueryBuilder('f')
            ->select('DISTINCT f.applicableIndustry')
            ->orderBy('f.applicableIndustry', \SortDirection::Ascending)
            ->getQuery()
            ->getScalarResult();

        $tenant = $this->tenantContext->getCurrentTenant();
        $compliancePercentages = $tenant instanceof Tenant
            ? $this->fulfillmentRepository->fulfilledShareByFramework(
                $tenant,
                array_map(static fn (ComplianceFramework $f): int => (int) $f->getId(), $frameworks),
            )
            : [];

        return $this->render('compliance/framework/index.html.twig', [
            'compliancePercentages' => $compliancePercentages,
            'page' => ListPage::fromRequest( // @bounded-load: global framework catalogue
                $frameworks,
                $request,
                static fn(ComplianceFramework $f): array => [$f->getCode(), $f->getName(), $f->getApplicableIndustry()],
            ),
            'filters' => $filters,
            'industries' => array_column($industries, 'applicableIndustry'),
        ]);
    }
    #[Route('/compliance/framework/new', name: 'app_compliance_framework_new', methods: ['GET', 'POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function new(Request $request): Response
    {
        $complianceFramework = new ComplianceFramework();
        // Note: ComplianceFramework is a global entity (ISO 27001, GDPR, etc.) and not tenant-specific

        $form = $this->createForm(ComplianceFrameworkType::class, $complianceFramework);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($complianceFramework);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('compliance.framework.flash.created', [], 'messages'));

            return $this->redirectToRoute('app_compliance_framework_show', ['id' => $complianceFramework->id]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('compliance/framework/new.html.twig', [
            'framework' => $complianceFramework,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/compliance/framework/{id}', name: 'app_compliance_framework_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(ComplianceFramework $complianceFramework): Response
    {
        // Calculate statistics using tenant-specific fulfillment data
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('No tenant assigned to user. Please contact administrator.');
        }

        // For SUPER_ADMIN without tenant, show empty statistics
        if ($tenant instanceof Tenant) {
            $stats = $this->complianceRequirementRepository->getFrameworkStatisticsForTenant($complianceFramework, $tenant);
        } else {
            $stats = ['total' => 0, 'applicable' => 0, 'fulfilled' => 0];
        }

        $totalRequirements = $stats['total'];
        $applicableRequirements = $stats['applicable'];
        $fulfilledRequirements = $stats['fulfilled'];
        $compliancePercentage = $applicableRequirements > 0
            ? round(($fulfilledRequirements / $applicableRequirements) * 100, 2)
            : 0;

        // Get fulfillments for all requirements (for template access)
        $requirementFulfillments = [];
        foreach ($complianceFramework->requirements as $requirement) {
            $fulfillment = $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $requirement);
            $requirementFulfillments[$requirement->getId()] = $fulfillment;
        }

        // Group requirements by category
        $requirementsByCategory = [];
        foreach ($complianceFramework->requirements as $requirement) {
            $category = $requirement->getCategory() ?: 'Uncategorized';
            if (!isset($requirementsByCategory[$category])) {
                $requirementsByCategory[$category] = [];
            }
            $requirementsByCategory[$category][] = $requirement;
        }
        ksort($requirementsByCategory);

        // Priority distribution
        $priorityDistribution = [
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'low' => 0,
        ];
        foreach ($complianceFramework->requirements as $requirement) {
            $priority = $requirement->getPriority();
            if (isset($priorityDistribution[$priority])) {
                $priorityDistribution[$priority]++;
            }
        }

        // TISAX per-tier aggregate — only computed for TISAX frameworks with a known tenant
        $tisaxTierAggregate  = [];
        $schutzbedarfCascade = [];
        if ($tenant instanceof Tenant && str_starts_with((string) $complianceFramework->getCode(), 'TISAX')) {
            $aggregate          = $this->tisaxMaturityAssessmentService->computeAggregate($complianceFramework, $tenant);
            $tisaxTierAggregate = $aggregate['byTier'] ?? [];

            // Schutzbedarf-Cascade: BSI 3.6 Maximumprinzip integration.
            // Count tenant assets with high (CIA >= 4) or very-high (CIA >= 5) protection needs.
            // When present, surface the count of VDA-ISA controls with corresponding addenda
            // so the user knows to consult those addenda in their licensed ENX workbook.
            if ($this->metadataLoader !== null) {
                $assetRepo       = $this->entityManager->getRepository(Asset::class);
                $tenantAssets    = $assetRepo->findBy(['tenant' => $tenant]);
                $highCiaCount    = 0;
                $veryHighCiaCount = 0;
                foreach ($tenantAssets as $asset) {
                    $maxCia = max(
                        (int) ($asset->getConfidentialityValue() ?? 0),
                        (int) ($asset->getIntegrityValue()        ?? 0),
                        (int) ($asset->getAvailabilityValue()     ?? 0),
                    );
                    if ($maxCia >= 5) {
                        $veryHighCiaCount++;
                    } elseif ($maxCia >= 4) {
                        $highCiaCount++;
                    }
                }

                if ($highCiaCount > 0 || $veryHighCiaCount > 0) {
                    $highControlCount    = count($this->metadataLoader->controlIdsWithLevel('high_protection'));
                    $veryHighControlCount = count($this->metadataLoader->controlIdsWithLevel('very_high_protection'));
                    $schutzbedarfCascade = [
                        'high_asset_count'              => $highCiaCount,
                        'very_high_asset_count'         => $veryHighCiaCount,
                        'controls_with_high_addendum'      => $highControlCount,
                        'controls_with_very_high_addendum' => $veryHighControlCount,
                    ];
                }
            }
        }

        return $this->render('compliance/framework/show.html.twig', [
            'framework'              => $complianceFramework,
            'total_requirements'     => $totalRequirements,
            'applicable_requirements' => $applicableRequirements,
            'fulfilled_requirements' => $fulfilledRequirements,
            'compliance_percentage'  => $compliancePercentage,
            'requirement_fulfillments' => $requirementFulfillments,
            'requirements_by_category' => $requirementsByCategory,
            'priority_distribution'  => $priorityDistribution,
            'tisax_tier_aggregate'   => $tisaxTierAggregate,
            'schutzbedarf_cascade'   => $schutzbedarfCascade,
        ]);
    }
    #[Route('/compliance/framework/{id}/edit', name: 'app_compliance_framework_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function edit(Request $request, ComplianceFramework $complianceFramework): Response
    {
        $form = $this->createForm(ComplianceFrameworkType::class, $complianceFramework);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $complianceFramework->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('compliance.framework.flash.updated', [], 'messages'));

            return $this->redirectToRoute('app_compliance_framework_show', ['id' => $complianceFramework->id]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('compliance/framework/edit.html.twig', [
            'framework' => $complianceFramework,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/compliance/framework/{id}/delete', name: 'app_compliance_framework_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function delete(Request $request, ComplianceFramework $complianceFramework): Response
    {
        if ($this->isCsrfTokenValid('delete' . $complianceFramework->id, $request->request->get('_token'))) {
            $frameworkName = $complianceFramework->getName();

            // Check if framework has requirements
            if ($complianceFramework->requirements->count() > 0) {
                $this->addFlash('warning', $this->translator->trans('compliance.framework.flash.has_requirements', [
                    '%name%' => $frameworkName,
                    '%count%' => $complianceFramework->requirements->count(),
                ], 'messages'));

                return $this->redirectToRoute('app_compliance_framework_show', ['id' => $complianceFramework->id]);
            }

            $this->entityManager->remove($complianceFramework);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('compliance.framework.flash.deleted', [
                '%name%' => $frameworkName,
            ], 'messages'));
        }

        return $this->redirectToRoute('app_compliance_framework_index');
    }
    #[Route('/compliance/framework/{id}/toggle', name: 'app_compliance_framework_toggle', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function toggle(Request $request, ComplianceFramework $complianceFramework): Response
    {
        if ($this->isCsrfTokenValid('toggle' . $complianceFramework->id, $request->request->get('_token'))) {
            $complianceFramework->setActive(!$complianceFramework->isActive());
            $complianceFramework->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $status = $complianceFramework->isActive() ? 'activated' : 'deactivated';
            $this->addFlash('success', $this->translator->trans('compliance.framework.flash.' . $status, [
                '%name%' => $complianceFramework->getName(),
            ], 'messages'));
        }

        return $this->redirectToRoute('app_compliance_framework_show', ['id' => $complianceFramework->id]);
    }
    #[Route('/compliance/framework/{id}/duplicate', name: 'app_compliance_framework_duplicate', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
    public function duplicate(Request $request, ComplianceFramework $complianceFramework): Response
    {
        if ($this->isCsrfTokenValid('duplicate' . $complianceFramework->id, $request->request->get('_token'))) {
            $newFramework = new ComplianceFramework();
            // Codes are unique: probe _COPY, _COPY2, … until a free one is found (max length 100)
            $baseCode = (string) $complianceFramework->getCode();
            $frameworkRepo = $this->entityManager->getRepository(ComplianceFramework::class);
            $copyCode = '';
            for ($n = 1; $n <= 1000; $n++) {
                $suffix = $n === 1 ? '_COPY' : '_COPY' . $n;
                $copyCode = mb_substr($baseCode, 0, 100 - strlen($suffix)) . $suffix;
                if ($frameworkRepo->findOneBy(['code' => $copyCode]) === null) {
                    break;
                }
            }
            $newFramework->setCode($copyCode);
            $newFramework->setName($complianceFramework->getName() . ' (Copy)');
            $newFramework->setDescription($complianceFramework->getDescription());
            $newFramework->setVersion($complianceFramework->getVersion());
            $newFramework->setApplicableIndustry($complianceFramework->getApplicableIndustry());
            $newFramework->setRegulatoryBody($complianceFramework->getRegulatoryBody());
            $newFramework->setMandatory($complianceFramework->isMandatory());
            $newFramework->setScopeDescription($complianceFramework->getScopeDescription());
            $newFramework->setActive(false); // Start inactive
            $newFramework->setRequiredModules($complianceFramework->getRequiredModules());

            $this->entityManager->persist($newFramework);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator->trans('compliance.framework.flash.duplicated', [
                '%name%' => $complianceFramework->getName(),
            ], 'messages'));

            return $this->redirectToRoute('app_compliance_framework_edit', ['id' => $newFramework->id]);
        }

        return $this->redirectToRoute('app_compliance_framework_show', ['id' => $complianceFramework->id]);
    }
}
