<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\GuidedTourService;
use App\Service\ModuleConfigurationService;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use App\Tests\Stub\PersonaResolverFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Unit-Tests für GuidedTourService (Sprint 13).
 */
#[AllowMockObjectsWithoutExpectations]
class GuidedTourServiceTest extends TestCase
{
    private function buildService(): GuidedTourService
    {
        return new GuidedTourService(PersonaResolverFactory::create());
    }

    /** @param list<string> $roles */
    private function user(array $roles): User
    {
        $user = new User();
        $user->setRoles($roles);

        return $user;
    }

    /** @return iterable<string, array{list<string>, string}> */
    public static function personaTours(): iterable
    {
        yield 'plain user' => [[], 'junior'];
        yield 'auditor' => [['ROLE_AUDITOR'], 'auditor'];
        yield 'function owner' => [['ROLE_FUNCTION_OWNER'], 'risk_owner'];
        yield 'compliance manager' => [['ROLE_COMPLIANCE_MANAGER'], 'cm'];
        yield 'isb' => [['ROLE_ISB'], 'isb'];
        // Manager is operational: ISB flow, not the CISO (exec) flow.
        yield 'manager' => [['ROLE_MANAGER'], 'isb'];
        // The role hierarchy gives every manager ROLE_AUDITOR — that must not
        // make them auditors (the old first-match bug).
        yield 'isb is no auditor' => [['ROLE_ISB', 'ROLE_AUDITOR'], 'isb'];
        yield 'admin' => [['ROLE_ADMIN'], 'ciso'];
        yield 'top management' => [['ROLE_TOP_MGMT'], 'board'];
        yield 'group ciso' => [['ROLE_GROUP_CISO'], 'board'];
        yield 'risk manager' => [['ROLE_RISK_MANAGER'], 'risk_manager'];
        yield 'bcm officer' => [['ROLE_BCM_OFFICER'], 'bcm'];
        yield 'dpo' => [['ROLE_DPO'], 'dpo'];
    }

    #[Test]
    public function aPlainUserWhoOwnsARiskGetsTheRiskOwnerTour(): void
    {
        $owner = $this->createStub(\App\Repository\RiskRepository::class);
        $owner->method('countOwnedBy')->willReturn(2);
        $service = new GuidedTourService(PersonaResolverFactory::create(), riskRepository: $owner);

        self::assertSame(GuidedTourService::TOUR_RISK_OWNER, $service->autoDetectTour($this->user([])));
        // Ownership never overrides an explicit persona role.
        self::assertSame('isb', $service->autoDetectTour($this->user(['ROLE_ISB'])));
    }

    #[Test]
    public function aPlainUserWithoutRisksStaysOnTheJuniorTour(): void
    {
        $owner = $this->createStub(\App\Repository\RiskRepository::class);
        $owner->method('countOwnedBy')->willReturn(0);
        $service = new GuidedTourService(PersonaResolverFactory::create(), riskRepository: $owner);

        self::assertSame(GuidedTourService::TOUR_JUNIOR, $service->autoDetectTour($this->user([])));
    }

    #[Test]
    public function everyTourStepHasItsTextInBothLanguages(): void
    {
        $service = $this->buildService();
        foreach (['de', 'en'] as $locale) {
            $messages = \Symfony\Component\Yaml\Yaml::parseFile(dirname(__DIR__, 2) . '/translations/guided_tour.' . $locale . '.yaml');
            foreach (GuidedTourService::ALL_TOURS as $tourId) {
                foreach ($service->stepsFor($tourId) as $step) {
                    foreach (['title_key', 'body_key'] as $key) {
                        $value = $messages;
                        foreach (explode('.', $step[$key]) as $segment) {
                            $value = is_array($value) ? ($value[$segment] ?? null) : null;
                        }
                        self::assertIsString($value, sprintf('%s missing in %s', $step[$key], $locale));
                    }
                }
            }
        }
    }

    /** @param list<string> $roles */
    #[Test]
    #[DataProvider('personaTours')]
    public function testAutoDetectFollowsPersona(array $roles, string $tour): void
    {
        $this->assertSame($tour, $this->buildService()->autoDetectTour($this->user($roles)));
    }

    #[Test]
    public function testAllToursHaveSteps(): void
    {
        $service = $this->buildService();
        foreach (GuidedTourService::ALL_TOURS as $tourId) {
            $steps = $service->stepsFor($tourId);
            $this->assertNotEmpty($steps, "Tour '{$tourId}' must have at least one step");
        }
    }

    #[Test]
    public function testEveryStepHasRequiredKeys(): void
    {
        $service = $this->buildService();
        foreach (GuidedTourService::ALL_TOURS as $tourId) {
            foreach ($service->stepsFor($tourId) as $i => $step) {
                $this->assertArrayHasKey('id', $step);
                $this->assertArrayHasKey('title_key', $step);
                $this->assertArrayHasKey('body_key', $step);
                $this->assertArrayHasKey('placement', $step);
                $this->assertIsString($step['title_key'], "Step {$i} of {$tourId} missing title_key");
                $this->assertIsString($step['body_key'], "Step {$i} of {$tourId} missing body_key");
            }
        }
    }

    #[Test]
    public function testStepCountsMatchPlan(): void
    {
        // Plan-Vertrag aus .claude/GUIDED_TOUR_PLAN.md § Tour-Matrix.
        $service = $this->buildService();
        // junior: 7 plan stops + "next open control" (SoA, status not started).
        $this->assertCount(8, $service->stepsFor('junior'));
        $this->assertCount(5, $service->stepsFor('cm'));
        $this->assertCount(4, $service->stepsFor('ciso'));
        // 11 ISB stops: welcome, my day, context, registers, soa, risk, incidents,
        // duty calendar, suggestions, workflows, audit-log (P3: wave-1 pages).
        $this->assertCount(11, $service->stepsFor('isb'));
        $this->assertCount(3, $service->stepsFor('risk_owner'));
        $this->assertCount(3, $service->stepsFor('auditor'));
        $this->assertCount(5, $service->stepsFor('board'));
        $this->assertCount(6, $service->stepsFor('risk_manager'));
        $this->assertCount(5, $service->stepsFor('bcm'));
        $this->assertCount(5, $service->stepsFor('dpo'));
        // MRIS-Topic-Tour: 8 Stopps (themenbezogen, nicht rollenbezogen).
        $this->assertCount(8, $service->stepsFor('mris'));
    }

    #[Test]
    public function testMrisSuggestionEligibilityRespectsReadingPersonas(): void
    {
        $service = $this->buildService();
        $this->assertTrue($service->isEligibleForMrisSuggestion($this->user([])));
        // Managers inherit ROLE_AUDITOR but work on the ISMS — they get it.
        $this->assertTrue($service->isEligibleForMrisSuggestion($this->user(['ROLE_ISB'])));
        $this->assertFalse($service->isEligibleForMrisSuggestion($this->user(['ROLE_AUDITOR'])));
        $this->assertFalse($service->isEligibleForMrisSuggestion($this->user(['ROLE_TOP_MGMT'])));
    }

    #[Test]
    public function testUnknownTourReturnsEmpty(): void
    {
        $service = $this->buildService();
        $this->assertSame([], $service->stepsFor('wurst'));
    }

    #[Test]
    public function testMetaReflectsStepCount(): void
    {
        $service = $this->buildService();
        $meta = $service->metaFor('junior');
        $this->assertSame('junior', $meta['id']);
        $this->assertSame(8, $meta['step_count']);
        $this->assertGreaterThan(0, $meta['duration_min']);
    }

    #[Test]
    public function testAllMetaCoversAllTours(): void
    {
        $service = $this->buildService();
        $all = $service->allMeta();
        $this->assertCount(count(GuidedTourService::ALL_TOURS), $all);
        $ids = array_map(static fn (array $m): string => $m['id'], $all);
        foreach (GuidedTourService::ALL_TOURS as $tourId) {
            $this->assertContains($tourId, $ids);
        }
    }

    #[Test]
    public function theMrisTourIsOfferedOnlyWithItsModule(): void
    {
        foreach ([0 => 0, 1 => 8] as $active => $expected) {
            $modules = $this->createStub(ModuleConfigurationService::class);
            $modules->method('isModuleActive')->willReturnCallback(static fn (string $key): bool => $key !== 'mris' || (bool) $active);
            $service = new GuidedTourService(PersonaResolverFactory::create(), $modules);

            self::assertCount($expected, $service->stepsFor(GuidedTourService::TOUR_MRIS), 'module mris ' . ($active ? 'on' : 'off'));
            self::assertSame($expected, $service->metaFor(GuidedTourService::TOUR_MRIS)['step_count']);
        }
    }
}
