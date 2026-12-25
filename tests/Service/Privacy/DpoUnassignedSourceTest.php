<?php

declare(strict_types=1);

namespace App\Tests\Service\Privacy;

use App\Entity\Tenant;
use App\Entity\User;
use App\Service\Privacy\DpoUnassignedSource;
use App\Service\Responsibility\ResponsibilityResolver;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/** Nobody holds ROLE_DPO → admins get a duty (they assign the role), nobody acts in the DPO's place. */
final class DpoUnassignedSourceTest extends TestCase
{
    #[Test]
    public function oneDutyWhileNobodyHoldsTheDpoRole(): void
    {
        $tenant = new Tenant();

        self::assertCount(1, [...$this->source([])->findOpen($tenant)]);
        self::assertCount(0, [...$this->source([new User()])->findOpen($tenant)]);
    }

    #[Test]
    public function adminsAssignTheRoleAndDoNotActInItsPlace(): void
    {
        $source = $this->source([]);
        $item = [...$source->findOpen(new Tenant())][0];
        $responsibility = $source->responsibleOf($item);

        self::assertSame(['ROLE_ADMIN'], $responsibility->roles);
        self::assertSame('admin_tenant_compliance_settings_current', $source->linkOf($item)->route);
        self::assertSame('privacy', $source->requiredModule());
        self::assertTrue($source->supports($item));
        self::assertFalse($source->supports(new \stdClass()));
    }

    #[Test]
    public function aStatedReasonWhyNoDpoIsNeededEndsTheDutyForAYearAndThenReturns(): void
    {
        $source = $this->source([]);
        $tenant = (new Tenant())->setDpoNotRequiredReason('Weniger als 20 Personen, keine DSFA-Pflicht');

        self::assertCount(0, [...$source->findOpen($tenant)], 'a fresh reason replaces the appointment');

        $old = (new Tenant())->setSettings(['privacy' => ['dpo_not_required' => [
            'reason' => 'Weniger als 20 Personen',
            'confirmed_at' => (new \DateTimeImmutable('-13 months'))->format('Y-m-d'),
        ]]]);
        self::assertCount(1, [...$source->findOpen($old)], 'after a year it is put before the administrator again');

        $old->setDpoNotRequiredReconfirmed(true);
        self::assertCount(0, [...$source->findOpen($old)], 'confirming the reason again settles it for another year');

        self::assertCount(1, [...$source->findOpen((new Tenant())->setDpoNotRequiredReason('  '))], 'an empty reason is no reason');
    }

    /** @param list<User> $holders */
    private function source(array $holders): DpoUnassignedSource
    {
        $resolver = $this->createStub(ResponsibilityResolver::class);
        $resolver->method('usersHolding')->willReturn($holders);
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        return new DpoUnassignedSource($resolver, $translator);
    }
}
