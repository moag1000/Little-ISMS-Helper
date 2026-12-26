<?php

declare(strict_types=1);

namespace App\Controller\Admin\SystemSettings;

use App\Entity\Control;
use App\Entity\Tenant;
use App\Repository\ControlRepository;
use App\Service\AuditLogger;
use App\Service\Evidence\Entra\EntraEvidenceRunner;
use App\Service\Evidence\Entra\EntraSettings;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The one retrieval adapter (roadmap 7): Microsoft Entra ID. Off by default, switched on per organisation by an admin
 * with the credentials of a read-only app registration (application permission AuditLog.Read.All). What it fetches
 * goes to the suggestion queue as evidence offer; a person decides there.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/settings/entra')]
#[IsGranted('ROLE_ADMIN')]
class EntraSettingsController extends AbstractController
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly EntraSettings $settings,
        private readonly EntraEvidenceRunner $runner,
        private readonly ControlRepository $controls,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('', name: 'admin_settings_entra', methods: ['GET'])]
    public function edit(): Response
    {
        return $this->render('admin/system_settings/entra.html.twig', ['cfg' => $this->settings->get($this->tenant())]);
    }

    #[Route('', name: 'admin_settings_entra_save', methods: ['POST'])]
    #[IsCsrfTokenValid('admin_settings_entra')]
    public function save(Request $request): Response
    {
        $tenant = $this->tenant();
        $enabled = $request->request->getBoolean('enabled');
        $directory = trim((string) $request->request->get('directory_id', ''));
        $client = trim((string) $request->request->get('client_id', ''));
        $controlIds = [];
        foreach (array_column(EntraSettings::CHECKS, 0) as $field) {
            $controlIds[$field] = trim((string) $request->request->get($field, ''));
        }
        $secret = (string) $request->request->get('client_secret', '');
        $current = $this->settings->get($tenant);

        $valid = ($directory === '' || EntraSettings::isGuid($directory)) && ($client === '' || EntraSettings::isGuid($client));
        foreach ($valid ? array_filter($controlIds) : [] as $controlId) {
            if (!$this->controls->findOneBy(['tenant' => $tenant, 'controlId' => $controlId]) instanceof Control) {
                $this->addFlash('danger', 'entra.flash.control_unknown');

                return $this->redirectToRoute('admin_settings_entra');
            }
        }
        $complete = $directory !== '' && $client !== '' && array_filter($controlIds) !== [] && ($secret !== '' || $current['has_secret']);
        if (!$valid || ($enabled && !$complete)) {
            $this->addFlash('danger', $valid ? 'entra.flash.incomplete' : 'entra.flash.guid_invalid');

            return $this->redirectToRoute('admin_settings_entra');
        }

        $stored = $this->settings->save($tenant, $enabled, $directory, $client, $secret !== '' ? $secret : null, $request->request->getBoolean('clear_secret'), $controlIds['control_id'], $controlIds['ca_control_id'], $controlIds['roles_control_id']);
        $this->auditLogger->logUpdate(
            entityType: 'Tenant',
            entityId: $tenant->getId(),
            oldValues: ['entra' => array_diff_key($current, ['has_secret' => true])],
            newValues: ['entra' => $stored],
            description: 'Entra evidence adapter settings updated',
        );
        $this->addFlash('success', 'entra.flash.saved');

        return $this->redirectToRoute('admin_settings_entra');
    }

    #[Route('/run', name: 'admin_settings_entra_run', methods: ['POST'])]
    #[IsCsrfTokenValid('admin_settings_entra_run')]
    public function run(): Response
    {
        $outcome = $this->runner->run($this->tenant());
        $this->addFlash(in_array($outcome['status'], ['offered', 'unchanged'], true) ? 'success' : 'danger', 'entra.flash.run_' . $outcome['status']);

        return $this->redirectToRoute('admin_settings_entra');
    }

    private function tenant(): Tenant
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if (!$tenant instanceof Tenant) {
            throw $this->createNotFoundException('No organisation context.');
        }

        return $tenant;
    }
}
