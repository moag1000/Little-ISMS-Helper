<?php

declare(strict_types=1);

namespace App\Controller;

use App\Attribute\RequiresModule;
use App\Entity\Incident;
use App\Entity\InternalAudit;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\ControlRepository;
use App\Repository\IncidentRepository;
use App\Repository\InternalAuditRepository;
use App\Repository\RiskRepository;
use App\Repository\SupplierRepository;
use App\Util\ListQuery;
use App\Service\Group\HoldingScope;
use App\Service\Group\OrganisationComparison;
use App\Service\Group\OrganisationComparisonExporter;
use App\Service\GroupAuditProgramService;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Group-level reports for a Konzern-ISB / Group-CISO (and, read-only, the
 * Konzern-Auditor) sitting at a holding tenant. Deriving audits onto the
 * subsidiaries is the only write action and needs ROLE_GROUP_CISO.
 *
 * Why a separate controller: the per-tenant views (risk index,
 * incident list, SoA, ...) are driven by the TenantContext of the
 * logged-in user. The group reports instead traverse the subtree
 * explicitly — through {@see HoldingScope}, because the request's tenant
 * filter would otherwise hide every subsidiary row.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/group-report', name: 'app_group_report_')]
#[IsGranted(new Expression('is_granted("ROLE_GROUP_CISO") or is_granted("ROLE_KONZERN_AUDITOR")'))]
#[RequiresModule('portfolio_reports')]
final class GroupReportController extends AbstractController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RiskRepository $riskRepository,
        private readonly ControlRepository $controlRepository,
        private readonly SupplierRepository $supplierRepository,
        private readonly IncidentRepository $incidentRepository,
        private readonly InternalAuditRepository $auditRepository,
        private readonly GroupAuditProgramService $groupAuditProgramService,
        private readonly HoldingScope $holdingScope,
        private readonly OrganisationComparison $organisationComparison,
        private readonly OrganisationComparisonExporter $comparisonExporter,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/nis2-registration', name: 'nis2_registration', methods: ['GET'])]
    #[RequiresModule('nis2_dora')]
    public function nis2Registration(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $tree = $this->tenantContext->getAccessibleTenants();
        $stats = [
            'total' => count($tree),
            'essential' => 0,
            'important' => 0,
            'not_regulated' => 0,
            'unknown' => 0,
            'registered' => 0,
        ];
        foreach ($tree as $tenant) {
            $class = $tenant->getNis2Classification() ?? Tenant::NIS2_UNKNOWN;
            if (isset($stats[$class])) {
                $stats[$class]++;
            } else {
                $stats['unknown']++;
            }
            if ($tenant->getNis2RegisteredAt() !== null) {
                $stats['registered']++;
            }
        }

        return $this->render('group_report/nis2_registration.html.twig', [
            'root' => $root,
            'tenants' => $tree,
            'stats' => $stats,
        ]);
    }

    #[Route('/tree', name: 'tree', methods: ['GET'])]
    public function tree(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        // Concern B fix (2026-05-27): Konzern-Reports are only meaningful for
        // tenants that are part of a corporate structure (parent + at least one
        // subsidiary, or is itself a subsidiary).  A single standalone tenant
        // would render "Organisation: 0" and empty framework tables — confusing
        // and purposeless.  Redirect to dashboard with an explanatory flash.
        if (!$root->isPartOfCorporateStructure()) {
            $this->addFlash(
                'info',
                $this->translator->trans('group_report.tree.flash.holding_only', [], 'group_report')
            );
            return $this->redirectToRoute('app_home');
        }

        // Intentionally NOT getRootParent(): a Group-CISO sitting on a
        // mid-tree tenant (e.g. a regional holding) must see only their
        // subtree — lateral access to sibling subsidiaries and upward
        // access to the top holding is a segregation violation.
        return $this->render('group_report/tree.html.twig', [
            'root' => $root,
            'current' => $root,
        ]);
    }

    /**
     * Top-N Konzernrisiken across the whole subtree.
     * Sorted by residual risk if the tenant/risk has residual values,
     * otherwise by inherent risk. Caps at 10 for the dashboard view.
     */
    #[Route('/risks', name: 'risks', methods: ['GET'])]
    public function risks(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $tree = $this->tenantContext->getAccessibleTenants();
        // Top 10 by residual (else inherent) score, ties newest first; counts per organisation in SQL.
        $residual = '(COALESCE(r.residualProbability, 0) * COALESCE(r.residualImpact, 0))';
        [$top, $perTenant] = $this->holdingScope->read(fn (): array => [
            $this->riskRepository->createQueryBuilder('r')
                ->addSelect("(CASE WHEN $residual > 0 THEN $residual ELSE (COALESCE(r.probability, 0) * COALESCE(r.impact, 0)) END) AS HIDDEN score")
                ->where('r.tenant IN (:tree)')->setParameter('tree', $tree)
                ->orderBy('score', \SortDirection::Descending)->addOrderBy('r.id', \SortDirection::Descending)
                ->setMaxResults(10)->getQuery()->getResult(),
            $this->riskRepository->createQueryBuilder('r')
                ->select('t.code AS code, COUNT(r.id) AS n')->leftJoin('r.tenant', 't')
                ->where('r.tenant IN (:tree)')->setParameter('tree', $tree)
                ->groupBy('t.code')->getQuery()->getScalarResult(),
        ]);
        $byTenant = [];
        $totalRisks = 0;
        foreach ($perTenant as $row) {
            $byTenant[(string) $row['code']] = (int) $row['n'];
            $totalRisks += (int) $row['n'];
        }

        return $this->render('group_report/risks.html.twig', [
            'root' => $root,
            'tenants' => $tree,
            'top_risks' => $top,
            'total_risks' => $totalRisks,
            'risks_by_tenant' => $byTenant,
        ]);
    }

    /**
     * Organisationsvergleich: every organisation of the subtree side by side
     * with the management KPIs and framework compliance of its own dashboard
     * ({@see OrganisationComparison}, values from the KPI catalog, traffic
     * lights by each organisation's KPI thresholds). Replaces the former
     * framework-only KPI matrix; that URL redirects here.
     */
    #[Route('/comparison', name: 'comparison', methods: ['GET'])]
    public function comparison(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        return $this->render('group_report/comparison.html.twig', [
            'root' => $root,
            'comparison' => $this->organisationComparison->build($this->tenantContext->getAccessibleTenants()),
        ]);
    }

    #[Route('/kpi-matrix', name: 'kpi_matrix', methods: ['GET'])]
    public function kpiMatrix(): Response
    {
        return $this->redirectToRoute('app_group_report_comparison', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    /** Excel / PDF of the comparison. POST, so the CSRF token stays out of URLs and logs. */
    #[Route('/comparison/export.{format}', name: 'comparison_export', requirements: ['format' => 'xlsx|pdf'], methods: ['POST'])]
    #[IsCsrfTokenValid('group_report_comparison_export')]
    public function exportComparison(Request $request, string $format): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }
        $tenants = $this->tenantContext->getAccessibleTenants();
        $request->getSession()->save();

        return $format === 'pdf'
            ? $this->comparisonExporter->pdf($root, $tenants)
            : $this->comparisonExporter->excel($root, $tenants);
    }

    /**
     * Group-SoA-Matrix: 93 controls × N tenants, showing
     * applicability and implementation status per cell. Rendered
     * read-only; per-tenant edits still happen in the per-tenant SoA.
     */
    #[Route('/soa-matrix', name: 'soa_matrix', methods: ['GET'])]
    public function soaMatrix(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $tree = $this->tenantContext->getAccessibleTenants();
        // Matrix cells only need three fields: scalar rows (controls x organisations), totals counted in SQL.
        $base = fn () => $this->controlRepository->createQueryBuilder('c')
            ->leftJoin('c.tenant', 't')->where('c.tenant IN (:tree)')->setParameter('tree', $tree);
        [$rows, $counts] = $this->holdingScope->read(fn (): array => [
            $base()->select('c.controlId AS cid, t.code AS code, c.applicable AS applicable, c.implementationStatus AS status')
                ->getQuery()->getScalarResult(),
            $base()->select('COUNT(c.id) AS cells, SUM(CASE WHEN c.applicable = true THEN 1 ELSE 0 END) AS applicable, '
                . "SUM(CASE WHEN c.implementationStatus = 'implemented' THEN 1 ELSE 0 END) AS implemented")
                ->getQuery()->getSingleResult(),
        ]);

        // Build lookup: controlId => tenantCode => cell (Annex A control IDs are shared across tenants)
        $byControlId = [];
        $controlIdsSeen = [];
        foreach ($rows as $row) {
            $cid = (string) $row['cid'];
            $controlIdsSeen[$cid] = true;
            $byControlId[$cid][(string) $row['code']] = [
                'applicable' => (bool) $row['applicable'],
                'implementationStatus' => $row['status'],
            ];
        }
        ksort($controlIdsSeen);

        $totals = [
            'cells' => (int) $counts['cells'],
            'applicable' => (int) $counts['applicable'],
            'implemented' => (int) $counts['implemented'],
        ];

        return $this->render('group_report/soa_matrix.html.twig', [
            'root' => $root,
            'tenants' => $tree,
            'control_ids' => array_keys($controlIdsSeen),
            'matrix' => $byControlId,
            'totals' => $totals,
        ]);
    }

    /**
     * Cross-tenant supplier register.
     * Deduplicates suppliers across the holding subtree by LEI
     * (preferred) or normalized name. Shows how many tenants reference
     * each unique supplier — the consolidation + re-negotiation hook
     * the Group-CISO needs for DORA Art. 28.3 and ISO A.5.19.
     */
    #[Route('/suppliers', name: 'suppliers', methods: ['GET'])]
    public function suppliers(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $tree = $this->tenantContext->getAccessibleTenants();
        // The contact person is a lazy Person of the subsidiary: resolve it while
        // the filter is lifted, or rendering would hit a filtered-out proxy.
        $grouped = $this->holdingScope->read(function () use ($tree): array {
            $grouped = $this->supplierRepository->findGroupedForTenants($tree);
            foreach ($grouped as $g) {
                $g['representative']->getEffectiveContactPerson();
            }

            return $grouped;
        });

        // Sort groups: multi-tenant suppliers first (biggest
        // consolidation opportunity), then by name.
        uasort($grouped, static function (array $a, array $b): int {
            $sizeDiff = count($b['tenant_codes']) <=> count($a['tenant_codes']);
            if ($sizeDiff !== 0) {
                return $sizeDiff;
            }
            return strcmp(
                (string) $a['representative']->getName(),
                (string) $b['representative']->getName()
            );
        });

        $totals = [
            'unique' => count($grouped),
            'shared' => 0,
            'with_lei' => 0,
            'critical' => 0,
        ];
        foreach ($grouped as $g) {
            if (count($g['tenant_codes']) >= 2) {
                $totals['shared']++;
            }
            if ($g['has_lei']) {
                $totals['with_lei']++;
            }
            if ($g['max_criticality'] === 'critical') {
                $totals['critical']++;
            }
        }

        return $this->render('group_report/suppliers.html.twig', [
            'root' => $root,
            'tenants' => $tree,
            'grouped' => $grouped,
            'totals' => $totals,
        ]);
    }

    /**
     * Incidents across the holding subtree, respecting
     * each subsidiary's visible_to_holding opt-out flag. Confidential
     * incidents (flag = false) are silently excluded; the tab does
     * NOT surface "N hidden" so the Tochter's opt-out actually stays
     * confidential from the Group-CISO.
     */
    #[Route('/incidents', name: 'incidents', methods: ['GET'])]
    public function incidents(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $tree = $this->tenantContext->getAccessibleTenants();
        $ownTenant = $root;

        // Pull every incident in the subtree, then filter: incidents
        // from the current tenant are always included (no opt-out
        // against self), cross-tenant rows require visible_to_holding.
        $all = $this->holdingScope->read(fn (): array => $this->incidentRepository->findBy(
            ['tenant' => $tree],
            ['detectedAt' => 'DESC']
        ));
        $visible = array_values(array_filter(
            $all,
            static fn (Incident $i): bool =>
                $i->getTenant() === $ownTenant || $i->isVisibleToHolding()
        ));

        $severityBuckets = ['critical' => 0, 'high' => 0, 'medium' => 0, 'low' => 0];
        $byTenant = [];
        foreach ($visible as $incident) {
            $sev = $incident->getSeverity()?->value ?? '';
            if (isset($severityBuckets[$sev])) {
                $severityBuckets[$sev]++;
            }
            $code = (string) $incident->getTenant()?->getCode();
            $byTenant[$code] = ($byTenant[$code] ?? 0) + 1;
        }

        return $this->render('group_report/incidents.html.twig', [
            'root' => $root,
            'tenants' => $tree,
            'incidents' => $visible,
            'total_visible' => count($visible),
            'severity_buckets' => $severityBuckets,
            'by_tenant' => $byTenant,
        ]);
    }

    /**
     * Konzern-Audit-Programm matrix: every audit on the
     * current tenant that has been derived onto N subsidiaries, plus
     * per-tochter status (planned / in_progress / completed / missing).
     * Missing cells are the action hook for the "Derive" button.
     */
    #[Route('/audit-program', name: 'audit_program', methods: ['GET'])]
    public function auditProgram(): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        // Programs are audits owned by the holding tenant. A program is
        // any audit on the current tenant (holding) — deriving is an
        // explicit action, so we show the full list and let the user
        // decide which to derive.
        $programs = $this->auditRepository->findBy(
            ['tenant' => $root, 'parentAudit' => null],
            ['plannedDate' => 'DESC']
        );

        $subsidiaries = array_values(array_filter(
            $this->tenantContext->getAccessibleTenants(),
            static fn (Tenant $t): bool => $t !== $root
        ));

        // matrix[program_id][subsidiary_code] = derived InternalAudit|null
        $matrix = $this->holdingScope->read(function () use ($programs, $subsidiaries): array {
            $matrix = [];
            foreach ($programs as $program) {
                $row = [];
                foreach ($subsidiaries as $sub) {
                    $row[$sub->getCode()] = $this->auditRepository->findOneBy([
                        'parentAudit' => $program,
                        'tenant' => $sub,
                    ]);
                }
                $matrix[$program->getId()] = $row;
            }

            return $matrix;
        });

        return $this->render('group_report/audit_program.html.twig', [
            'root' => $root,
            'subsidiaries' => $subsidiaries,
            'programs' => $programs,
            'matrix' => $matrix,
        ]);
    }

    #[Route('/audit-program/{id}/derive', name: 'audit_program_derive', methods: ['POST'], requirements: ['id' => '\d+'])]
    // Writes into the subsidiaries: group CISO who also holds a writing role (S27) — the
    // group roles themselves are read-only, like the Konzern default push-down.
    #[IsGranted('ROLE_GROUP_CISO')]
    #[IsGranted('ROLE_MANAGER')]
    public function deriveAuditProgram(int $id, Request $request): Response
    {
        $root = $this->tenantContext->getCurrentTenant();
        if (!$root instanceof Tenant) {
            throw $this->createAccessDeniedException('No active tenant');
        }

        $program = $this->auditRepository->find($id);
        if (!$program instanceof InternalAudit || $program->getTenant() !== $root) {
            throw $this->createNotFoundException();
        }
        if (!$this->isCsrfTokenValid('audit_program_derive_' . $id, (string) $request->request->get('_token'))) {
            $this->addFlash('danger', $this->translator->trans('group_report.audit_program.flash.invalid_csrf', [], 'group_report'));
            return $this->redirectToRoute('app_group_report_audit_program');
        }

        $subsidiaries = array_values(array_filter(
            $this->tenantContext->getAccessibleTenants(),
            static fn (Tenant $t): bool => $t !== $root
        ));
        if ($subsidiaries === []) {
            $this->addFlash('warning', $this->translator->trans('group_report.audit_program.flash.no_subsidiaries', [], 'group_report'));
            return $this->redirectToRoute('app_group_report_audit_program');
        }

        /** @var User|null $actor */
        $actor = $this->getUser();
        // The duplicate check must see the subsidiaries' audits, not only the holding's.
        $result = $this->holdingScope->read(fn (): array => $this->groupAuditProgramService->deriveForSubsidiaries(
            $program,
            $subsidiaries,
            $actor instanceof User ? $actor : null
        ));

        $this->addFlash('success', $this->translator->trans(
            'group_report.audit_program.flash.derived',
            [
                '%derived%' => count($result['derived']),
                '%skipped%' => count($result['skipped']),
                '%program%' => (string) $program->getAuditNumber(),
            ],
            'group_report',
        ));

        return $this->redirectToRoute('app_group_report_audit_program');
    }
}
