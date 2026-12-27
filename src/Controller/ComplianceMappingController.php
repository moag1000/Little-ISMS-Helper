<?php

declare(strict_types=1);

namespace App\Controller;

use DateTimeImmutable;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Entity\User;
use App\Form\ComplianceMappingType;
use App\Lifecycle\LifecycleService;
use App\Attribute\RequiresModule;
use App\Service\Bsi\KompendiumGsppCoverage;
use App\Service\MappingLibraryLoader;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\ComplianceMappingRepository;
use App\Repository\ComplianceRequirementRepository;
use App\Service\AuditLogger;
use App\Service\ComplianceMappingService;
use App\Service\Compliance\MappingAccessGuard;
use App\Service\Compliance\MappingStatistics;
use App\Service\TenantContext;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\Security\Voter\GlobalCatalogueVoter;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\Registry;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
#[RequiresModule('compliance')]
class ComplianceMappingController extends AbstractController
{
    private const string LIFECYCLE = 'compliance_mapping_lifecycle';

    /**
     * Bulk moves allowed by the 5-transition matrix:
     * current state → [target state → transition].
     *
     * @var array<string, array<string, string>>
     */
    private const array BULK_STATUS_MATRIX = [
        'draft'      => ['review' => 'submit_for_review'],
        'review'     => ['approved' => 'approve', 'draft' => 'request_changes'],
        'approved'   => ['published' => 'publish'],
        'published'  => ['deprecated' => 'deprecate'],
        'deprecated' => ['published' => 'restore'],
    ];

    public function __construct(
        private readonly ComplianceMappingRepository $complianceMappingRepository,
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ComplianceMappingService $complianceMappingService,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
        private readonly LifecycleService $lifecycleService,
        private readonly Registry $workflowRegistry,
        private readonly MappingAccessGuard $accessGuard,
        private readonly MappingStatistics $statistics,
        private readonly \App\Repository\ComplianceRequirementFulfillmentRepository $fulfillmentRepository,
        private readonly ?ComplianceFrameworkRepository $frameworkRepository = null,
        private readonly ?TranslatorInterface $translator = null,
        private readonly ?AuditLogger $auditLogger = null,
        private readonly ?KompendiumGsppCoverage $gsppCoverage = null,
        private readonly ?MappingLibraryLoader $mappingLibraryLoader = null,
    ) {
    }

    /**
     * Mapping-Hub (Landing-Page).
     *
     * Junior-Consultant-Walkthrough: Wer zum ersten Mal auf /compliance/mapping
     * landet, sieht eine Tabelle mit tausenden Einträgen — keine Orientierung.
     * Der Hub bietet fünf Einstiege (Wizard, Seeds, Quality, Transitive,
     * Liste) plus KPI-Strip + 9001-Brücke + Last-5, and the reach of the
     * Kompendium → Grundschutz++ mapping once both BSI catalogues are loaded.
     */
    #[Route('/compliance/mapping/hub', name: 'app_compliance_mapping_hub', methods: ['GET'])]
    public function hub(): Response
    {
        $stats = $this->statistics->getMappingStatistics();
        $unreviewed = count($this->accessGuard->filterVisible($this->complianceMappingRepository->findMappingsRequiringReview()));
        $frameworkCount = $this->frameworkRepository !== null
            ? $this->frameworkRepository->count(['active' => true])
            : 0;

        $tenant = $this->tenantContext->getCurrentTenant();
        $recent = $tenant !== null
            ? $this->complianceMappingRepository->findRecentForTenant($tenant, 5)
            : [];

        return $this->render('compliance/mapping/hub.html.twig', [
            'stats' => $stats,
            'unreviewed_count' => $unreviewed,
            'framework_count' => $frameworkCount,
            'recent' => $recent,
            'gspp_coverage' => $this->gsppCoverage?->summary(),
            'gspp_pending' => $this->gsppCoverage?->pendingSupplementPairs() ?? 0,
        ]);
    }

    /**
     * Adds the pairs of the shipped Kompendium → Grundschutz++ supplement the
     * database does not hold yet. Existing pairs keep their review state; the
     * new ones enter the inheritance queue as proposals.
     */
    #[Route('/compliance/mapping/gspp-supplement', name: 'app_compliance_mapping_gspp_supplement', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    #[RequiresModule('bsi_grundschutz')]
    #[IsCsrfTokenValid('gspp_supplement')]
    public function importGsppSupplement(): Response
    {
        if ($this->mappingLibraryLoader === null || $this->gsppCoverage?->summary() === null) {
            return $this->redirectToRoute('app_compliance_mapping_hub');
        }
        $result = $this->mappingLibraryLoader->load(KompendiumGsppCoverage::SUPPLEMENT_FIXTURE, onlyNew: true);
        $this->auditLogger?->logCustom(
            'compliance.mapping_library.imported',
            'ComplianceMapping',
            null,
            null,
            ['fixture' => basename(KompendiumGsppCoverage::SUPPLEMENT_FIXTURE), 'imported' => $result['imported']],
            sprintf('Added %d Kompendium → Grundschutz++ supplement pairs', $result['imported']),
        );
        $this->addFlash($result['success'] ? 'success' : 'error', $this->translator?->trans(
            $result['success'] ? 'compliance.mapping.hub.gspp.update_done' : 'compliance.mapping.hub.gspp.update_failed',
            ['%count%' => $result['imported'], '%errors%' => implode('; ', $result['errors'])],
            'compliance',
        ) ?? '');

        return $this->redirect($this->generateUrl('app_compliance_mapping_hub') . '#gspp-transfer');
    }

    #[Route('/compliance/mapping', name: 'app_compliance_mapping_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $requirementId = $request->query->get('requirement');

        // Visible = shared + own uploads (MappingAccessGuard::scopeQuery, the same rule as visibleMappings()).
        $qb = $this->accessGuard->scopeQuery($this->complianceMappingRepository->createQueryBuilder('cm'));
        if ($requirementId) {
            $requirement = $this->complianceRequirementRepository->find($requirementId);
            $qb->orderBy('cm.mappingPercentage', \SortDirection::Descending);
            if ($this->accessGuard->isRequirementUsable($requirement)) {
                $qb->andWhere('cm.sourceRequirement = :requirement')->setParameter('requirement', $requirement);
            } else {
                $qb->andWhere('1 = 0');
            }
        } else {
            $qb->orderBy('cm.updatedAt', \SortDirection::Descending)->addOrderBy('cm.id', \SortDirection::Descending);
        }
        $list = ListQuery::of($qb)
            ->with('cm.sourceRequirement', 'sr')
            ->with('cm.targetRequirement', 'tr')
            ->with('sr.framework', 'sf')
            ->with('tr.framework', 'tf');

        // Facet filters (GET, server-side): options come from the unfiltered set.
        $facets = [
            'source_fw' => 'sf.code',
            'target_fw' => 'tf.code',
            'type' => 'cm.mappingType',
            'confidence' => 'cm.confidence',
            'status' => 'cm.reviewStatus',
        ];
        $options = [];
        foreach ($facets as $key => $field) {
            $options[$key] = $list->distinct($field);
        }
        foreach ($facets as $key => $field) {
            $list->equals($field, (string) $request->query->get($key, ''));
        }
        $list->search($request, ['sf.code', 'sr.requirementId', 'tf.code', 'tr.requirementId']);

        return $this->render('compliance/mapping/index.html.twig', [
            'page' => $list->page($request),
            'facet_options' => $options,
            'selected_requirement' => $requirementId,
        ]);
    }

    /**
     * Mapping-Wizard (Junior-tauglich).
     *
     * 4-Schritt-Flow, server-side gerendert, JS-client-side filtert:
     *   1. Framework-Paar wählen (aktive Frameworks als Dropdown)
     *   2. Requirement-Paar (Dropdowns filtern auf Schritt-1-Auswahl)
     *   3. Mapping-Type (füllt Prozent + Confidence automatisch vor)
     *   4. Rationale + bidirectional
     *
     * Nicht-Wizard-Flow (`new`) bleibt als Fallback für Power-User.
     */
    #[Route('/compliance/mapping/wizard', name: 'app_compliance_mapping_wizard', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function wizard(Request $request): Response
    {
        if ($this->frameworkRepository === null) {
            return $this->redirectToRoute('app_compliance_mapping_new');
        }

        if ($request->isMethod('POST')) {
            $token = (string) $request->request->get('_token');
            if (!$this->isCsrfTokenValid('mapping_wizard', $token)) {
                throw $this->createAccessDeniedException('Invalid CSRF token.');
            }

            $sourceId = (int) $request->request->get('source_requirement_id');
            $targetId = (int) $request->request->get('target_requirement_id');
            $type = (string) $request->request->get('mapping_type');
            $percentage = (int) $request->request->get('mapping_percentage');
            $confidence = (string) $request->request->get('confidence');
            $rationale = trim((string) $request->request->get('rationale', ''));
            $bidirectional = (bool) $request->request->get('bidirectional', false);

            $errors = [];
            $source = $sourceId > 0 ? $this->complianceRequirementRepository->find($sourceId) : null;
            $target = $targetId > 0 ? $this->complianceRequirementRepository->find($targetId) : null;
            if (!$this->accessGuard->isRequirementUsable($source)) {
                $source = null;
                $errors[] = 'mapping.wizard.error.source_required';
            }
            if (!$this->accessGuard->isRequirementUsable($target)) {
                $target = null;
                $errors[] = 'mapping.wizard.error.target_required';
            }
            if ($source instanceof ComplianceRequirement
                && $target instanceof ComplianceRequirement
                && $source->getId() === $target->getId()
            ) {
                $errors[] = 'mapping.wizard.error.same_requirement';
            }
            if (!in_array($type, ['weak', 'partial', 'full', 'exceeds'], true)) {
                $errors[] = 'mapping.wizard.error.type_invalid';
            }
            $percentage = max(0, min(150, $percentage));
            if (!in_array($confidence, ['low', 'medium', 'high'], true)) {
                $confidence = 'medium';
            }

            // PHPStan narrows $source/$target to ComplianceRequirement after the instanceof
            // guards above; $errors === [] is the only additional guard needed here.
            if ($errors === []) {
                $mapping = new ComplianceMapping();
                $mapping->setSourceRequirement($source);
                $mapping->setTargetRequirement($target);
                $mapping->setMappingType($type);
                $mapping->setMappingPercentage($percentage);
                $mapping->setConfidence($confidence);
                $mapping->setBidirectional($bidirectional);
                if ($rationale !== '') {
                    $mapping->setMappingRationale($rationale);
                }
                $mapping->setVerifiedBy('mapping_wizard');
                $mapping->setVerificationDate(new DateTimeImmutable());

                $this->entityManager->persist($mapping);
                $this->entityManager->flush();

                $this->addFlash('success', $this->translator !== null
                    ? $this->translator->trans('compliance.mapping.wizard.flash.created', [], 'compliance')
                    : 'Mapping created via wizard.');

                return $this->redirectToRoute('app_compliance_mapping_show', ['id' => $mapping->getId()]);
            }

            foreach ($errors as $err) {
                $this->addFlash('danger', $this->translator !== null
                    ? $this->translator->trans('compliance.' . $err, [], 'compliance')
                    : $err);
            }
        }

        $frameworks = $this->frameworkRepository->findBy(['active' => true], ['code' => 'ASC']);
        $frameworksById = [];
        $requirementsByFramework = [];
        foreach ($frameworks as $fw) {
            $id = $fw->getId();
            if ($id === null) {
                continue;
            }
            $frameworksById[$id] = [
                'id' => $id,
                'code' => $fw->getCode(),
                'name' => $fw->getName(),
            ];
            $requirementsByFramework[$id] = [];
        }

        // Client-side filtered picker: every requirement of the active frameworks, own uploads + global rows,
        // selected as scalars (no entity hydration).
        $rows = $this->complianceRequirementRepository->createQueryBuilder('r')
            ->select('r.id AS id', 'IDENTITY(r.framework) AS fwId', 'r.requirementId AS code', 'r.title AS title')
            ->where('r.framework IN (:fws)')
            ->setParameter('fws', array_keys($frameworksById) ?: [0])
            ->orderBy('r.id');
        if (!$this->accessGuard->canSeeAll()) {
            $rows->andWhere('r.uploadTenant IS NULL OR r.uploadTenant = :tenant')
                ->setParameter('tenant', $this->tenantContext->getCurrentTenant());
        }
        foreach ($rows->getQuery()->getResult() as $row) {
            $requirementsByFramework[(int) $row['fwId']][] = [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'title' => (string) $row['title'],
            ];
        }

        return $this->render('compliance/mapping/wizard.html.twig', [
            'frameworks' => array_values($frameworksById),
            'requirements_by_framework' => $requirementsByFramework,
        ]);
    }

    #[Route('/compliance/mapping/new', name: 'app_compliance_mapping_new', methods: ['GET', 'POST'])]
    // Global catalogue data: same level as ComplianceMappingAdminController.
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        $complianceMapping = new ComplianceMapping();

        // Pre-select source requirement if provided
        $sourceId = $request->query->get('source');
        if ($sourceId) {
            $source = $this->complianceRequirementRepository->find($sourceId);
            if ($this->accessGuard->isRequirementUsable($source)) {
                $complianceMapping->setSourceRequirement($source);
            }
        }

        $form = $this->createForm(ComplianceMappingType::class, $complianceMapping);
        $form->handleRequest($request);

        // A mapping between two shared catalogue requirements belongs to nobody: only the super admin
        // writes it. Say so on the form, with the typed values kept, instead of a 403 at the flush (#1653).
        if ($form->isSubmitted() && $form->isValid()
            && $complianceMapping->getOwnerTenant() === null
            && !$this->isGranted(GlobalCatalogueVoter::WRITE, $complianceMapping)) {
            $form->addError(new FormError($this->translator?->trans('compliance.mapping.error.shared_catalogue', [], 'compliance') ?? 'compliance.mapping.error.shared_catalogue'));
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($complianceMapping);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator?->trans('compliance.mapping.success.created', [], 'compliance') ?? 'compliance.mapping.success.created');

            return $this->redirectToRoute('app_compliance_mapping_show', [
                'id' => $complianceMapping->getId()
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('compliance/mapping/new.html.twig', [
            'mapping' => $complianceMapping,
            'form' => $form,
            'shared_catalogue_hint' => !$this->isGranted(GlobalCatalogueVoter::WRITE),
        ], new Response(status: $status));
    }

    #[Route('/compliance/mapping/{id}', name: 'app_compliance_mapping_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(ComplianceMapping $complianceMapping): Response
    {
        $this->accessGuard->assertVisible($complianceMapping);
        // Calculate transitive fulfillment
        $tenant = $this->tenantContext->getCurrentTenant();
        $source = $complianceMapping->getSourceRequirement();
        $transitiveFulfillment = $tenant !== null && $source !== null
            ? round($this->fulfillmentRepository->percentageFor($tenant, $source) * $complianceMapping->getMappingPercentage() / 100, 2)
            : 0.0;

        return $this->render('compliance/mapping/show.html.twig', [
            'mapping' => $complianceMapping,
            'transitive_fulfillment' => $transitiveFulfillment,
        ]);
    }

    #[Route('/compliance/mapping/{id}/edit', name: 'app_compliance_mapping_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    // Global catalogue data: same level as ComplianceMappingAdminController.
    #[IsGranted('ROLE_MANAGER')]
    public function edit(Request $request, ComplianceMapping $complianceMapping): Response
    {
        $this->accessGuard->assertVisible($complianceMapping);
        $form = $this->createForm(ComplianceMappingType::class, $complianceMapping);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $complianceMapping->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator?->trans('compliance.mapping.success.updated', [], 'compliance') ?? 'compliance.mapping.success.updated');

            return $this->redirectToRoute('app_compliance_mapping_show', [
                'id' => $complianceMapping->getId()
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('compliance/mapping/edit.html.twig', [
            'mapping' => $complianceMapping,
            'form' => $form,
            'shared_catalogue_hint' => !$this->isGranted(GlobalCatalogueVoter::WRITE),
        ], new Response(status: $status));
    }

    #[Route('/compliance/mapping/{id}', name: 'app_compliance_mapping_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, ComplianceMapping $complianceMapping): Response
    {
        $this->accessGuard->assertVisible($complianceMapping);
        if ($this->isCsrfTokenValid('delete'.$complianceMapping->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($complianceMapping);
            $this->entityManager->flush();

            $this->addFlash('success', $this->translator?->trans('compliance.mapping.success.deleted', [], 'compliance') ?? 'compliance.mapping.success.deleted');
        }

        return $this->redirectToRoute('app_compliance_mapping_index');
    }

    /**
     * Bulk lifecycle-state change for selected mapping IDs.
     *
     * Accepts a JSON body: { "ids": [1,2,3], "newStatus": "approved", "_token": "..." }
     * Returns JSON: { "ok": true, "changed": N, "rejected": [{id, reason}] }
     *
     * Every move goes through compliance_mapping_lifecycle and only along the
     * 5-transition matrix (BULK_STATUS_MATRIX); any other current→target pair
     * is rejected as `transition_not_allowed`. Mappings are global (shared by
     * all tenants), so the roles come from the static workflow YAML — never
     * from per-tenant lifecycle overrides: ROLE_MANAGER for draft/review,
     * ROLE_ADMIN for approved/published/deprecated.
     * ISO 27001 Cl. 7.5.3 — audit log via AuditLogger::logBulk (1 batch + N per-entity entries)
     * plus the lifecycle status_change row per mapping.
     */
    #[Route('/compliance/mapping/bulk-status-change', name: 'app_compliance_mapping_bulk_status_change', methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function bulkStatusChange(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $ids = $data['ids'] ?? [];
        $newStatus = (string) ($data['newStatus'] ?? '');
        $csrfToken = (string) ($data['_token'] ?? '');

        if (!$this->isCsrfTokenValid('bulk_action', $csrfToken)) {
            return $this->json(['error' => 'Invalid CSRF token'], 403);
        }

        if (empty($ids) || !is_array($ids)) {
            return $this->json(['error' => $this->translator?->trans('compliance.mapping.bulk.no_ids', [], 'compliance') ?? 'No items selected'], 400);
        }

        $targets = array_merge(...array_values(array_map('array_keys', self::BULK_STATUS_MATRIX)));
        if (!in_array($newStatus, $targets, true)) {
            return $this->json(['error' => $this->translator?->trans('compliance.mapping.bulk.invalid_status', [], 'compliance') ?? 'Invalid target status'], 400);
        }

        $user = $this->getUser();
        $lifecycleUser = $user instanceof User ? $user : null;
        $changed = 0;
        $rejected = [];
        $perEntityData = [];

        foreach ($ids as $rawId) {
            $id = (int) $rawId;
            $mapping = $this->complianceMappingRepository->find($id);

            if (!$mapping instanceof ComplianceMapping || !$this->accessGuard->isVisible($mapping)) {
                $rejected[] = ['id' => $id, 'reason' => 'not_found'];
                continue;
            }

            $oldState = $mapping->getLifecycleState();
            $transition = self::BULK_STATUS_MATRIX[$oldState][$newStatus] ?? null;
            if ($transition === null) {
                $rejected[] = ['id' => $id, 'reason' => 'transition_not_allowed'];
                continue;
            }
            if (!$this->mayApplyGlobalTransition($mapping, $transition)) {
                $rejected[] = ['id' => $id, 'reason' => 'forbidden'];
                continue;
            }

            $oldReviewStatus = $mapping->getReviewStatus();
            $mapping->setUpdatedAt(new DateTimeImmutable());
            // Mirror reviewStatus for interoperability with the existing review-queue feature
            if ($newStatus === 'approved') {
                $mapping->setReviewStatus('approved');
            } elseif ($newStatus === 'review') {
                $mapping->setReviewStatus('in_review');
            } elseif ($newStatus === 'draft') {
                $mapping->setReviewStatus('unreviewed');
            }

            try {
                // Flushes the transition together with the mirrored fields.
                $this->lifecycleService->transition($mapping, self::LIFECYCLE, $transition, $lifecycleUser);
            } catch (\Throwable $e) {
                $this->entityManager->refresh($mapping);
                $rejected[] = ['id' => $id, 'reason' => substr($e->getMessage(), 0, 200)];
                continue;
            }

            $perEntityData[] = [
                'entity_id' => $id,
                'action'    => 'update',
                'old_values' => ['lifecycleState' => $oldState, 'reviewStatus' => $oldReviewStatus],
                'new_values' => ['lifecycleState' => $newStatus, 'reviewStatus' => $mapping->getReviewStatus(), 'transition' => $transition],
            ];

            $changed++;
        }

        if ($changed > 0 && $this->auditLogger !== null) {
            // ISO 27001 Cl. 7.5.3 — 1 batch entry + N per-entity entries
            $this->auditLogger->logBulk(
                'bulk_lifecycle_change',
                'ComplianceMapping',
                ['target_state' => $newStatus, 'requested_count' => count($ids), 'changed_count' => $changed],
                $perEntityData,
                sprintf('Bulk lifecycle change to "%s" for %d ComplianceMapping(s)', $newStatus, $changed),
            );
        }

        return $this->json([
            'ok'       => true,
            'changed'  => $changed,
            'rejected' => $rejected,
        ]);
    }

    /**
     * Role check against the static YAML metadata of the transition. Per-tenant
     * lifecycle overrides must not widen who may change catalogue data that
     * every tenant shares.
     */
    private function mayApplyGlobalTransition(ComplianceMapping $mapping, string $transitionName): bool
    {
        $workflow = $this->workflowRegistry->get($mapping, self::LIFECYCLE);
        foreach ($workflow->getDefinition()->getTransitions() as $transition) {
            if ($transition->getName() !== $transitionName) {
                continue;
            }
            $roles = $workflow->getMetadataStore()->getTransitionMetadata($transition)['roles'] ?? [];
            foreach ($roles as $role) {
                if ($this->isGranted($role) && $this->isGranted(\App\Security\Voter\GlobalCatalogueVoter::WRITE, $mapping)) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    #[Route('/compliance/mapping/{id}/analyze', name: 'app_compliance_mapping_analyze', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function analyze(Request $request, ComplianceMapping $complianceMapping): Response
    {
        $this->accessGuard->assertVisible($complianceMapping);
        if (!$this->isCsrfTokenValid('analyze'.$complianceMapping->getId(), $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator?->trans('compliance.flash.error.invalid_csrf', [], 'compliance') ?? 'compliance.flash.error.invalid_csrf');
            return $this->redirectToRoute('app_compliance_mapping_show', ['id' => $complianceMapping->getId()]);
        }

        // Analyze mapping quality using the service
        $analysis = $this->complianceMappingService->analyzeMappingQuality($complianceMapping);

        // Update mapping with analysis results
        if (isset($analysis['calculated_percentage'])) {
            $complianceMapping->setCalculatedPercentage($analysis['calculated_percentage']);
        }
        if (isset($analysis['confidence'])) {
            $complianceMapping->setAnalysisConfidence($analysis['confidence']);
        }
        if (isset($analysis['textual_similarity'])) {
            $complianceMapping->setTextualSimilarity($analysis['textual_similarity']);
        }
        if (isset($analysis['keyword_overlap'])) {
            $complianceMapping->setKeywordOverlap($analysis['keyword_overlap']);
        }

        $complianceMapping->setAnalysisAlgorithmVersion('1.0');
        $complianceMapping->setUpdatedAt(new DateTimeImmutable());

        $this->entityManager->flush();

        $this->addFlash('success', $this->translator?->trans('compliance.mapping.success.analysis_completed', [], 'compliance') ?? 'compliance.mapping.success.analysis_completed');

        return $this->redirectToRoute('app_compliance_mapping_show', ['id' => $complianceMapping->getId()]);
    }
}
