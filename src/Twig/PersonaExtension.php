<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Security\Persona\Persona;
use App\Security\Persona\PersonaResolver;
use App\Service\Deadline\Source\ManagementTrainingSource;
use App\Service\GuidedTourService;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/**
 * Persona of the logged-in user for templates ({@see PersonaResolver}).
 *
 * - persona(): current Persona (preview included) or null
 * - persona_landing_route(): route the user lands on after login
 * - persona_tours(): tours for the tour menu, the suggested one first
 * - suggested_tour(): meta of the persona's tour until it is completed or dismissed
 * - top_management_unassigned(): the organisation of an admin or manager (ISB, CISO) has nobody with the
 *   Leitung role (ROLE_TOP_MGMT) — admins no longer inherit it, so approvals
 *   reserved for top management would wait for nobody
 * - board_training_due(): members of top management whose NIS-2 training (Art. 20 (2)) falls due
 *   within the reminder's lead time — the training list offers "Leitungsschulung zuweisen" then
 */
final readonly class PersonaExtension
{
    public function __construct(
        private PersonaResolver $personaResolver,
        private GuidedTourService $guidedTourService,
        private Security $security,
        private UserRepository $userRepository,
        private ?ManagementTrainingSource $managementTraining = null,
    ) {
    }

    #[AsTwigFunction('persona')]
    public function persona(): ?Persona
    {
        return $this->personaResolver->current();
    }

    #[AsTwigFunction('persona_landing_route')]
    public function landingRoute(): ?string
    {
        $user = $this->security->getUser();

        return $user === null ? null : $this->personaResolver->landingRouteFor($user);
    }

    /** @return list<string> */
    #[AsTwigFunction('persona_tours')]
    public function tours(): array
    {
        $user = $this->security->getUser();

        if ($user === null) {
            return [];
        }
        $tours = $this->personaResolver->toursFor($user);

        // Whoever owns a risk without a role of their own gets the risk owner tour offered; the menu has it too.
        return array_values(array_unique([$this->guidedTourService->autoDetectTour($user), ...$tours]));
    }

    /** @return array{id: string, label_key: string, description_key: string, step_count: int, walkable_count: int, duration_min: int}|null */
    #[AsTwigFunction('suggested_tour')]
    public function suggestedTour(): ?array
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return null;
        }
        $tour = $this->guidedTourService->autoDetectTour($user);

        return $user->isTourSettled($tour) ? null : $this->guidedTourService->metaFor($tour);
    }

    #[AsTwigFunction('top_management_unassigned')]
    public function topManagementUnassigned(): bool
    {
        $user = $this->security->getUser();
        // Admins assign the role; ISB and CISO (manager scope) prepare the board's decisions and are told too.
        if (!$user instanceof User || !$this->security->isGranted('ROLE_MANAGER')) {
            return false;
        }
        $tenant = $user->getTenant();

        // @role-lookup-ok: existence check for the "no top management" hint — no recipient
        return $tenant !== null && $this->userRepository->findByRoleInTenant('ROLE_TOP_MGMT', $tenant) === [];
    }

    #[AsTwigFunction('board_training_due')]
    public function boardTrainingDue(): int
    {
        $user = $this->security->getUser();
        $tenant = $user instanceof User ? $user->getTenant() : null;
        if ($tenant === null || $this->managementTraining === null || !$tenant->isNis2Regulated()) {
            return 0;
        }

        return count($this->managementTraining->dueSoon($tenant));
    }
}
