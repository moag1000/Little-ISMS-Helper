<?php

declare(strict_types=1);

namespace App\Controller;

use App\Command\LoadIndustryBaselinesCommand;
use App\Entity\User;
use App\Repository\AppliedBaselineRepository;
use App\Repository\IndustryBaselineRepository;
use App\Service\IndustryBaselineApplier;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/industry-baselines', name: 'app_industry_baseline_')]
#[IsGranted('ROLE_MANAGER')]
final class IndustryBaselineController extends AbstractController
{
    public function __construct(
        private readonly IndustryBaselineRepository $baselineRepository,
        private readonly AppliedBaselineRepository $appliedRepository,
        private readonly IndustryBaselineApplier $applier,
        private readonly TenantContext $tenantContext,
        private readonly TranslatorInterface $translator,
        private readonly LoadIndustryBaselinesCommand $seeder,
    ) {
    }

    /**
     * One-click seeding for the built-in baseline catalogue. Same logic as the
     * `app:load-industry-baselines` CLI command — just exposed via POST so a
     * Manager can trigger it from the empty-state on the index page without
     * needing shell access.
     */
    #[Route('/seed', name: 'seed', methods: ['POST'])]
    #[IsCsrfTokenValid('industry_baseline_seed')]
    public function seed(): Response
    {
        $stats = $this->seeder->seed();
        $this->addFlash(
            'success',
            $this->translator->trans(
                'industry_baseline.seed.success',
                ['%created%' => $stats['created'], '%updated%' => $stats['updated']],
                'industry_baseline',
            ),
        );
        return $this->redirectToRoute('app_industry_baseline_index');
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        $applied = $tenant !== null ? $this->appliedRepository->findByTenant($tenant) : [];
        $appliedCodes = array_map(static fn ($a) => $a->getBaselineCode(), $applied);
        $inherited = $tenant !== null ? $this->appliedRepository->findInheritedByTenant($tenant) : [];

        return $this->render('industry_baseline/index.html.twig', [
            'baselines' => $this->baselineRepository->findAllOrdered(),
            'applied_codes' => $appliedCodes,
            'applied' => $applied,
            'inherited' => $inherited,
        ]);
    }

    #[Route('/{code}', name: 'show', methods: ['GET'], requirements: ['code' => '[A-Za-z0-9_\-]+'])]
    public function show(string $code): Response
    {
        $baseline = $this->baselineRepository->findByCode($code);
        if ($baseline === null) {
            throw $this->createNotFoundException();
        }
        $tenant = $this->tenantContext->getCurrentTenant();
        $appliedRecord = $tenant !== null
            ? $this->appliedRepository->findOneByTenantAndCode($tenant, $baseline->getCode())
            : null;
        $inherited = $tenant !== null
            ? ($this->appliedRepository->findInheritedByTenant($tenant)[$baseline->getCode()] ?? null)
            : null;

        return $this->render('industry_baseline/show.html.twig', [
            'baseline' => $baseline,
            'applied_record' => $appliedRecord,
            'inherited_record' => $inherited,
            'scaleTenant' => $tenant, // preset risks shown in the scale of the organisation applying them
        ]);
    }

    #[Route('/{code}/apply', name: 'apply', methods: ['POST'], requirements: ['code' => '[A-Za-z0-9_\-]+'])]
    public function apply(string $code, Request $request): Response
    {
        $baseline = $this->baselineRepository->findByCode($code);
        if ($baseline === null) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('apply_baseline_' . $baseline->getCode(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->translator->trans('industry_baseline.flash.invalid_csrf', [], 'industry_baseline'));
            return $this->redirectToRoute('app_industry_baseline_show', ['code' => $baseline->getCode()]);
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            $this->addFlash('warning', $this->translator->trans('industry_baseline.flash.no_tenant', [], 'industry_baseline'));
            return $this->redirectToRoute('app_industry_baseline_index');
        }

        /** @var User|null $user */
        $user = $this->getUser();
        $result = $this->applier->apply($baseline, $tenant, $user instanceof User ? $user : null);

        if ($result['already_applied']) {
            $this->addFlash('info', $this->translator->trans('industry_baseline.flash.already_applied', [], 'industry_baseline'));
        } else {
            $this->addFlash('success', $this->translator->trans(
                'industry_baseline.flash.applied_summary',
                [
                    '%risks%' => $result['risks_created'],
                    '%assets%' => $result['assets_created'],
                    '%controls%' => $result['controls_marked_applicable'],
                ],
                'industry_baseline',
            ));
            if ($result['frameworks_missing'] !== []) {
                $this->addFlash('warning', $this->translator->trans(
                    'industry_baseline.flash.frameworks_missing',
                    ['%frameworks%' => implode(', ', $result['frameworks_missing'])],
                    'industry_baseline',
                ));
            }
        }

        return $this->redirectToRoute('app_industry_baseline_show', ['code' => $baseline->getCode()]);
    }

    /**
     * Holding operator applies a baseline to the full
     * corporate subtree (holding + all direct/transitive subsidiaries).
     * Intended for governance baselines (ISO 27001 clauses, top-level
     * policies) that every tochter should share as a starting point.
     */
    #[IsGranted('ROLE_ADMIN')] // writes into every subsidiary; a holding admin administers its subtree
    #[Route('/{code}/apply-recursive', name: 'apply_recursive', methods: ['POST'], requirements: ['code' => '[A-Za-z0-9_\-]+'])]
    public function applyRecursive(string $code, Request $request): Response
    {
        $baseline = $this->baselineRepository->findByCode($code);
        if ($baseline === null) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('apply_baseline_recursive_' . $baseline->getCode(), (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->translator->trans('industry_baseline.flash.invalid_csrf', [], 'industry_baseline'));
            return $this->redirectToRoute('app_industry_baseline_show', ['code' => $baseline->getCode()]);
        }

        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            $this->addFlash('warning', $this->translator->trans('industry_baseline.flash.no_tenant', [], 'industry_baseline'));
            return $this->redirectToRoute('app_industry_baseline_index');
        }
        if ($tenant->getAllSubsidiaries() === []) {
            $this->addFlash('warning', $this->translator->trans('industry_baseline.flash.no_subsidiaries', [], 'industry_baseline'));
            return $this->redirectToRoute('app_industry_baseline_show', ['code' => $baseline->getCode()]);
        }

        /** @var User|null $user */
        $user = $this->getUser();
        $results = $this->applier->applyRecursive($baseline, $tenant, $user instanceof User ? $user : null);

        $appliedCount = 0;
        $skippedCount = 0;
        foreach ($results as $result) {
            if ($result['already_applied']) {
                $skippedCount++;
            } else {
                $appliedCount++;
            }
        }

        $this->addFlash('success', $this->translator->trans(
            'industry_baseline.flash.applied_recursive_summary',
            [
                '%applied%' => $appliedCount,
                '%skipped%' => $skippedCount,
                '%total%' => count($results),
            ],
            'industry_baseline',
        ));

        return $this->redirectToRoute('app_industry_baseline_show', ['code' => $baseline->getCode()]);
    }
}
