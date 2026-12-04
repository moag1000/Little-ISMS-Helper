<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\Trait\LocalizedFlashTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\IdentityProvider;
use App\Entity\IdentityProviderRoleMapping;
use App\Entity\SsoUserApproval;
use App\Entity\User;
use App\Form\IdentityProviderType;
use App\Repository\IdentityProviderRepository;
use App\Repository\IdentityProviderRoleMappingRepository;
use App\Repository\SsoUserApprovalRepository;
use App\Security\UserAdministrationGuard;
use App\Security\Voter\IdentityProviderVoter;
use App\Security\Voter\SsoConfigVoter;
use App\Security\Voter\TenantScopedAdminVoter;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\Sso\OidcAuthenticationFlow;
use App\Service\Sso\OidcDiscoveryService;
use App\Service\Sso\SsoAccountLinkPolicy;
use App\Service\Sso\SsoEnforcementExemptions;
use App\Service\Sso\SsoSecretEncryption;
use App\Service\TenantContext;
use App\Util\ListPage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SSO Identity-Provider admin controller.
 *
 * Role-Scope Architecture (spec
 * `docs/superpowers/specs/2026-05-18-role-scope-architecture.md`).
 *
 * Authorization model:
 *  - Class-level {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT} is the
 *    baseline fence — Tenant-Admins configure SSO inside their own tenant
 *    tree, SUPER_ADMIN transparently across any tenant.
 *  - Cross-tenant attempts (modify/review entities belonging to a different
 *    tenant) are rejected by passing the entity's tenant as the voter
 *    subject — replaces the previously duplicated inline
 *    `assertCanModify()` / `assertCanReview()` logic.
 *  - Global IdPs (tenant == null) require SUPER_ADMIN — the voter rejects
 *    `null` subjects for non-SUPER callers.
 */
// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/admin/sso', name: 'admin_sso_')]
#[IsGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT)]
final class SsoProviderController extends AbstractController
{
    use LocalizedFlashTrait;
    use ModuleGatedControllerTrait;

    protected function getFlashDomain(): string
    {
        return 'admin';
    }

    protected function getTranslator(): TranslatorInterface
    {
        return $this->translator;
    }

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly IdentityProviderRepository $repo,
        private readonly SsoUserApprovalRepository $approvalRepo,
        private readonly SsoSecretEncryption $secrets,
        private readonly OidcDiscoveryService $discovery,
        private readonly OidcAuthenticationFlow $flow,
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
        private readonly ModuleConfigurationService $moduleService,
        private readonly IdentityProviderRoleMappingRepository $roleMappingRepo,
        private readonly TranslatorInterface $translator,
        private readonly UserAdministrationGuard $userAdministrationGuard,
        private readonly SsoEnforcementExemptions $enforcementExemptions,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $providers = $this->isGranted('ROLE_SUPER_ADMIN')
            ? $this->repo->findBy([], ['tenant' => 'ASC', 'name' => 'ASC']) // @bounded-load: identity providers of the instance, a handful
            : $this->repo->findEnabledForTenant($this->tenantContext->getCurrentTenant());

        $pendingCount = count($this->approvalRepo->findPendingForTenant($this->tenantContext->getCurrentTenant()));

        $enabledCount = count(array_filter($providers, static fn (IdentityProvider $p): bool => $p->isEnabled()));

        return $this->render('admin/sso/index.html.twig', [
            'page' => ListPage::fromRequest( // @bounded-load: identity providers of the instance, a handful
                $providers,
                $request,
                static fn (IdentityProvider $p): array => [$p->getName(), $p->getSlug(), $p->getType()],
            ),
            'enabled_count' => $enabledCount,
            'disabled_count' => count($providers) - $enabledCount,
            'pending_count' => $pendingCount,
            'enforcement_exempt' => $this->enforcementExemptions->findVisible(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $provider = new IdentityProvider();
        if (!$this->isGranted('ROLE_SUPER_ADMIN')) {
            $provider->setTenant($this->tenantContext->getCurrentTenant());
        }

        return $this->handleForm($request, $provider, isNew: true);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function edit(IdentityProvider $provider, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanModify($provider);
        return $this->handleForm($request, $provider, isNew: false);
    }

    #[Route('/{id}/delete', name: 'delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_provider_delete')]
    public function delete(IdentityProvider $provider): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanModify($provider);
        $slug = (string) $provider->getSlug();
        $providerId = $provider->getId();
        $this->em->remove($provider);
        $this->em->flush();
        $this->audit->logCustom('sso.provider.delete', 'IdentityProvider', $providerId, null, ['slug' => $slug]);
        $this->flashSuccess('admin.sso_provider.success.deleted');

        return $this->redirectToRoute('admin_sso_index');
    }

    #[Route('/{id}/toggle', name: 'toggle', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_provider_toggle')]
    public function toggle(IdentityProvider $provider): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanModify($provider);
        $provider->setEnabled(!$provider->isEnabled());
        $this->em->flush();
        $this->audit->logCustom('sso.provider.toggle', 'IdentityProvider', $provider->getId(), null, [
            'slug' => $provider->getSlug(),
            'enabled' => $provider->isEnabled(),
        ]);

        return $this->redirectToRoute('admin_sso_index');
    }

    #[Route('/{id}/test', name: 'test', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_provider_test')]
    public function test(IdentityProvider $provider): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanModify($provider);
        try {
            $this->discovery->applyDiscoveryToProvider($provider);
            $this->em->flush();
            $this->addFlash('success', $this->translator->trans(
                'admin.sso_provider.success.discovery_ok',
                ['%name%' => $provider->getName()],
                'admin'
            ));
        } catch (\Throwable $e) {
            $this->addFlash('error', $this->translator->trans('admin.sso_provider.error.discovery_failed', ['%message%' => $e->getMessage()], 'admin'));
        }

        return $this->redirectToRoute('admin_sso_edit', ['id' => $provider->getId()]);
    }

    private function handleForm(Request $request, IdentityProvider $provider, bool $isNew): Response
    {
        $allowGlobal = $this->isGranted('ROLE_SUPER_ADMIN');
        $form = $this->createForm(IdentityProviderType::class, $provider, [
            'allow_global' => $allowGlobal,
            'scopes_initial' => $provider->getScopes(),
            'attribute_map_initial' => $provider->getAttributeMap(),
            'domain_bindings_initial' => $provider->getDomainBindings(),
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $scopesCsv = (string) $form->get('scopesCsv')->getData();
            $scopes = $this->parseList($scopesCsv);
            if ($scopes === []) {
                $scopes = ['openid', 'profile', 'email'];
            }
            $provider->setScopes($scopes);

            // Structured claim builder (JsonBuilderType) — decoded and
            // shape-validated. A field that was submitted empty clears the
            // mapping; a field absent from the request (partial/API post)
            // keeps the current one.
            $posted = $request->request->all($form->getName());
            if (array_key_exists('attributeMapJson', $posted)) {
                $attributeMap = $form->get('attributeMapJson')->getData();
                $provider->setAttributeMap(is_array($attributeMap) ? $attributeMap : []);
            }

            $bindingsCsv = (string) $form->get('domainBindingsCsv')->getData();
            $provider->setDomainBindings($this->parseList($bindingsCsv));

            $secretPlain = $form->get('clientSecretPlain')->getData();
            if (is_string($secretPlain) && $secretPlain !== '') {
                $provider->setClientSecretEncrypted($this->secrets->encrypt($secretPlain));
            }

            $this->em->persist($provider);
            $this->em->flush();
            $this->audit->logCustom(
                $isNew ? 'sso.provider.create' : 'sso.provider.update',
                'IdentityProvider',
                $provider->getId(),
                null,
                [
                    'slug' => $provider->getSlug(),
                    'tenant_id' => $provider->getTenant()?->getId(),
                ]
            );
            $this->addFlash('success', $this->translator->trans(
                $isNew ? 'admin.sso_provider.success.created' : 'admin.sso_provider.success.updated',
                [],
                'admin'
            ));

            return $this->redirectToRoute('admin_sso_edit', ['id' => $provider->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('admin/sso/form.html.twig', [
            'form' => $form->createView(),
            'provider' => $provider,
            'is_new' => $isNew,
            'ignored_privileged_roles' => $isNew ? [] : SsoAccountLinkPolicy::ignoredPrivilegedRoles(
                $provider,
                $this->roleMappingRepo->findActiveByProvider($provider),
            ),
        ], new Response(status: $status));
    }

    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(IdentityProvider $provider): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }
        $this->denyAccessUnlessGranted(IdentityProviderVoter::VIEW, $provider);

        $mappings   = $this->roleMappingRepo->findActiveByProvider($provider);

        return $this->render('admin/sso/show.html.twig', [
            'provider'    => $provider,
            'mappings'    => $mappings,
            'role_choices' => $this->userAdministrationGuard->ssoMappableRoles(),
            'ignored_privileged_roles' => SsoAccountLinkPolicy::ignoredPrivilegedRoles($provider, $mappings),
        ]);
    }

    #[Route('/{id}/role-mappings', name: 'role_mappings_save', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_role_mappings')]
    public function roleMappingsSave(IdentityProvider $provider, Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }
        $this->denyAccessUnlessGranted(SsoConfigVoter::CONFIGURE, $provider);

        $data   = $request->request->all('role_mappings') ?: [];

        // Roles only from the assignable list (S14): reserved, non-privileged
        // roles within the admin's own ceiling — no free text. Validate BEFORE
        // the existing mappings are removed, so a rejected save changes nothing.
        $assignable = $this->userAdministrationGuard->ssoMappableRoles();
        $forbidden = [];
        foreach ($data as $row) {
            $role = trim((string) ($row['assignedRole'] ?? ''));
            if ($role !== '' && !in_array($role, $assignable, true)) {
                $forbidden[] = $role;
            }
        }
        if ($forbidden !== []) {
            $this->flashError('admin.sso_provider.error.privileged_role_mapping', [
                '%roles%' => implode(', ', array_unique($forbidden)),
            ]);

            return $this->redirectToRoute('admin_sso_show', ['id' => $provider->getId()]);
        }

        // Remove all existing mappings, re-persist from submitted form data
        foreach ($provider->getRoleMappings() as $m) {
            $this->em->remove($m);
        }
        $this->em->flush();

        $tenant = $provider->getTenant();

        foreach ($data as $row) {
            $claimKey = trim((string) ($row['claimKey'] ?? ''));
            $role     = trim((string) ($row['assignedRole'] ?? ''));
            if ($claimKey === '' || $role === '') {
                continue;
            }
            $mapping = new IdentityProviderRoleMapping();
            $mapping->setIdentityProvider($provider);
            $mapping->setTenant($tenant);
            $mapping->setClaimKey($claimKey);
            $mapping->setClaimValueExpression(trim((string) ($row['claimValueExpression'] ?? '')));
            $mapping->setAssignedRole($role);
            $mapping->setPriority((int) ($row['priority'] ?? 0));
            $mapping->setIsActive(isset($row['isActive']) && $row['isActive'] !== '');
            $mapping->setAuditDescription(($row['auditDescription'] ?? '') !== '' ? (string) $row['auditDescription'] : null);
            $this->em->persist($mapping);
        }
        $this->em->flush();

        $this->audit->logCustom(
            AuditLogger::ACTION_SSO_CONFIG_CHANGED,
            'IdentityProvider',
            $provider->getId(),
            null,
            ['action' => 'role_mappings_saved', 'count' => count($data)],
        );

        $this->flashSuccess('admin.sso_provider.success.role_mappings_saved');

        return $this->redirectToRoute('admin_sso_show', ['id' => $provider->getId()]);
    }

    /** @return list<string> */
    private function parseList(string $csv): array
    {
        $parts = preg_split('/[\s,;]+/', $csv) ?: [];
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p !== '') {
                $out[] = $p;
            }
        }

        return $out;
    }

    /**
     * Tenant-scope guard for IdentityProvider mutations.
     *
     * Global IdPs (tenant == null) require SUPER_ADMIN, enforced via
     * {@see TenantScopedAdminVoter::ADMIN_GLOBAL_OP}. Tenant IdPs are
     * gated by {@see TenantScopedAdminVoter::ADMIN_OWN_TENANT} against
     * the provider's tenant — SUPER passes any, ROLE_ADMIN only within
     * its accessible tenant tree.
     */
    private function assertCanModify(IdentityProvider $provider): void
    {
        if ($provider->isGlobal()) {
            $this->denyAccessUnlessGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP);
            return;
        }
        $this->denyAccessUnlessGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT, $provider->getTenant());
    }

    // ----------------------------- Approval Queue --------------------------------

    #[Route('/approvals', name: 'approvals', methods: ['GET'])]
    public function approvals(): Response
    {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $tenant = $this->isGranted('ROLE_SUPER_ADMIN') ? null : $this->tenantContext->getCurrentTenant();
        $approvals = $tenant === null && $this->isGranted('ROLE_SUPER_ADMIN')
            ? $this->approvalRepo->findBy(['status' => SsoUserApproval::STATUS_PENDING], ['requestedAt' => 'DESC'])
            : $this->approvalRepo->findPendingForTenant($tenant);

        return $this->render('admin/sso/approvals.html.twig', [
            'approvals' => $approvals,
        ]);
    }

    #[Route('/approvals/{id}/approve', name: 'approval_approve', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_approval')]
    public function approve(
        SsoUserApproval $approval,
        #[CurrentUser] User $reviewer,
    ): Response {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanReview($approval);
        if (!$approval->isPending()) {
            $this->addFlash('warning', 'admin.sso_provider.error.approval_not_pending');

            return $this->redirectToRoute('admin_sso_approvals');
        }
        if ($this->em->getRepository(User::class)->findOneBy(['email' => $approval->getEmail()]) !== null) {
            $this->addFlash('error', $this->translator->trans(
                'admin.sso_provider.error.approval_user_exists',
                ['%email%' => $approval->getEmail()],
                'admin'
            ));

            return $this->redirectToRoute('admin_sso_approvals');
        }
        $user = $this->flow->provisionFromApproval($approval);
        $approval->setStatus(SsoUserApproval::STATUS_APPROVED);
        $approval->setReviewedBy($reviewer);
        $approval->setReviewedAt(new \DateTimeImmutable());
        $this->em->flush();
        $this->audit->logCustom('sso.approval.approve', 'SsoUserApproval', $approval->getId(), null, [
            'email' => $approval->getEmail(),
            'user_id' => $user->getId(),
        ]);
        $this->addFlash('success', $this->translator->trans(
            'admin.sso_provider.success.approval_approved',
            ['%email%' => $approval->getEmail()],
            'admin'
        ));

        return $this->redirectToRoute('admin_sso_approvals');
    }

    #[Route('/approvals/{id}/reject', name: 'approval_reject', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsCsrfTokenValid('sso_approval')]
    public function reject(
        SsoUserApproval $approval,
        Request $request,
        #[CurrentUser] User $reviewer,
    ): Response {
        if ($redirect = $this->checkModuleActive('authentication')) {
            return $redirect;
        }

        $this->assertCanReview($approval);
        if (!$approval->isPending()) {
            $this->addFlash('warning', 'admin.sso_provider.error.approval_not_pending');

            return $this->redirectToRoute('admin_sso_approvals');
        }
        $reason = trim((string) $request->request->get('reason', ''));
        $approval->setStatus(SsoUserApproval::STATUS_REJECTED);
        $approval->setRejectReason($reason !== '' ? $reason : null);
        $approval->setReviewedBy($reviewer);
        $approval->setReviewedAt(new \DateTimeImmutable());
        $this->em->flush();
        $this->audit->logCustom('sso.approval.reject', 'SsoUserApproval', $approval->getId(), null, [
            'email' => $approval->getEmail(),
        ]);
        $this->addFlash('success', $this->translator->trans(
            'admin.sso_provider.success.approval_rejected',
            ['%email%' => $approval->getEmail()],
            'admin'
        ));

        return $this->redirectToRoute('admin_sso_approvals');
    }

    /**
     * Tenant-scope guard for SSO user-approval mutations.
     *
     * Mirrors {@see self::assertCanModify()}: global-tenant approvals
     * require SUPER_ADMIN, tenant-scoped approvals require either
     * SUPER_ADMIN or ROLE_ADMIN with access to the approval's tenant.
     */
    private function assertCanReview(SsoUserApproval $approval): void
    {
        $tenant = $approval->getTenant();
        if ($tenant === null) {
            $this->denyAccessUnlessGranted(TenantScopedAdminVoter::ADMIN_GLOBAL_OP);
            return;
        }
        $this->denyAccessUnlessGranted(TenantScopedAdminVoter::ADMIN_OWN_TENANT, $tenant);
    }
}
