<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\InPageFormTrait;
use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\DoraDataFlow;
use App\Form\DoraDataFlowType;
use App\Repository\DoraDataFlowRepository;
use App\Service\ModuleConfigurationService;
use App\Util\ListQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Entity\User;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * CRUD controller for {@see DoraDataFlow} — DORA RoI Art. 28 RT_03 data-flows.
 *
 * Module-gated on `nis2_dora` via {@see ModuleGatedControllerTrait}. Every
 * action redirects to the dashboard with a flash when the module is
 * inactive — the entity is regulator-specific and has no value outside
 * DORA scope.
 *
 * Routes are non-locale-prefixed under /dora/data-flow/ to mirror the
 * existing `/dora/*` family ({@see DoraComplianceController},
 * {@see \App\Controller\Authority\DoraRoiController}). All routes are POST-protected for
 * mutations and CSRF-token-validated.
 */
class DoraDataFlowController extends AbstractController
{
    use ModuleGatedControllerTrait;
    use InPageFormTrait;

    public function __construct(
        private readonly DoraDataFlowRepository $dataFlowRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
        private readonly ModuleConfigurationService $moduleService,
    ) {
    }

    #[Route('/dora/data-flow', name: 'app_dora_data_flow_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $tenant = $this->security->getUser()?->getTenant();

        return $this->render('dora_data_flow/index.html.twig', [
            // Search covers supplier and country; the JSON data categories are not searched in SQL.
            'page' => ListQuery::of($this->dataFlowRepository->createQueryBuilder('df')
                ->leftJoin('df.supplier', 's')
                ->addSelect('s')
                ->orderBy('s.name', \SortDirection::Ascending)
                ->addOrderBy('df.direction', \SortDirection::Ascending)
                ->addOrderBy('df.id', \SortDirection::Ascending))
                ->tenants($tenant !== null ? [$tenant] : [])
                ->search($request, ['s.name', 'df.receivingCountry'])
                ->page($request),
        ]);
    }

    #[Route('/dora/data-flow/new', name: 'app_dora_data_flow_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $flow = new DoraDataFlow();
        $user = $this->security->getUser();
        if ($user instanceof User && $user->getTenant() !== null) {
            $flow->setTenant($user->getTenant());
        }

        $form = $this->createForm(DoraDataFlowType::class, $flow);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($flow);
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('dora_data_flow.success.created', [], 'dora_data_flow')
            );

            if ($this->isTurboFrameRequest($request)) {
                return $this->doraDataFlowStreamSave($flow, isNew: true);
            }

            return $this->redirectToRoute('app_dora_data_flow_show', ['id' => $flow->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('dora_data_flow/_form_modal.html.twig', [
                'flow' => $flow,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('dora_data_flow/new.html.twig', [
            'flow' => $flow,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/dora/data-flow/{id}', name: 'app_dora_data_flow_show', requirements: ['id' => '\d+'], methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function show(Request $request, DoraDataFlow $flow): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('dora_data_flow/_detail_modal.html.twig', [
                'flow' => $flow,
            ]);
        }

        return $this->render('dora_data_flow/show.html.twig', [
            'flow' => $flow,
        ]);
    }

    #[Route('/dora/data-flow/{id}/edit', name: 'app_dora_data_flow_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_MANAGER')]
    public function edit(Request $request, DoraDataFlow $flow): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        $form = $this->createForm(DoraDataFlowType::class, $flow);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('dora_data_flow.success.updated', [], 'dora_data_flow')
            );

            if ($this->isTurboFrameRequest($request)) {
                return $this->doraDataFlowStreamSave($flow, isNew: false);
            }

            return $this->redirectToRoute('app_dora_data_flow_show', ['id' => $flow->getId()]);
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        if ($this->isTurboFrameRequest($request)) {
            return $this->render('dora_data_flow/_form_modal.html.twig', [
                'flow' => $flow,
                'form' => $form,
            ], new Response(status: $status));
        }

        return $this->render('dora_data_flow/edit.html.twig', [
            'flow' => $flow,
            'form' => $form,
        ], new Response(status: $status));
    }

    /** Turbo Stream after a successful in-modal DoraDataFlow save (row replace/append). */
    private function doraDataFlowStreamSave(DoraDataFlow $flow, bool $isNew): Response
    {
        return $this->render('dora_data_flow/_stream_save.html.twig', [
            'flow' => $flow,
            'is_new' => $isNew,
        ], new Response(headers: ['Content-Type' => 'text/vnd.turbo-stream.html']));
    }

    #[Route('/dora/data-flow/{id}/delete', name: 'app_dora_data_flow_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_ADMIN')]
    public function delete(Request $request, DoraDataFlow $flow): Response
    {
        if ($redirect = $this->checkModuleActive('nis2_dora')) {
            return $redirect;
        }

        if ($this->isCsrfTokenValid('delete' . $flow->getId(), (string) $request->request->get('_token'))) {
            $this->entityManager->remove($flow);
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('dora_data_flow.success.deleted', [], 'dora_data_flow')
            );
        }

        return $this->redirectToRoute('app_dora_data_flow_index');
    }
}
