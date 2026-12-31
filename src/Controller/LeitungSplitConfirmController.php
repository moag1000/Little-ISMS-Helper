<?php

declare(strict_types=1);

namespace App\Controller;

use App\AlvaHint\Rule\Global\LeitungSelbstVergebenZweitesKontoRule;
use App\Entity\User;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The person who gave themselves the role Leitung as the only account (#1753) confirms that the split of tasks
 * stays as it is although more accounts joined (#1758). Only for the own account; the confirmation is an audit event.
 */
final class LeitungSplitConfirmController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AuditLogger $auditLogger,
    ) {
    }

    #[Route('/leitung/aufteilung-bestaetigen', name: 'app_leitung_split_confirm', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User || !$this->isCsrfTokenValid(LeitungSelbstVergebenZweitesKontoRule::CSRF_INTENT, (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        // Nothing to confirm without a self-granted role that is still held: no state change on a stray POST.
        if ($user->getTopManagementSelfGrantedAt() !== null && $user->getTopManagementSplitConfirmedAt() === null && in_array('ROLE_TOP_MGMT', $user->getRoles(), true)) {
            $user->setTopManagementSplitConfirmedAt(new \DateTimeImmutable());
            $this->entityManager->flush();
            $this->auditLogger->logCustom(
                'user.top_management_split_confirmed',
                'User',
                $user->getId(),
                null,
                ['role' => 'ROLE_TOP_MGMT'],
                sprintf('%s confirmed that the split of tasks stays although more accounts joined', $user->getUserIdentifier()),
            );
        }

        return $this->redirectToRoute('user_management_index');
    }
}
