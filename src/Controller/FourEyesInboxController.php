<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\FourEyesApprovalRequest;
use App\Entity\User;
use App\Repository\FourEyesApprovalRequestRepository;
use App\Security\Voter\RecordResponsibleVoter;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

// @no-methods-required — class-level path prefix, methods declared per action
#[Route('/four-eyes/inbox', name: 'app_four_eyes_inbox')]
// ROLE_USER: a designated approver (e.g. top management) is not always a
// manager; they only see the requests they are responsible for.
#[IsGranted('ROLE_USER')]
final class FourEyesInboxController extends AbstractController
{
    public function __construct(
        private readonly FourEyesApprovalRequestRepository $repository,
        private readonly TenantContext $tenantContext,
        private readonly \App\Lifecycle\FourEyes\CountersignDecisions $countersign,
    ) {
    }

    public function __invoke(): Response
    {
        $tenant = $this->tenantContext->getCurrentTenant();
        if ($tenant === null) {
            throw $this->createNotFoundException();
        }
        /** @var User $user */
        $user = $this->getUser();

        // #1656: the buttons belong to people who may really confirm (not the requester, the named person, the role
        // the step asks); the requester sees their own requests as waiting.
        $confirmable = array_values(array_filter(
            $this->repository->findPendingFor($user, $tenant),
            fn (FourEyesApprovalRequest $r): bool => $this->countersign->mayConfirm($r, $user)
                && ($this->isGranted('ROLE_MANAGER') || $this->isGranted(RecordResponsibleVoter::RESPONSIBLE, $r)),
        ));

        return $this->render('four_eyes/inbox.html.twig', [
            'requests' => array_map(fn (FourEyesApprovalRequest $r): array => $this->row($r), $confirmable),
            'own' => array_map(fn (FourEyesApprovalRequest $r): array => $this->row($r), $this->repository->findPendingOwn($user, $tenant)),
        ]);
    }

    /** @return array{request: FourEyesApprovalRequest, view: ?array<string, mixed>} */
    private function row(FourEyesApprovalRequest $r): array
    {
        return [
            'request' => $r,
            'view' => $r->getActionType() === FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION ? $this->countersign->describe($r) : null,
        ];
    }
}
