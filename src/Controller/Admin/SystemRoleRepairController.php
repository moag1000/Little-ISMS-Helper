<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\Setup\SystemRoleRepair;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Repair page for the system roles (#1755): missing standard permissions and accounts without the permission set
 * of the role they hold. Reading never changes anything; adding takes an explicit selection and widens access, so
 * it is for super administrators only (same scope as the rest of the repair pages) and is audited.
 */
#[IsGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP)]
final class SystemRoleRepairController extends AbstractController
{
    public const string CSRF = 'system_roles_repair';

    public function __construct(
        private readonly SystemRoleRepair $repair,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/admin/data-repair/system-roles', name: 'admin_data_repair_system_roles', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('admin/data_repair/system_roles.html.twig', ['report' => $this->repair->report(), 'sample' => SystemRoleRepair::SAMPLE]);
    }

    #[Route('/admin/data-repair/system-roles/apply', name: 'admin_data_repair_system_roles_apply', methods: ['POST'])]
    public function apply(Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('common.csrf_error', [], 'messages'));

            return $this->redirectToRoute('admin_data_repair_system_roles');
        }

        $permissions = array_values(array_filter((array) $request->request->all('permissions'), 'is_string'));
        $accounts = array_values(array_filter((array) $request->request->all('accounts'), 'is_string'));
        if ($permissions === [] && $accounts === []) {
            $this->addFlash('warning', $this->translator->trans('admin.system_roles.nothing_selected', [], 'admin'));

            return $this->redirectToRoute('admin_data_repair_system_roles');
        }

        $result = $this->repair->complete($permissions, $accounts);
        $this->addFlash('success', $this->translator->trans('admin.system_roles.done', [
            '%permissions%' => array_sum($result['permissions']),
            '%accounts%' => array_sum($result['accounts']),
        ], 'admin'));

        return $this->redirectToRoute('admin_data_repair_system_roles');
    }
}
