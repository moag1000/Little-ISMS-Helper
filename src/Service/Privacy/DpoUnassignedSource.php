<?php

declare(strict_types=1);

namespace App\Service\Privacy;

use App\Entity\Tenant;
use App\Service\Deadline\DeadlineProfile;
use App\Service\Deadline\DeadlineSource;
use App\Service\Deadline\RecordLink;
use App\Service\Responsibility\Responsibility;
use App\Service\Responsibility\ResponsibilityResolver;
use DateTimeInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * "Kein DSB bestellt": nobody in the organisation holds ROLE_DPO, so the steps reserved
 * for the data protection officer (breach review, DPIA, data subject requests; GDPR Art. 37–39,
 * BDSG § 38) reach no one who may take them — the 72 h breach mail still goes to CISO and
 * top management ({@see \App\Service\IncidentEscalationWorkflowService}). Admins assign the
 * role (user management) or state why no DPO has to be appointed (organisation settings); admins do not inherit ROLE_DPO and are not asked to act in its
 * place. Ends on its own once the role is held. Sibling of {@see \App\Service\ManagementDecision\BoardUnassignedSource}.
 */
final class DpoUnassignedSource implements DeadlineSource
{
    public function __construct(
        // Lazy: the resolver collects every deadline source, this one included.
        #[Autowire(lazy: true)]
        private readonly ResponsibilityResolver $responsibility,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function slug(): string
    {
        return 'dpo_unassigned';
    }

    public function label(): string
    {
        return 'Kein DSB bestellt';
    }

    public function requiredModule(): string
    {
        return 'privacy';
    }

    /** @return list<DpoUnassigned> */
    public function findOpen(Tenant $tenant): iterable
    {
        // A reason why no DPO has to be appointed (BDSG § 38), confirmed within a year, ends the entry;
        // after a year it comes back so the reason is looked at again.
        if ($tenant->isDpoNotRequiredCurrent(new \DateTimeImmutable('today'))) {
            return [];
        }

        return $this->responsibility->usersHolding($tenant, 'ROLE_DPO') === [] ? [new DpoUnassigned($tenant)] : [];
    }

    public function dueDateOf(object $item): ?DateTimeInterface
    {
        return null;
    }

    public function titleOf(object $item): string
    {
        return $this->translator->trans('my_day.dpo_unassigned_title', [], 'my_day');
    }

    public function isCompleted(object $item): bool
    {
        return false;
    }

    public function refId(object $item): int
    {
        assert($item instanceof DpoUnassigned);

        return (int) $item->tenant->getId();
    }

    public function supports(object $item): bool
    {
        return $item instanceof DpoUnassigned;
    }

    public function responsibleOf(object $item): Responsibility
    {
        return Responsibility::roles('ROLE_ADMIN');
    }

    public function linkOf(object $item): RecordLink
    {
        return new RecordLink('admin_tenant_compliance_settings_current', []);
    }

    public function profile(): DeadlineProfile
    {
        return new DeadlineProfile(bucket: 'privacy_dpo_unassigned', leadDays: null, normReference: 'DSGVO Art. 37 / BDSG § 38');
    }
}
