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
        self::assertSame('user_management_index', $source->linkOf($item)->route);
        self::assertSame('privacy', $source->requiredModule());
        self::assertTrue($source->supports($item));
        self::assertFalse($source->supports(new \stdClass()));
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
