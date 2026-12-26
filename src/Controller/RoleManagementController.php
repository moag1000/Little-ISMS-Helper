<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Permission;
use DateTimeImmutable;
use App\Entity\Role;
use App\Entity\User;
use App\Util\ListPage;
use App\Form\RoleType;
use App\Repository\RoleRepository;
use App\Repository\PermissionRepository;
use App\Security\RoleNames;
use App\Service\User\UserListScope;
use App\Service\AuditLogger;
use App\Security\Voter\RoleVoter;
use App\Security\Voter\UserVoter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class RoleManagementController extends AbstractController
{
    #[Route('/admin/roles', name: 'role_management_index', methods: ['GET'])]
    #[IsGranted(RoleVoter::VIEW)]
    public function index(Request $request, RoleRepository $roleRepository, UserListScope $userListScope): Response
    {
        $roles = $roleRepository->getRolesWithUserCount();

        // Roles are global: count only the accounts the actor may see (the user list's scope). System roles sit in the
        // account's role field, custom ones in its role assignments; User::getRoles() reads both.
        $holdersByRole = [];
        foreach ($userListScope->visibleUsers() as $holder) {
            foreach ($holder->getRoles() as $roleName) {
                $holdersByRole[$roleName] = ($holdersByRole[$roleName] ?? 0) + 1;
            }
        }
        $visibleHolderCounts = [];
        foreach ($roles as $role) {
            $visibleHolderCounts[$role->getId()] = $holdersByRole[$role->getName()] ?? 0;
        }

        return $this->render('role_management/index.html.twig', [
            'page' => ListPage::fromRequest( // @bounded-load: global role catalogue
                $roles,
                $request,
                static fn (Role $r): array => [$r->getName(), $r->getDescription()],
            ),
            'visible_holder_counts' => $visibleHolderCounts,
            'system_count' => count(array_filter($roles, static fn (Role $r): bool => $r->isSystemRole())),
            'role_count' => count($roles),
        ]);
    }
    #[Route('/admin/roles/new', name: 'role_management_new', methods: ['GET', 'POST'])]
    #[IsGranted(RoleVoter::CREATE)]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        PermissionRepository $permissionRepository,
        TranslatorInterface $translator,
        AuditLogger $auditLogger,
    ): Response {

        $role = new Role();
        $form = $this->createForm(RoleType::class, $role);
        $permissions = $permissionRepository->findAllGroupedByCategory();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($role);
            $entityManager->flush();
            $this->auditRole($auditLogger, 'create', $role, [], $this->snapshot($role));

            $this->addFlash('success', $translator->trans('role.success.created', [], 'messages'));

            return $this->redirectToRoute('role_management_index');
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('role_management/new.html.twig', [
            'role' => $role,
            'form' => $form,
            'permissions' => $permissions,
        ], new Response(status: $status));
    }
    #[Route('/admin/roles/compare', name: 'role_management_compare', methods: ['GET'])]
    #[IsGranted(RoleVoter::VIEW)]
    public function compare(
        Request $request,
        RoleRepository $roleRepository,
        PermissionRepository $permissionRepository
    ): Response {
        $roleIds = $request->query->all('roles') ?? [];
        $roles = [];

        foreach ($roleIds as $roleId) {
            $role = $roleRepository->findWithPermissions((int) $roleId);
            if ($role instanceof Role) {
                $roles[] = $role;
            }
        }

        // Get all permissions grouped by category for the comparison matrix
        $allPermissions = $permissionRepository->findAllGroupedByCategory();
        $allRoles = $roleRepository->findAll(); // @bounded-load: global role catalogue

        // Build comparison matrix
        $comparisonMatrix = [];
        foreach ($allPermissions as $category => $permissions) {
            foreach ($permissions as $permission) {
                $permissionId = $permission->getId();
                $comparisonMatrix[$permissionId] = [
                    'permission' => $permission,
                    'category' => $category,
                    'roles' => [],
                ];

                foreach ($roles as $role) {
                    $hasPermission = false;
                    foreach ($role->getPermissions() as $rolePermission) {
                        if ($rolePermission->getId() === $permissionId) {
                            $hasPermission = true;
                            break;
                        }
                    }
                    $comparisonMatrix[$permissionId]['roles'][$role->getId()] = $hasPermission;
                }
            }
        }

        return $this->render('role_management/compare.html.twig', [
            'roles' => $roles,
            'all_roles' => $allRoles,
            'comparison_matrix' => $comparisonMatrix,
            'selected_role_ids' => $roleIds,
        ]);
    }
    #[Route('/admin/roles/templates', name: 'role_management_templates', methods: ['GET', 'POST'])]
    #[IsGranted(RoleVoter::CREATE)]
    public function templates(
        Request $request,
        EntityManagerInterface $entityManager,
        PermissionRepository $permissionRepository,
        TranslatorInterface $translator,
        AuditLogger $auditLogger,
    ): Response {

        // Define role templates
        $templates = $this->getRoleTemplates($translator);

        // Handle template application
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('role_template_apply', $request->request->getString('_token'))) {
                $this->addFlash('danger', $translator->trans('common.csrf_error', [], 'messages'));
                return $this->redirectToRoute('role_management_templates');
            }

            $templateKey = $request->request->get('template');
            $customName = $request->request->get('custom_name');
            $customName = is_string($customName) ? trim($customName) : '';

            if (is_string($templateKey) && isset($templates[$templateKey])) {
                $template = $templates[$templateKey];
                $roleName = $customName !== '' ? $customName : $template['name'];

                // Security hotfix: no custom role may carry a reserved Symfony role name.
                if (RoleNames::isReserved($roleName)) {
                    $this->addFlash('danger', $translator->trans('role.validation.name_reserved', [], 'validators'));
                    return $this->redirectToRoute('role_management_templates');
                }

                // Role.name is unique: report a duplicate instead of a constraint-violation 500.
                if ($entityManager->getRepository(Role::class)->findOneBy(['name' => $roleName]) !== null) {
                    $this->addFlash('danger', $translator->trans('role.validation.name_unique', [], 'validators'));
                    return $this->redirectToRoute('role_management_templates');
                }

                $role = new Role();
                $role->setName(mb_substr($roleName, 0, 100));
                $role->setDescription($template['description']);
                $role->setIsSystemRole(false);

                // Add permissions based on template
                foreach ($template['permissions'] as $permissionName) {
                    $permission = $permissionRepository->findByName($permissionName);
                    if ($permission instanceof Permission) {
                        $role->addPermission($permission);
                    }
                }

                $entityManager->persist($role);
                $entityManager->flush();
                $this->auditRole($auditLogger, 'create', $role, [], $this->snapshot($role));

                $this->addFlash('success', $translator->trans('role.success.created_from_template', [
                    '%role%' => $role->getName(),
                ], 'messages'));

                return $this->redirectToRoute('role_management_show', ['id' => $role->getId()]);
            }
        }

        return $this->render('role_management/templates.html.twig', [
            'templates' => $templates,
        ]);
    }
    #[Route('/admin/roles/{id}', name: 'role_management_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function show(Role $role, RoleRepository $roleRepository): Response
    {
        $this->denyAccessUnlessGranted(RoleVoter::VIEW, $role);

        $role = $roleRepository->findWithPermissions($role->getId());
        $visibleHolders = $role instanceof Role ? $this->visibleHolders($role) : [];

        return $this->render('role_management/show.html.twig', [
            'role' => $role,
            // Security hotfix: never expose holders of other organisations.
            'visible_holders' => $visibleHolders,
            'hidden_holder_count' => $role instanceof Role ? $role->getUsers()->count() - count($visibleHolders) : 0,
        ]);
    }
    #[Route('/admin/roles/{id}/edit', name: 'role_management_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function edit(
        Role $role,
        Request $request,
        EntityManagerInterface $entityManager,
        PermissionRepository $permissionRepository,
        TranslatorInterface $translator,
        AuditLogger $auditLogger,
    ): Response {
        $this->denyRoleChangeUnlessGranted(RoleVoter::EDIT, $role, $translator);

        $before = $this->snapshot($role);
        $form = $this->createForm(RoleType::class, $role);
        $permissions = $permissionRepository->findAllGroupedByCategory();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Only allow changing system role flag for non-system roles
            if ($role->isSystemRole() && $form->get('isSystemRole')->getData() === false) {
                $role->setIsSystemRole(true);
            }

            $role->setUpdatedAt(new DateTimeImmutable());
            $entityManager->flush();
            $this->auditRole($auditLogger, 'update', $role, $before, $this->snapshot($role));

            $this->addFlash('success', $translator->trans('role.success.updated', [], 'messages'));

            return $this->redirectToRoute('role_management_show', ['id' => $role->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('role_management/edit.html.twig', [
            'role' => $role,
            'form' => $form,
            'permissions' => $permissions,
        ], new Response(status: $status));
    }
    #[Route('/admin/roles/{id}/delete', name: 'role_management_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(
        Role $role,
        Request $request,
        EntityManagerInterface $entityManager,
        TranslatorInterface $translator,
        AuditLogger $auditLogger,
    ): Response {
        $this->denyRoleChangeUnlessGranted(RoleVoter::DELETE, $role, $translator);

        if ($this->isCsrfTokenValid('delete' . $role->getId(), $request->request->getString('_token'))) {
            $before = $this->snapshot($role);
            $roleId = $role->getId();
            $entityManager->remove($role);
            $entityManager->flush();
            $auditLogger->logDelete('Role', $roleId, $before, sprintf('Role "%s" deleted', $before['name']));

            $this->addFlash('success', $translator->trans('role.success.deleted', [], 'messages'));
        }

        return $this->redirectToRoute('role_management_index');
    }
    /**
     * Name, description and the NAMES of the permissions: what the audit entry of a rights change shows (S46, AL-26).
     *
     * @return array{name: string, description: string, system: bool, permissions: list<string>}
     */
    private function snapshot(Role $role): array
    {
        $names = array_map(static fn (Permission $p): string => (string) $p->getName(), $role->getPermissions()->toArray());
        sort($names);

        return [
            'name' => (string) $role->getName(),
            'description' => (string) $role->getDescription(),
            'system' => $role->isSystemRole(),
            'permissions' => $names,
        ];
    }

    /**
     * @param array<string, mixed> $before
     * @param array<string, mixed> $after
     */
    private function auditRole(AuditLogger $auditLogger, string $action, Role $role, array $before, array $after): void
    {
        $description = sprintf('Role "%s" %s', (string) $role->getName(), $action === 'create' ? 'created' : 'changed');
        if ($action === 'create') {
            $auditLogger->logCreate('Role', $role->getId(), $after, $description);
        } else {
            $auditLogger->logUpdate('Role', $role->getId(), $before, $after, $description);
        }
    }

    /**
     * Security hotfix: custom roles are global, so their holder list spans
     * all tenants. Only holders the actor may VIEW (UserVoter) are exposed.
     *
     * @return list<User>
     */
    private function visibleHolders(Role $role): array
    {
        return array_values(array_filter(
            $role->getUsers()->toArray(),
            fn (User $holder): bool => $this->isGranted(UserVoter::VIEW, $holder),
        ));
    }

    /**
     * 403 for a denied role EDIT/DELETE; a specific flash when the voter denied
     * because the role is global (system role / holders outside the actor's
     * scope), a generic one otherwise.
     */
    private function denyRoleChangeUnlessGranted(string $attribute, Role $role, TranslatorInterface $translator): void
    {
        $decision = $this->getAccessDecision($attribute, $role);
        if ($decision->isGranted) {
            return;
        }

        $outOfScope = false;
        foreach ($decision->votes as $vote) {
            $outOfScope = $outOfScope || in_array(RoleVoter::REASON_OUT_OF_SCOPE, $vote->reasons, true);
        }
        $this->addFlash('danger', $translator->trans(
            $outOfScope ? 'role_management.error.not_modifiable' : 'role_management.error.access_denied',
            [],
            'role_management',
        ));

        throw $this->createAccessDeniedException($decision->getMessage());
    }

    /**
     * Define role templates with predefined permissions
     */
    private function getRoleTemplates(TranslatorInterface $translator): array
    {
        return [
            'auditor' => [
                'name' => $translator->trans('role.templates.auditor.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.auditor.description', [], 'role_management'),
                'permissions' => [
                    'risk.view',
                    'asset.view',
                    'control.view',
                    'audit.view',
                    'incident.view',
                    'document.view',
                    'report.view',
                    'compliance.view',
                ],
            ],
            'risk_manager' => [
                'name' => $translator->trans('role.templates.risk_manager.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.risk_manager.description', [], 'role_management'),
                'permissions' => [
                    'risk.view',
                    'risk.create',
                    'risk.edit',
                    'risk.delete',
                    'asset.view',
                    'asset.create',
                    'asset.edit',
                    'control.view',
                    'control.create',
                    'control.edit',
                    'report.view',
                    'report.export',
                ],
            ],
            'compliance_officer' => [
                'name' => $translator->trans('role.templates.compliance_officer.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.compliance_officer.description', [], 'role_management'),
                'permissions' => [
                    'compliance.view',
                    'compliance.create',
                    'compliance.edit',
                    'audit.view',
                    'audit.create',
                    'audit.edit',
                    'control.view',
                    'control.create',
                    'control.edit',
                    'document.view',
                    'document.create',
                    'document.edit',
                    'report.view',
                    'report.export',
                ],
            ],
            'incident_manager' => [
                'name' => $translator->trans('role.templates.incident_manager.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.incident_manager.description', [], 'role_management'),
                'permissions' => [
                    'incident.view',
                    'incident.create',
                    'incident.edit',
                    'incident.delete',
                    'asset.view',
                    'control.view',
                    'report.view',
                    'report.export',
                ],
            ],
            'asset_manager' => [
                'name' => $translator->trans('role.templates.asset_manager.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.asset_manager.description', [], 'role_management'),
                'permissions' => [
                    'asset.view',
                    'asset.create',
                    'asset.edit',
                    'asset.delete',
                    'license.view',
                    'license.create',
                    'license.edit',
                    'document.view',
                    'report.view',
                ],
            ],
            'readonly' => [
                'name' => $translator->trans('role.templates.readonly.name', [], 'role_management'),
                'description' => $translator->trans('role.templates.readonly.description', [], 'role_management'),
                'permissions' => [
                    'dashboard.view',
                    'risk.view',
                    'asset.view',
                    'incident.view',
                    'document.view',
                ],
            ],
        ];
    }
}
