<?php

declare(strict_types=1);

namespace App\Controller;

use App\Util\ListQuery;
use App\Attribute\RequiresModule;
use App\Service\BulkDeleteService;
use Exception;
use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\TenantOriginStatsTrait;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Entity\Asset;
use App\Enum\AssetStatus;
use App\Form\AssetQuickType;
use App\Form\AssetType;
use App\Repository\AssetDependencyRepository;
use App\Repository\AssetRepository;
use App\Repository\AuditLogRepository;
use App\Repository\BusinessProcessRepository;
use App\Repository\RiskRepository;
use App\Service\AiAgentInventoryService;
use App\Service\AssetDependencyService;
use App\Service\AssetService;
use App\Service\AssetQrCodeService;
use App\Repository\CommentRepository;
use App\Service\InverseCoverageService;
use App\Service\ProtectionRequirementService;
use App\Service\TagFilterService;
use App\Service\TenantContext;
use App\Service\AuditLogger;
use App\Service\Clone\AssetCloner;
use App\Repository\UserRepository;
use App\Controller\Trait\BulkActionTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class AssetController extends AbstractController
{
    use LocalizedFlashTrait;
    use BulkActionTrait;
    use InPageFormTrait;
    use TenantOriginStatsTrait;

    private const int MAX_LABELS_PER_SHEET = 500; // one print run of QR labels, never the whole organisation

    public function __construct(
        private readonly AssetRepository $assetRepository,
        private readonly AssetService $assetService,
        private readonly AssetQrCodeService $assetQrCodeService,
        private readonly AuditLogRepository $auditLogRepository,
        private readonly ProtectionRequirementService $protectionRequirementService,
        private readonly BusinessProcessRepository $businessProcessRepository,
        private readonly RiskRepository $riskRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
        private readonly TenantContext $tenantContext,
        private readonly TagFilterService $tagFilterService,
        private readonly \App\Repository\LocationRepository $locationRepository,
        private readonly ?AssetDependencyService $assetDependencyService = null,
        private readonly ?AiAgentInventoryService $aiAgentInventoryService = null,
        private readonly ?InverseCoverageService $inverseCoverageService = null,
        private readonly ?CommentRepository $commentRepository = null,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly ?UserRepository $userRepository = null,
        private readonly ?AssetDependencyRepository $assetDependencyRepository = null,
        private readonly ?AssetCloner $assetCloner = null,
    ) {
    }

    protected function getFlashDomain(): string
    {
        return 'asset';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }
    #[Route('/asset', name: 'app_asset_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        // Get current tenant
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();

        // Get filter parameters
        $type = $request->query->get('type');
        $classification = $request->query->get('classification');
        $owner = $request->query->get('owner');
        $status = $request->query->get('status');
        $view = $request->query->get('view', 'inherited'); // Default: inherited

        // Cross-tenant + orphan views read past the tenant filter: super admin only, not a tenant admin.
        $isAdmin = $this->isGranted('ROLE_SUPER_ADMIN');
        if (in_array($view, ['orphaned', 'all'], true) && !$isAdmin) {
            $view = 'own';
        }

        // S31: filter, count and page in SQL — the list never loads the organisation's whole asset set.
        $list = ListQuery::of($this->assetRepository->createQueryBuilder('a')->orderBy('a.name', \SortDirection::Ascending))
            ->with('a.ownerUser', 'ou')->with('a.ownerPerson', 'op')->with('a.subType', 'ast'); // shown per row
        if ($tenant) {
            $list->tenants(ListQuery::viewTenants($tenant, $view, fn (): array => $this->assetService->tenantsVisibleTo($tenant)));
            if ($view === 'orphaned') {
                $list->where('a.tenant IS NULL');
            }
            $inheritanceInfo = $this->assetService->getAssetInheritanceInfo($tenant);
            $inheritanceInfo['hasSubsidiaries'] = $tenant->getSubsidiaries()->count() > 0;
            $inheritanceInfo['currentView'] = $view;
            $inheritanceInfo['isAdmin'] = $isAdmin;
        } else {
            $inheritanceInfo = [
                'hasParent' => false,
                'canInherit' => false,
                'governanceModel' => null,
                'hasSubsidiaries' => false,
                'currentView' => 'own',
                'isAdmin' => $isAdmin,
            ];
        }

        // End-of-life assets stay hidden unless asked for via ?status=retired / ?status=disposed.
        if ($status === null || $status === '') {
            $list->notIn('a.status', [AssetStatus::Retired->value, AssetStatus::Disposed->value]);
        }
        if (($site = $request->query->getInt('location')) > 0) { // drill-down from the location map
            $list->in('IDENTITY(a.physicalLocation)', $this->locationRepository->idsInSite($site));
        }
        $list->equals('a.assetType', $type)
            ->equals('a.dataClassification', $classification)
            ->equals('a.status', $status)
            ->in('a.id', $this->tagFilterService->idsWithTagName(Asset::class, $request->query->get('tag'))) // WS-5 ?tag=NIS2
            ->ismsScope($request);
        if (is_string($owner) && $owner !== '') {
            $list->contains(["CONCAT(ou.firstName, ' ', ou.lastName)", 'ou.email', 'op.fullName'], $owner);
        }
        if ($request->query->get('dora_relevant') === '1') { // DORA filter chip
            $list->where('a.isDoraRelevant = true');
        }
        $list->search($request, ['a.name', 'a.description', 'a.assetType']);

        $read = function () use ($list, $request): array {
            return [
                // Summary chips count the list as shown (view + filters applied).
                $list->countWhere('a.confidentialityValue >= 4 OR a.integrityValue >= 4 OR a.availabilityValue >= 4'),
                $list->countWhere("a.dataClassification = 'restricted'"),
                $list->page($request),
            ];
        };
        // Cross-tenant + orphan views are super-admin only (checked above) and read past the tenant filter.
        [$criticalCount, $restrictedCount, $page] = in_array($view, ['orphaned', 'all'], true) && $tenant
            ? $list->acrossTenants($read)
            : $read();

        $typeStats = $tenant ? $this->assetRepository->countByType($tenant) : [];

        // Risk count per row, one GROUP BY for the page (was three queries per row).
        $assetRecommendations = [];
        foreach ($this->riskRepository->countByAssetIds(array_map(static fn (Asset $a): ?int => $a->getId(), $page->items)) as $assetId => $count) {
            $assetRecommendations[$assetId] = ['risk_count' => $count];
        }

        return $this->render('asset/index.html.twig', [
            'page' => $page,
            'typeStats' => $typeStats,
            'recommendations' => $assetRecommendations,
            'inheritanceInfo' => $inheritanceInfo,
            'currentTenant' => $tenant,
            'critical_count' => $criticalCount,
            'restricted_count' => $restrictedCount,
        ]);
    }
    #[Route('/asset/new', name: 'app_asset_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request): Response
    {
        $asset = new Asset();
        $asset->setTenant($this->tenantContext->getCurrentTenant());

        $form = $this->createForm(AssetType::class, $asset);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($asset);
            $this->entityManager->flush();

            // Auto-progression fires via FieldCompletionAutoTransition Doctrine listener
            // (postUpdate event) — no explicit service call required.

            $this->flashSuccess('asset.success.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->assetStreamSave($asset, isNew: true);
            }
            return $this->redirectToRoute('app_asset_show', ['id' => $asset->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('asset/_form_modal.html.twig', [
                'asset' => $asset,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('asset/new.html.twig', [
            'asset' => $asset,
            'form' => $form,
        ], new Response(status: $status));
    }
    #[Route('/asset/new/quick', name: 'app_asset_new_quick', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function newQuick(Request $request): Response
    {
        $asset = new Asset();
        $asset->setTenant($this->tenantContext->getCurrentTenant());

        $form = $this->createForm(AssetQuickType::class, $asset);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($asset);
            $this->entityManager->flush();

            // Auto-progression fires via FieldCompletionAutoTransition Doctrine listener
            // (postUpdate event) — no explicit service call required.

            $this->flashSuccess('asset.success.created');
            return $this->redirectToRoute('app_asset_show', ['id' => $asset->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('asset/new_quick.html.twig', [
            'asset' => $asset,
            'form' => $form,
        ], new Response(status: $status));
    }
    /**
     * Dependency-check endpoint for the Aurora bulk-delete-confirmation modal.
     * Warns if an Asset has associated Risks or Incidents that reference it.
     */
    // @csrf-exempt: read-only dependency check for the bulk-delete confirmation modal
    #[Route('/asset/bulk-delete-check', name: 'app_asset_bulk_delete_check', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkDeleteCheck(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true) ?? [];
        $ids = array_filter((array) ($data['ids'] ?? []), 'is_int');
        if ($ids === []) {
            return new JsonResponse(['dependencies' => [], 'checked_count' => 0]);
        }

        $user = $this->security->getUser();
        $tenant = $user?->getTenant();
        $assets = $this->assetRepository->findBy(['id' => $ids, 'tenant' => $tenant]); // @bounded-load: ids capped at 500 (BulkIdsLimitSubscriber)

        return $this->checkBulkDependencies($assets, 'getName', [
            fn (Asset $asset): ?array => ($c = $asset->getRisks()->count()) > 0
                ? ['message' => $this->translator->trans('bulk_delete.dependency.risks', ['%count%' => $c], 'bulk_delete'), 'icon' => 'shield-exclamation']
                : null,
            fn (Asset $asset): ?array => ($c = $asset->getIncidents()->count()) > 0
                ? ['message' => $this->translator->trans('bulk_delete.dependency.incidents', ['%count%' => $c], 'bulk_delete'), 'icon' => 'exclamation-triangle']
                : null,
            fn (Asset $asset): ?array => ($c = $asset->getProtectingControls()->count()) > 0
                ? ['message' => $this->translator->trans('bulk_delete.dependency.controls', ['%count%' => $c], 'bulk_delete'), 'icon' => 'control']
                : null,
        ]);
    }

    #[Route('/asset/bulk-delete', name: 'app_asset_bulk_delete', methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function bulkDelete(Request $request, BulkDeleteService $bulkDeleteService): JsonResponse
    {
        return $this->handleBulkDelete(
            $request,
            $bulkDeleteService,
            'Asset',
            $this->security->getUser(),
            fn (int $id): ?object => $this->assetRepository->find($id),
            voterAttribute: 'delete',
        );
    }
    #[Route('/asset/{id}', name: 'app_asset_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(Request $request, Asset $asset): Response
    {
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();

        // In-drawer → condensed read-only detail; direct URL → full page (fallback).
        // canEdit gating mirrors the full page: inherited assets are not editable.
        if ($this->isTurboFrameRequest($request)) {
            $canEdit = $tenant ? $this->assetService->canEditAsset($asset, $tenant) : true;

            return $this->render('asset/_detail_modal.html.twig', [
                'asset' => $asset,
                'canEdit' => $canEdit,
            ]);
        }

        $analysis = $this->protectionRequirementService->getCompleteProtectionRequirementAnalysis($asset);
        $processes = $this->businessProcessRepository->findByAsset($asset->getId());

        // Get audit log history for this asset (last 10 entries)
        $auditLogs = $this->auditLogRepository->findByEntity('Asset', $asset->getId());
        $recentAuditLogs = array_slice($auditLogs, 0, 10);

        // Check if asset is inherited and can be edited (only if user has tenant)
        if ($tenant) {
            $isInherited = $this->assetService->isInheritedAsset($asset, $tenant);
            $canEdit = $this->assetService->canEditAsset($asset, $tenant);
        } else {
            $isInherited = false;
            $canEdit = true;
        }

        $inheritedProtection = $this->assetDependencyService?->calculateInheritedProtectionNeed($asset);

        // DORA RoI RT_05: enriched dependency edges (dependencyType +
        // criticalityImpact). Keyed by upstream-asset id so the show
        // template can decorate the legacy adjacency-list entries.
        $assetDependencyEdges = [];
        if ($this->assetDependencyRepository !== null) {
            foreach ($this->assetDependencyRepository->findOutgoingFor($asset) as $edge) {
                $targetId = $edge->getTargetAsset()?->getId();
                if ($targetId !== null) {
                    $assetDependencyEdges[$targetId] = $edge;
                }
            }
        }

        // Hochrisiko-AI-Agents: verknüpfte DPIAs für Audit-Sicht (Soft-Failure: null = Modul/Schema fehlt)
        $linkedDpias = ($asset->isAiAgent() && $this->aiAgentInventoryService !== null)
            ? $this->aiAgentInventoryService->findLinkedDpias($asset)
            : null;

        // Inverse-Coverage Impact-Analyse
        $impactCoverage = $this->inverseCoverageService?->forAsset($asset) ?? ['total' => 0, 'frameworks' => []];

        // V4 LB-4: Comment-Thread adoption — load thread for this Asset.
        $comments = [];
        $tenantCtx = $this->tenantContext->getCurrentTenant();
        if ($this->commentRepository !== null && $tenantCtx !== null && $asset->getId() !== null) {
            $comments = $this->commentRepository->findThread($tenantCtx, 'Asset', $asset->getId());
        }

        return $this->render('asset/show.html.twig', [
            'asset' => $asset,
            'analysis' => $analysis,
            'processes' => $processes,
            'auditLogs' => $recentAuditLogs,
            'totalAuditLogs' => count($auditLogs),
            'isInherited' => $isInherited,
            'canEdit' => $canEdit,
            'currentTenant' => $tenant,
            'inheritedProtection' => $inheritedProtection,
            'assetDependencyEdges' => $assetDependencyEdges,
            'linkedDpias' => $linkedDpias,
            'impact_coverage' => $impactCoverage,
            'comments' => $comments,
        ]);
    }
    /**
     * Clone an Asset. Open to ROLE_USER. Keeps
     * configuration (type/sub-type/location/CIA/AI metadata), resets
     * lifecycle to active, omits M2M cascades (risks/incidents/controls).
     */
    #[Route('/asset/{id}/clone', name: 'app_asset_clone', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function clone(Request $request, Asset $asset): Response
    {
        if (!$this->isCsrfTokenValid('clone_asset_' . $asset->getId(), (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }
        if ($this->assetCloner === null) {
            throw $this->createNotFoundException('Asset clone service is not available.');
        }

        $clone = $this->assetCloner->clone(
            $asset,
            null,
            trim((string) $request->request->get('title_override', '')) ?: null,
        );
        $this->entityManager->flush();

        $this->auditLogger?->logCreate(
            entityType: 'Asset',
            entityId: $clone->getId(),
            newValues: ['cloned_from_id' => $asset->getId(), 'name' => $clone->getName()],
            description: 'Cloned from Asset #' . $asset->getId(),
        );

        $this->addFlash('success', $this->translator->trans('asset.clone.success', [], 'asset'));
        return $this->redirectToRoute('app_asset_edit', ['id' => $clone->getId()]);
    }

    #[Route('/asset/{id}/edit', name: 'app_asset_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, Asset $asset): Response
    {
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();

        // Check if asset can be edited (not inherited) - only if user has tenant
        if ($tenant && !$this->assetService->canEditAsset($asset, $tenant)) {
            $this->addFlash('error', $this->translator->trans('corporate.inheritance.cannot_edit_inherited', [], 'messages'));
            return $this->redirectToRoute('app_asset_show', ['id' => $asset->getId()]);
        }

        $form = $this->createForm(AssetType::class, $asset);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            // Auto-progression fires via FieldCompletionAutoTransition Doctrine listener
            // (postUpdate event) — no explicit service call required.

            $this->flashSuccess('asset.success.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->assetStreamSave($asset, isNew: false);
            }
            return $this->redirectToRoute('app_asset_show', ['id' => $asset->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('asset/_form_modal.html.twig', [
                'asset' => $asset,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('asset/edit.html.twig', [
            'asset' => $asset,
            'form' => $form,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal Asset save (row replace/append). */
    private function assetStreamSave(Asset $asset, bool $isNew): Response
    {
        return $this->render('asset/_stream_save.html.twig', [
            'asset' => $asset,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }
    #[Route('/asset/{id}/delete', name: 'app_asset_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, int $id, \App\Lifecycle\DeletionPolicy $deletionPolicy): Response
    {
        // Bypass the tenant filter so inherited-from-parent-tenant assets are
        // also visible to this action; the inheritance check below decides
        // whether to allow or block the deletion.
        $filters = $this->entityManager->getFilters();
        $tenantFilterEnabled = $filters->isEnabled('tenant_filter');
        if ($tenantFilterEnabled) {
            $filters->suspend('tenant_filter');
        }
        try {
            $asset = $this->assetRepository->find($id);
        } finally {
            if ($tenantFilterEnabled) {
                $filters->restore('tenant_filter');
            }
        }

        if (!$asset instanceof Asset) {
            throw $this->createNotFoundException('Asset not found');
        }

        $tenant = $this->security->getUser()?->getTenant();
        // Inherited assets are not deleted here (only if user has tenant)
        if ($tenant && !$this->assetService->canEditAsset($asset, $tenant)) {
            $this->addFlash('error', $this->translator->trans('corporate.inheritance.cannot_delete_inherited', [], 'messages'));
            return $this->redirectToRoute('app_asset_index');
        }

        if (($refusal = $deletionPolicy->refusal($asset)) !== null) { // retire → dispose (4 eyes), then kept
            $this->addFlash('warning', $this->translator->trans($refusal->translationKey, $refusal->parameters, 'lifecycle'));
        } elseif ($this->isCsrfTokenValid('delete'.$asset->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($asset);
            $this->entityManager->flush();

            $this->flashSuccess('asset.success.deleted');
        }

        return $this->redirectToRoute('app_asset_index');
    }
    #[Route('/asset/{id}/bcm-insights', name: 'app_asset_bcm_insights', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    #[RequiresModule('bcm')]
    public function bcmInsights(int $id): Response
    {
        $user = $this->security->getUser();
        $tenant = $user?->getTenant();

        $asset = $this->assetRepository->find($id);

        if (!$asset) {
            throw $this->createNotFoundException('Asset not found');
        }

        $analysis = $this->protectionRequirementService->getCompleteProtectionRequirementAnalysis($asset);
        $processes = $this->businessProcessRepository->findByAsset($id);

        // Check if asset is inherited (only if user has tenant)
        if ($tenant) {
            $isInherited = $this->assetService->isInheritedAsset($asset, $tenant);
            $canEdit = $this->assetService->canEditAsset($asset, $tenant);
        } else {
            $isInherited = false;
            $canEdit = true;
        }

        return $this->render('asset/bcm_insights.html.twig', [
            'asset' => $asset,
            'analysis' => $analysis,
            'processes' => $processes,
            'isInherited' => $isInherited,
            'canEdit' => $canEdit,
            'currentTenant' => $tenant,
        ]);
    }

    /**
     * Print a single asset label with QR code
     */
    #[Route('/asset/{id}/qr-label', name: 'app_asset_qr_label', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function printQrLabel(Asset $asset, Request $request): Response
    {
        $locale = $request->getLocale();
        $labelData = $this->assetQrCodeService->generateLabelData($asset, $locale);

        return $this->render('asset/qr_label.html.twig', [
            'label' => $labelData,
            'printDate' => new \DateTimeImmutable(),
        ]);
    }

    /**
     * Print multiple asset labels on a sheet (A4 format)
     */
    #[Route('/asset/qr-labels', name: 'app_asset_qr_labels_bulk', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function printQrLabelsBulk(Request $request): Response
    {
        $ids = (array) $request->query->all('ids');
        $locale = $request->getLocale();

        // W12: the organisation is named in the query (not left to the tenant filter alone); none = nothing to print.
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            $assets = [];
        } elseif ($ids === []) {
            $assets = $this->assetRepository->findBy(
                ['tenant' => $tenant, 'status' => AssetStatus::Active->value],
                ['name' => 'ASC'],
                self::MAX_LABELS_PER_SHEET,
            );
        } else {
            $ids = array_slice(array_values(array_filter(array_map('intval', $ids))), 0, self::MAX_LABELS_PER_SHEET);
            $assets = $this->assetRepository->findBy(['id' => $ids, 'tenant' => $tenant]); // @bounded-load: ids capped at 500 (BulkIdsLimitSubscriber)
        }

        $labels = $this->assetQrCodeService->generateBulkLabelData($assets, $locale);

        return $this->render('asset/qr_labels_sheet.html.twig', [
            'labels' => $labels,
            'printDate' => new \DateTimeImmutable(),
            'assetsPerPage' => 10, // 2 columns x 5 rows
        ]);
    }

    /**
     * Bulk CSV export of selected assets.
     * ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/asset/bulk-export', name: 'app_asset_bulk_export', methods: ['POST']), RequiresModule('assets')]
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

        /** @var \App\Entity\User|null $user */
        $user   = $this->security->getUser();

        $assets = [];
        foreach ($ids as $rawId) {
            $asset = $this->assetRepository->find((int) $rawId);
            if ($asset === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($asset, $this->tenantContext)) {
                continue;
            }
            $assets[] = $asset;
        }

        if ($assets === []) {
            return $this->json(['error' => 'No exportable assets'], 404);
        }

        $headers = ['ID', 'Name', 'Type', 'Status', 'Owner', 'Location', 'Data Classification'];

        return $this->streamCsvExport(
            $assets,
            $headers,
            static function (Asset $a): array {
                return [
                    (string) $a->getId(),
                    (string) $a->getName(),
                    (string) $a->getAssetType(),
                    (string) $a->getStatus(),
                    (string) ($a->getEffectiveOwner() ?? ''),
                    (string) ($a->getEffectiveLocation() ?? $a->getLocation() ?? ''),
                    (string) $a->getDataClassification(),
                ];
            },
            'assets-export',
            'Asset',
            $this->auditLogger,
        );
    }

    /**
     * Bulk assign selected assets to a user (sets ownerUser).
     * ISO 27001 Cl. 7.5.3 — audit-logged via BulkActionTrait.
     */
    #[Route('/asset/bulk-assign', name: 'app_asset_bulk_assign', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkAssign(Request $request): Response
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

        /** @var \App\Entity\User|null $user */
        $user   = $this->security->getUser();

        $assignee = $this->userRepository?->find($assignId);
        if (!$assignee instanceof \App\Entity\User) {
            return $this->json(['error' => 'Assignee not found'], 404);
        }
        if (!$this->isInBulkContextScope($assignee, $this->tenantContext)) {
            return $this->json(['error' => 'Assignee tenant mismatch'], 403);
        }

        $assets = [];
        foreach ($ids as $rawId) {
            $asset = $this->assetRepository->find((int) $rawId);
            if ($asset === null) {
                continue;
            }
            if (!$this->isInBulkContextScope($asset, $this->tenantContext)) {
                continue;
            }
            $assets[] = $asset;
        }

        $result = $this->applyBulkAssign(
            $assets,
            static function (Asset $a, \App\Entity\User $u): void {
                $a->setOwnerUser($u);
            },
            $assignee,
            'Asset',
            $this->auditLogger,
        );

        if ($result['changed'] > 0) {
            $this->entityManager->flush();
        }

        return $this->json($result);
    }
}
