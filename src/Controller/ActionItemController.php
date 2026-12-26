<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Trait\ModuleGatedControllerTrait;
use App\Entity\ActionItem;
use App\Form\ActionItemType;
use App\Repository\ActionItemRepository;
use App\Security\Voter\RecordResponsibleVoter;
use App\Service\ModuleConfigurationService;
use App\Service\Planning\ActionItemStatusService;
use App\Service\Planning\InvalidActionItemTransitionException;
use App\Util\ListQuery;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\ExpressionLanguage\Expression;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

class ActionItemController extends AbstractController
{
    use ModuleGatedControllerTrait;

    public function __construct(
        private readonly ActionItemRepository $actionItemRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly TranslatorInterface $translator,
        private readonly Security $security,
        private readonly ActionItemStatusService $statusService,
        private readonly ModuleConfigurationService $moduleService,
    ) {
    }

    #[Route('/planning/measures', name: 'app_planning_action_item_index', methods: ['GET'])]
    #[IsGranted('ROLE_USER')]
    public function index(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('resource_planning')) {
            return $redirect;
        }

        $user   = $this->security->getUser();
        $tenant = $user?->getTenant();

        $filter = $request->query->getString('filter', 'all');
        if (!in_array($filter, ['all', 'open', 'due', 'recurring'], true)) {
            $filter = 'all';
        }

        $list = ListQuery::of(
            $this->actionItemRepository->createQueryBuilder('a')->orderBy('a.dueDate', \SortDirection::Ascending),
        )->tenants($tenant === null ? [] : [$tenant]);

        if ($filter === 'open' || $filter === 'due') {
            $list->notIn('a.status', [ActionItem::STATUS_DONE, ActionItem::STATUS_DISMISSED]);
        }
        if ($filter === 'due') {
            $list->where('a.dueDate IS NOT NULL AND a.dueDate <= :cutoff', ['cutoff' => new DateTimeImmutable('+14 days')]);
        } elseif ($filter === 'recurring') {
            $list->where('a.recurrenceMonths IS NOT NULL');
        }

        $overdueCount = $list->countWhere(
            'a.dueDate IS NOT NULL AND a.dueDate < :now AND a.status IN (:overdueStatus)',
            ['now' => new DateTimeImmutable(), 'overdueStatus' => ['open', 'planned', 'in_progress']],
        );

        $page = $list->leftJoin('a.roadmapTask', 'rt')->search($request, ['a.title', 'rt.name'])->page($request);

        /** @var array<int, list<string>> $transitions */
        $transitions = [];
        foreach ($page->items as $item) {
            if ($item->getId() !== null) {
                $transitions[$item->getId()] = $this->statusService->allowedTargets($item);
            }
        }

        return $this->render('planning/action_item/index.html.twig', [
            'page'          => $page,
            'filter'        => $filter,
            'transitions'   => $transitions,
            'overdue_count' => $overdueCount,
        ]);
    }

    #[Route('/planning/measures/new', name: 'app_planning_action_item_new', methods: ['GET', 'POST'])]
    #[IsGranted('ROLE_USER')]
    public function new(Request $request): Response
    {
        if ($redirect = $this->checkModuleActive('resource_planning')) {
            return $redirect;
        }

        $item   = new ActionItem();
        $tenant = $this->security->getUser()?->getTenant();
        if ($tenant !== null) {
            $item->setTenant($tenant);
        }
        $item->setOrigin(ActionItem::ORIGIN_INTERNAL);

        $form = $this->createForm(ActionItemType::class, $item);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($item);
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('planning.action_item.success.created', [], 'planning'),
            );

            return $this->redirectToRoute('app_planning_action_item_index');
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('planning/action_item/new.html.twig', [
            'item' => $item,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/planning/measures/{id}/edit', name: 'app_planning_action_item_edit', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::EDIT_OR_RESPONSIBLE), 'actionItem')]
    public function edit(Request $request, ActionItem $actionItem): Response
    {
        if ($redirect = $this->checkModuleActive('resource_planning')) {
            return $redirect;
        }

        $form = $this->createForm(ActionItemType::class, $actionItem);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $actionItem->setUpdatedAt(new DateTimeImmutable());
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('planning.action_item.success.updated', [], 'planning'),
            );

            return $this->redirectToRoute('app_planning_action_item_index');
        }

        $status = ($form->isSubmitted() && !$form->isValid())
            ? Response::HTTP_UNPROCESSABLE_ENTITY
            : Response::HTTP_OK;

        return $this->render('planning/action_item/edit.html.twig', [
            'item' => $actionItem,
            'form' => $form,
        ], new Response(status: $status));
    }

    #[Route('/planning/measures/{id}/delete', name: 'app_planning_action_item_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted('delete', 'actionItem')]
    public function delete(Request $request, ActionItem $actionItem): Response
    {
        if ($redirect = $this->checkModuleActive('resource_planning')) {
            return $redirect;
        }

        if ($this->isCsrfTokenValid('delete'.$actionItem->getId(), $request->request->getString('_token'))) {
            $this->entityManager->remove($actionItem);
            $this->entityManager->flush();

            $this->addFlash(
                'success',
                $this->translator->trans('planning.action_item.success.deleted', [], 'planning'),
            );
        }

        return $this->redirectToRoute('app_planning_action_item_index');
    }

    #[Route('/planning/measures/{id}/transition', name: 'app_planning_action_item_transition', requirements: ['id' => '\d+'], methods: ['POST'])]
    #[IsGranted(new Expression(RecordResponsibleVoter::EDIT_OR_RESPONSIBLE), 'actionItem')]
    public function transition(Request $request, ActionItem $actionItem): Response
    {
        if ($redirect = $this->checkModuleActive('resource_planning')) {
            return $redirect;
        }

        if (!$this->isCsrfTokenValid('transition'.$actionItem->getId(), $request->request->getString('_token'))) {
            $this->addFlash(
                'error',
                $this->translator->trans('planning.action_item.error.invalid_transition', [], 'planning'),
            );

            return $this->redirectToRoute('app_planning_action_item_index');
        }

        $to     = (string) $request->request->get('to', '');
        $reason = $request->request->get('reason');
        $reason = is_string($reason) && $reason !== '' ? $reason : null;

        /** @var \App\Entity\User $user */
        $user = $this->security->getUser();

        try {
            $this->statusService->transition($actionItem, $to, $user, $reason);
            $this->addFlash(
                'success',
                $this->translator->trans('planning.action_item.success.transitioned', [], 'planning'),
            );
        } catch (InvalidActionItemTransitionException) {
            $this->addFlash(
                'error',
                $this->translator->trans('planning.action_item.error.invalid_transition', [], 'planning'),
            );
        }

        return $this->redirectToRoute('app_planning_action_item_index');
    }
}
