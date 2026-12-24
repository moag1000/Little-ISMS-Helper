<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\IncidentSlaConfig;
use App\Entity\Tenant;
use App\Entity\User;
use App\Form\Admin\IncidentSlaConfigType;
use App\Repository\IncidentSlaConfigRepository;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\AuditLogger;
use App\Service\IncidentSlaConfigResolver;
use App\Service\Incident\Nis2SignificanceCriteria;
use App\Service\Incident\Nis2SignificanceSettings;
use App\Service\TenantContext;
use App\Util\ListPage;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Admin-UI für Incident-SLAs pro Severity.
 *
 * ROLE_ADMIN configures own tenant,
 * SUPER_ADMIN any. Tenant scope resolves via
 * {@see TenantContext::resolveAdminScope()} (optional `tenant_id`
 * POST param for SUPER_ADMIN cross-tenant).
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/incident-sla')]
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
class IncidentSlaConfigController extends AbstractController
{
    public function __construct(
        private readonly IncidentSlaConfigRepository $repository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
        private readonly IncidentSlaConfigResolver $resolver,
        private readonly Nis2SignificanceSettings $significanceSettings,
    ) {
    }

    #[Route('', name: 'app_admin_incident_sla_config', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $tenant = $this->requireTenant($request);

        $configs = $this->repository->findByTenant($tenant);
        // Nach Severity-Reihenfolge sortieren: breach, critical, high, medium, low
        $order = array_flip([
            IncidentSlaConfig::SEVERITY_BREACH,
            IncidentSlaConfig::SEVERITY_CRITICAL,
            IncidentSlaConfig::SEVERITY_HIGH,
            IncidentSlaConfig::SEVERITY_MEDIUM,
            IncidentSlaConfig::SEVERITY_LOW,
        ]);
        usort($configs, fn ($a, $b) => ($order[$a->getSeverity()] ?? 99) <=> ($order[$b->getSeverity()] ?? 99));

        return $this->render('admin/incident_sla_config/index.html.twig', [
            'page' => ListPage::fromRequest($configs, $request), // @bounded-load: per-organisation configuration list, a handful of rows
            'nis2_significance' => Nis2SignificanceSettings::values($tenant),
        ]);
    }

    #[Route('/{id}/edit', name: 'app_admin_incident_sla_config_edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(Request $request, IncidentSlaConfig $config): Response
    {
        $tenant = $this->requireTenant($request);
        // Resolve scope of the loaded config and let SUPER_ADMIN /
        // tenant-admin authority decide if it's accessible.
        $configTenant = $this->tenantContext->resolveAdminScope($config->getTenant()?->getId());
        if ($configTenant?->getId() !== $config->getTenant()?->getId()) {
            throw $this->createAccessDeniedException('Config belongs to different tenant.');
        }
        // For the resolver and audit log we keep the tenant of the
        // config (SUPER_ADMIN may legitimately edit another tenant's row).
        $tenant = $configTenant;

        $oldValues = [
            'response_hours' => $config->getResponseHours(),
            'escalation_hours' => $config->getEscalationHours(),
            'resolution_hours' => $config->getResolutionHours(),
        ];

        $form = $this->createForm(IncidentSlaConfigType::class, $config);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $this->getUser();
            if ($user instanceof User) {
                $config->setUpdatedBy($user);
            }
            $config->setUpdatedAt(new DateTimeImmutable());

            $this->entityManager->flush();
            $this->resolver->invalidate($tenant);

            $newValues = [
                'response_hours' => $config->getResponseHours(),
                'escalation_hours' => $config->getEscalationHours(),
                'resolution_hours' => $config->getResolutionHours(),
            ];

            $this->auditLogger->logUpdate(
                'IncidentSlaConfig',
                $config->getId(),
                $oldValues,
                $newValues,
                sprintf('SLA für Severity "%s" aktualisiert.', $config->getSeverity()),
            );

            $this->addFlash('success', 'incident_sla.saved');
            return $this->redirectToRoute('app_admin_incident_sla_config');
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('admin/incident_sla_config/edit.html.twig', [
            'form' => $form,
            'config' => $config,
        ], new Response(status: $status));
    }

    /**
     * The organisation's thresholds of the NIS-2 pre-check "significant
     * incident" (NIS-2 Art. 23 (3)): financial loss and affected persons.
     */
    #[Route('/significance', name: 'app_admin_incident_sla_significance', methods: ['POST'])]
    #[IsCsrfTokenValid('incident_sla_significance')]
    public function significance(Request $request): Response
    {
        $tenant = $this->requireTenant($request);
        $current = Nis2SignificanceSettings::values($tenant);
        $financialLoss = $request->request->getInt('financial_loss_eur', $current['financial_loss_eur']);
        $persons = $request->request->getInt('affected_persons', $current['affected_persons']);
        if (!Nis2SignificanceCriteria::isInRange($financialLoss, $persons)) {
            // Fail loudly: a threshold nobody can reach switches the pre-check off.
            $this->addFlash('danger', 'incident_sla.significance_out_of_range');

            return $this->redirectToRoute('app_admin_incident_sla_config', ['_fragment' => 'nis2-significance']);
        }
        $this->significanceSettings->update($tenant, $financialLoss, $persons);
        $this->addFlash('success', 'incident_sla.saved_significance');

        return $this->redirectToRoute('app_admin_incident_sla_config', ['_fragment' => 'nis2-significance']);
    }

    private function requireTenant(Request $request): Tenant
    {
        // GET (index / hover-prefetch) carries no `tenant_id` POST param; for
        // SUPER_ADMIN resolveAdminScope(null) returns null (global scope) and
        // would 404 the tenant-scoped index. Fall back to active tenant — POST
        // callers may still override via `tenant_id` body param.
        $requested = $request->request->get('tenant_id') ?? $this->tenantContext->getCurrentTenantId();
        $tenant = $this->tenantContext->resolveAdminScope($requested);
        if (!$tenant instanceof Tenant) {
            throw $this->createNotFoundException('No tenant context.');
        }
        return $tenant;
    }
}
