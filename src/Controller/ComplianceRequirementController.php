<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\LocalizedFlashTrait;
use App\Entity\Person;
use App\Entity\Tenant;
use App\Entity\User;
use DateTimeImmutable;
use App\Entity\ComplianceRequirement;
use App\Form\ComplianceRequirementType;
use App\Repository\ComplianceRequirementRepository;
use App\Repository\ComplianceFrameworkRepository;
use App\Repository\PersonRepository;
use App\Repository\UserRepository;
use App\Service\ComplianceRequirementFulfillmentService;
use App\Service\MrisMaturityService;
use App\Service\Compliance\RequirementMaturity;
use App\Service\TenantContext;
use App\Service\CrossFrameworkLookupService;
use App\Service\Compliance\Fulfillment\FulfillmentDerivationService;
use App\Service\Compliance\Fulfillment\FulfillmentRuleEngine;
use App\Service\Compliance\Fulfillment\RequirementEvidence;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\Bsi\GsppProfiles;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

#[IsGranted('ROLE_USER')]
#[RequiresModule('compliance')]
class ComplianceRequirementController extends AbstractController
{
    use LocalizedFlashTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly ComplianceRequirementRepository $complianceRequirementRepository,
        private readonly ComplianceFrameworkRepository $complianceFrameworkRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly ComplianceRequirementFulfillmentService $complianceRequirementFulfillmentService,
        private readonly TenantContext $tenantContext,
        private readonly CrossFrameworkLookupService $crossFrameworkLookupService,
        private readonly FulfillmentRuleEngine $fulfillmentRuleEngine,
        private readonly FulfillmentDerivationService $fulfillmentDerivationService,
        private readonly MrisMaturityService $mrisMaturityService,
        private readonly RequirementMaturity $requirementMaturity,
        private readonly UserRepository $userRepository,
        private readonly PersonRepository $personRepository,
        private readonly TranslatorInterface $translator,
        private readonly GsppProfiles $gsppProfiles,
        private readonly RequirementEvidence $requirementEvidence,
    ) {
    }

    /** A requirement uploaded by another tenant does not exist for this tenant (SUPER_ADMIN sees all). */
    private function assertRequirementVisible(ComplianceRequirement $requirement): void
    {
        $owner = $requirement->getUploadTenant();
        if ($owner !== null && !$this->isGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)
            && $owner->getId() !== $this->tenantContext->getCurrentTenant()?->getId()) {
            throw $this->createNotFoundException();
        }
    }

    /**
     * Shared catalogue rows (no upload tenant): super admin only. Rows uploaded by the
     * current tenant: its ROLE_MANAGER. Other tenants' rows: 404.
     */
    private function assertCanEditRequirement(ComplianceRequirement $requirement): void
    {
        $this->assertRequirementVisible($requirement);
        if ($requirement->getUploadTenant() === null) {
            $this->denyAccessUnlessGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP);
        } elseif (!$this->isGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)) {
            $this->denyAccessUnlessGranted('ROLE_MANAGER');
        }
    }

    protected function getFlashDomain(): string
    {
        return 'compliance';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    #[Route('/compliance/requirement', name: 'app_compliance_requirement_index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $frameworkId = $request->query->get('framework');
        $absicherungsStufe = $request->query->get('absicherungs_stufe');
        $anforderungsTyp = $request->query->get('anforderungs_typ');
        $profileKey = (string) $request->query->get('profile', '');

        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('No tenant assigned to user. Please contact administrator.');
        }

        $notJunk = "(cr.category IS NULL OR cr.category NOT IN ('section', 'legacy_unmapped'))";
        $qb = $this->complianceRequirementRepository->createQueryBuilder('cr')
            ->orderBy('cr.requirementId', \SortDirection::Ascending);
        $framework = $frameworkId ? $this->complianceFrameworkRepository->find($frameworkId) : null;
        if ($frameworkId && $framework === null) {
            $qb->andWhere('1 = 0');
        } elseif ($framework !== null) {
            // In-scope rows for THIS framework. For a BYO framework (TISAX) this is
            // the tenant's uploaded controls regardless of nesting; for shared
            // catalogues it is the top-level assessable requirements. Both exclude
            // 'section' headers + 'legacy_unmapped' parked ids (same rule as
            // ComplianceRequirementRepository::findInScopeForFrameworkListing()).
            $qb->andWhere('cr.framework = :framework')->setParameter('framework', $framework)->andWhere($notJunk);
            $hasUploads = $tenant instanceof Tenant && (int) (clone $qb)->resetDQLPart('orderBy')
                ->select('COUNT(cr.id)')->andWhere('cr.uploadTenant = :uploadTenant')
                ->setParameter('uploadTenant', $tenant)->getQuery()->getSingleScalarResult() > 0;
            if ($hasUploads) {
                $qb->andWhere('cr.uploadTenant = :uploadTenant')->setParameter('uploadTenant', $tenant);
            } else {
                $qb->andWhere('cr.parentRequirement IS NULL')->andWhere("cr.requirementType IN ('core', 'detailed')");
            }
        } else {
            // Global index: top-level rows across every framework, minus the
            // non-assessable VDA-ISA 'section' / 'legacy_unmapped' rows.
            $qb->andWhere('cr.parentRequirement IS NULL')->andWhere("cr.requirementType IN ('core', 'detailed')")
                ->andWhere($notJunk);
        }

        // Grundschutz++ profile (supply chain, DIVA, WLAN, web server): a selection of that catalogue's requirements.
        $isGspp = $framework?->getCode() === 'BSI-GSPP';
        if ($isGspp && $profileKey !== '') {
            $profileIds = $this->gsppProfiles->requirementIds($profileKey);
            if ($profileIds === null) {
                $qb->andWhere('1 = 0');
            } else {
                $qb->andWhere('cr.requirementId IN (:profileIds)')->setParameter('profileIds', $profileIds);
            }
        }

        // BSI 3.3: Filter by Absicherungsstufe (basis/standard/kern) and Anforderungstyp (MUSS/SOLLTE/KANN)
        $page = ListQuery::of($qb)
            ->with('cr.framework', 'fw')
            ->equals('cr.absicherungsStufe', $absicherungsStufe)
            ->equals('cr.anforderungsTyp', $anforderungsTyp)
            ->search($request, ['cr.requirementId', 'cr.title', 'fw.code'])
            ->page($request);

        // Load tenant-specific fulfillments for the rows of the current page only.
        // For SUPER_ADMIN without tenant, show empty fulfillments
        $fulfillments = [];
        if ($tenant instanceof Tenant) {
            foreach ($page as $requirement) {
                $fulfillment = $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $requirement);
                $fulfillments[$requirement->getId()] = $fulfillment;
            }
        }

        return $this->render('compliance/requirement/index.html.twig', [
            'page' => $page,
            'fulfillments' => $fulfillments,
            'frameworks' => $this->complianceFrameworkRepository->findAll(), // @bounded-load: global framework catalogue
            'selected_framework' => $frameworkId,
            'profiles' => $isGspp ? $this->gsppProfiles->all() : [],
            'selected_profile' => $isGspp ? $profileKey : '',
        ]);
    }

    #[Route('/compliance/requirement/new', name: 'app_compliance_requirement_new', methods: ['GET', 'POST'])]
    #[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)] // creates a row of the shared catalogue
    public function new(Request $request): Response
    {
        $complianceRequirement = new ComplianceRequirement();

        // Pre-select framework if provided in query
        $frameworkId = $request->query->get('framework');
        if ($frameworkId) {
            $framework = $this->complianceFrameworkRepository->find($frameworkId);
            if ($framework) {
                $complianceRequirement->setFramework($framework);
            }
        }

        $form = $this->createForm(ComplianceRequirementType::class, $complianceRequirement);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($complianceRequirement);
            $this->entityManager->flush();

            $this->flashSuccess('compliance.requirement.success.created');

            if ($this->isTurboFrameRequest($request)) {
                return $this->requirementStreamSave($complianceRequirement, isNew: true);
            }

            return $this->redirectToRoute('app_compliance_requirement_show', [
                'id' => $complianceRequirement->getId()
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('compliance/requirement/_form_modal.html.twig', [
                'requirement' => $complianceRequirement,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('compliance/requirement/new.html.twig', [
            'requirement' => $complianceRequirement,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/compliance/requirement/{id}', name: 'app_compliance_requirement_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Request $request, ComplianceRequirement $complianceRequirement): Response
    {
        $this->assertRequirementVisible($complianceRequirement);
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant && !$this->isGranted('ROLE_ADMIN')) {
            throw $this->createAccessDeniedException('No tenant assigned to user. Please contact administrator.');
        }

        // Get or create tenant-specific fulfillment (null for SUPER_ADMIN without tenant)
        $fulfillment = $tenant instanceof Tenant ? $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $complianceRequirement) : null;

        // In-modal → condensed read-only detail; direct URL → full page (fallback).
        // canEdit mirrors the full page: inherited fulfillments are read-only.
        if ($this->isTurboFrameRequest($request)) {
            $canEdit = $this->complianceRequirementFulfillmentService->canEditFulfillment($fulfillment, $tenant);

            return $this->render('compliance/requirement/_detail_modal.html.twig', [
                'requirement' => $complianceRequirement,
                'fulfillment' => $fulfillment,
                'canEdit' => $canEdit,
                // The organisation's own Reifegrad (S18), not the shared catalogue row's.
                'maturity' => $tenant instanceof Tenant ? [
                    'current' => $this->requirementMaturity->current($complianceRequirement, $tenant),
                    'target' => $this->requirementMaturity->target($complianceRequirement, $tenant),
                ] : ['current' => null, 'target' => null],
            ]);
        }

        // Rule over the organisation's data: evaluated on first view of a row
        // that has never been computed (rows are kept fresh by control changes
        // and the nightly task afterwards).
        if ($tenant instanceof Tenant && $fulfillment->getDerivedAt() === null
            && !$this->complianceRequirementFulfillmentService->isInheritedFulfillment($fulfillment, $tenant)) {
            $this->fulfillmentDerivationService->apply($fulfillment);
        }

        // Check if this is inherited from parent
        $isInherited = $this->complianceRequirementFulfillmentService->isInheritedFulfillment($fulfillment, $tenant);
        $canEdit = $this->complianceRequirementFulfillmentService->canEditFulfillment($fulfillment, $tenant);

        // Get fulfillments for sub-requirements (for template access)
        $subRequirementFulfillments = [];
        foreach ($complianceRequirement->getDetailedRequirements() as $detailedRequirement) {
            $subFulfillment = $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $detailedRequirement);
            $subRequirementFulfillments[$detailedRequirement->getId()] = $subFulfillment;
        }

        // MRIS: Reifegrad-Stufen (nur für MHC-Requirements gefüllt)
        $isMris = $complianceRequirement->getFramework()?->getCode() === 'MRIS-v1.5';
        $mrisData = null;
        if ($isMris && $tenant instanceof Tenant) {
            // The organisation's own Ist/Soll (S18), never the shared catalogue row's.
            $mrisData = [
                'current'    => $this->requirementMaturity->current($complianceRequirement, $tenant),
                'target'     => $this->requirementMaturity->target($complianceRequirement, $tenant),
                'reviewedAt' => $this->requirementMaturity->reviewedAt($complianceRequirement, $tenant),
                'gapStatus'  => $this->mrisMaturityService->gapStatus($complianceRequirement, $tenant),
                'delta'      => $this->mrisMaturityService->delta($complianceRequirement, $tenant),
                'stages'     => MrisMaturityService::STAGES,
            ];
        }

        return $this->render('compliance/requirement/show.html.twig', [
            'requirement' => $complianceRequirement,
            'fulfillment' => $fulfillment,
            'is_inherited' => $isInherited,
            'can_edit' => $canEdit,
            'sub_requirement_fulfillments' => $subRequirementFulfillments,
            'cross_framework_equivalents' => $this->crossFrameworkLookupService->findEquivalentsGroupedByFramework($complianceRequirement),
            'identity_control' => $tenant instanceof Tenant ? $this->fulfillmentRuleEngine->identityControl($complianceRequirement, $tenant) : null,
            // The organisation's controls and evidence only (a global requirement's
            // mappedControls / evidenceDocuments hold every organisation's rows).
            'rule_controls' => $tenant instanceof Tenant ? $this->fulfillmentRuleEngine->controlsFor($complianceRequirement, $tenant) : [],
            'evidence' => $tenant instanceof Tenant ? $this->requirementEvidence->for($complianceRequirement, $tenant, $fulfillment) : [],
            'derived_hint_count' => $tenant instanceof Tenant ? $this->fulfillmentRuleEngine->derivedHintCount($complianceRequirement, $tenant) : 0,
            'is_mris' => $isMris,
            'mris' => $mrisData,
            // Users of the current organisation only — never all users of
            // the instance (User is not covered by the TenantFilter).
            'available_users' => ($tenant instanceof \App\Entity\Tenant)
                ? $this->userRepository->createQueryBuilder('u')->where('u.tenant = :t')->setParameter('t', $tenant)
                    ->orderBy('u.id')->setMaxResults(500)->getQuery()->getResult()
                : [],
            // Persons of the fulfillment's organisation only. findAll()
            // relied on the TenantFilter, which is unscoped for an instance
            // operator — who works in a default organisation here and was
            // offered every organisation's persons.
            'available_persons' => ($tenant instanceof \App\Entity\Tenant)
                ? $this->personRepository->createQueryBuilder('p')->where('p.tenant = :t')->setParameter('t', $tenant)
                    ->orderBy('p.fullName')->setMaxResults(500)->getQuery()->getResult()
                : [],
        ]);
    }

    /**
     * Setzt MRIS-Reifegrad (current + target) für ein MHC-Requirement.
     * Audit-Log automatisch via MrisMaturityService.
     * ROLE_MANAGER-Pflicht analog zu SoA-Edit (Auditor-relevante Änderung).
     */
    #[Route('/compliance/requirement/{id}/mris-maturity', name: 'app_compliance_requirement_mris_maturity', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    #[RequiresModule('mris')]
    public function setMrisMaturity(Request $request, ComplianceRequirement $complianceRequirement): Response
    {
        if (!$this->isCsrfTokenValid('mris_maturity_' . $complianceRequirement->getId(), (string) $request->request->get('_token'))) {
            $this->flashError('compliance.flash.error.invalid_csrf');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }
        if ($complianceRequirement->getFramework()?->getCode() !== 'MRIS-v1.5') {
            $this->flashError('compliance.requirement.error.mris_only');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        $current = $request->request->getString('maturity_current');
        $target  = $request->request->getString('maturity_target');
        $current = $current === '' ? null : $current;
        $target  = $target === '' ? null : $target;

        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            $this->flashError('compliance.requirement.error.mris_only');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        try {
            $this->mrisMaturityService->setTarget($complianceRequirement, $tenant, $target);
            $this->mrisMaturityService->setCurrent($complianceRequirement, $tenant, $current);
            $this->flashSuccess('compliance.requirement.success.mris_saved');
        } catch (\App\Exception\AppException | \DomainException $e) {
            $this->addFlash('error', $e->getMessage());
        }

        return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
    }

    #[Route('/compliance/requirement/{id}/edit', name: 'app_compliance_requirement_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function edit(Request $request, ComplianceRequirement $complianceRequirement): Response
    {
        $this->assertCanEditRequirement($complianceRequirement);
        $form = $this->createForm(ComplianceRequirementType::class, $complianceRequirement);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $complianceRequirement->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->flashSuccess('compliance.requirement.success.updated');

            if ($this->isTurboFrameRequest($request)) {
                return $this->requirementStreamSave($complianceRequirement, isNew: false);
            }

            return $this->redirectToRoute('app_compliance_requirement_show', [
                'id' => $complianceRequirement->getId()
            ]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('compliance/requirement/_form_modal.html.twig', [
                'requirement' => $complianceRequirement,
                'form' => $form,
            ], new Response(status: $status));
        }

        // The organisation's controls, never the global requirement's collection.
        $tenant = $this->tenantContext->getCurrentTenant();

        return $this->render('compliance/requirement/edit.html.twig', [
            'requirement' => $complianceRequirement,
            'form' => $form,
            'mapped_controls' => $tenant === null ? [] : $this->fulfillmentRuleEngine->controlsFor($complianceRequirement, $tenant),
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal ComplianceRequirement save (row replace/append). */
    private function requirementStreamSave(ComplianceRequirement $complianceRequirement, bool $isNew): Response
    {
        return $this->render('compliance/requirement/_stream_save.html.twig', [
            'requirement' => $complianceRequirement,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    #[Route('/compliance/requirement/{id}', name: 'app_compliance_requirement_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, ComplianceRequirement $complianceRequirement): Response
    {
        $this->assertCanEditRequirement($complianceRequirement);
        if ($this->isCsrfTokenValid('delete'.$complianceRequirement->getId(), $request->request->getString('_token'))) {
            $frameworkId = $complianceRequirement->getFramework()?->getId();

            $this->entityManager->remove($complianceRequirement);
            $this->entityManager->flush();

            $this->flashSuccess('compliance.requirement.success.deleted');

            if ($frameworkId) {
                return $this->redirectToRoute('app_compliance_framework', ['id' => $frameworkId]);
            }

            return $this->redirectToRoute('app_compliance_requirement_index');
        }

        return $this->redirectToRoute('app_compliance_requirement_index');
    }

    #[Route('/compliance/requirement/{id}/quick-update', name: 'app_compliance_requirement_quick_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function quickUpdate(Request $request, ComplianceRequirement $complianceRequirement): Response
    {
        $this->assertRequirementVisible($complianceRequirement);
        if (!$this->isCsrfTokenValid('quick-update'.$complianceRequirement->getId(), $request->request->getString('_token'))) {
            $this->flashError('compliance.flash.error.invalid_csrf');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant && !$this->isGranted('ROLE_ADMIN')) {
            $this->flashError('compliance.requirement.error.no_tenant');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        // SUPER_ADMIN without tenant cannot update fulfillment
        if (!$tenant instanceof Tenant) {
            $this->flashError('compliance.requirement.error.fulfillment_no_tenant');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        // Get or create tenant-specific fulfillment
        $fulfillment = $this->complianceRequirementFulfillmentService->getOrCreateFulfillment($tenant, $complianceRequirement);

        // Check if user can edit (not inherited)
        if (!$this->complianceRequirementFulfillmentService->canEditFulfillment($fulfillment, $tenant)) {
            $this->flashError('compliance.requirement.error.inherited_fulfillment_readonly');
            return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
        }

        // Update fulfillment fields
        $fulfillmentPercentage = $request->request->get('fulfillmentPercentage');
        $applicable = $request->request->get('applicable') === '1';

        // A requirement a rule computes is changed through an override with
        // reason (FulfillmentOverrideController); only requirements without
        // rule take a hand value here.
        if ($fulfillmentPercentage !== null) {
            $this->fulfillmentDerivationService->setManual($fulfillment, (int) $fulfillmentPercentage);
        }

        // An Annex-A requirement takes its applicability from the SoA control.
        if (!FulfillmentRuleEngine::isAnnexARequirement($complianceRequirement)
            || $this->fulfillmentRuleEngine->identityControl($complianceRequirement, $tenant) === null) {
            $fulfillment->setApplicable($applicable);
        }

        // Person fields (Tri-State responsible owner)
        $responsiblePersonUserId = $request->request->get('responsiblePersonUserId');
        if ($responsiblePersonUserId === '') {
            $fulfillment->setResponsiblePersonUser(null);
        } elseif ($responsiblePersonUserId !== null) {
            // Only a user of the fulfillment's organisation is accepted (User is
            // not covered by the TenantFilter); anything else leaves it unchanged.
            $responsibleUser = $this->userRepository->find((int) $responsiblePersonUserId);
            if ($responsibleUser instanceof User && $responsibleUser->getTenant()?->getId() === $tenant->getId()) {
                $fulfillment->setResponsiblePersonUser($responsibleUser);
            }
        }

        $responsiblePersonId = $request->request->get('responsiblePersonId');
        if ($responsiblePersonId === '') {
            $fulfillment->setResponsiblePerson(null);
        } elseif ($responsiblePersonId !== null
            && ($responsiblePerson = $this->findTenantPerson((int) $responsiblePersonId, $tenant)) !== null
        ) {
            // Foreign / unknown ids leave the value unchanged (same as the user picker).
            $fulfillment->setResponsiblePerson($responsiblePerson);
        }

        $deputyIds = $request->request->all('responsibleDeputyPersonIds');
        $currentDeputies = $fulfillment->getResponsibleDeputyPersons()->toArray();
        foreach ($currentDeputies as $deputy) {
            $fulfillment->removeResponsibleDeputyPerson($deputy);
        }
        foreach ($deputyIds as $deputyId) {
            $deputy = $this->findTenantPerson((int) $deputyId, $tenant);
            if ($deputy instanceof Person) {
                $fulfillment->addResponsibleDeputyPerson($deputy);
            }
        }

        // Yearly attestation owner (governance
        // role-holder, distinct from day-to-day responsible_person_*).
        $attestationOwnerPersonId = $request->request->get('attestationOwnerPersonId');
        if ($attestationOwnerPersonId === '') {
            $fulfillment->setAttestationOwnerPerson(null);
        } elseif ($attestationOwnerPersonId !== null
            && ($attestationOwner = $this->findTenantPerson((int) $attestationOwnerPersonId, $tenant)) !== null
        ) {
            $fulfillment->setAttestationOwnerPerson($attestationOwner);
        }

        $fulfillment->setUpdatedAt(new DateTimeImmutable());
        $fulfillment->setLastUpdatedBy($this->getUser());

        // Persist if new
        if (!$fulfillment->getId()) {
            $this->entityManager->persist($fulfillment);
        }

        $this->entityManager->flush();

        $this->flashSuccess('compliance.requirement.success.fulfillment_updated');

        return $this->redirectToRoute('app_compliance_requirement_show', ['id' => $complianceRequirement->getId()]);
    }

    /**
     * A person of the fulfillment's organisation, or null. Person lookups by
     * id must not rely on the TenantFilter (unscoped for an instance
     * operator)
     */
    private function findTenantPerson(int $id, Tenant $tenant): ?Person
    {
        $person = $this->personRepository->find($id);

        return $person instanceof Person && $person->getTenant()?->getId() === $tenant->getId() ? $person : null;
    }
}
