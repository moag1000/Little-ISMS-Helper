<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\User;
use App\Service\GuidedTourService;
use App\Service\ModuleConfigurationService;
use App\Service\Tour\TourCatalogue;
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
                self::assertIsString($messages['guided_tour']['role'][$tourId]['label'] ?? null, $tourId . ': no menu label in ' . $locale);
                self::assertIsString($messages['guided_tour'][$tourId]['meta']['label'] ?? null, $tourId . ': no name in ' . $locale);
                $kinds = [];
                foreach ($service->stepsFor($tourId) as $step) {
                    $keys = [$step['title_key'], $step['body_key']];
                    if ($step['record'] !== null && !in_array($step['record'], $kinds, true)) {
                        // Only the first step about a record is shown without one.
                        $kinds[] = $step['record'];
                        $keys[] = $step['body_key'] . '_empty';
                    }
                    foreach ($keys as $key) {
                        $value = $messages;
                        foreach (explode('.', $key) as $segment) {
                            $value = is_array($value) ? ($value[$segment] ?? null) : null;
                        }
                        self::assertIsString($value, sprintf('%s missing in %s', $key, $locale));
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

    /** A tour is one task in at most six steps; the catalogue and the list of tours name the same tours. */
    #[Test]
    public function everyTourIsShort(): void
    {
        self::assertEqualsCanonicalizing(GuidedTourService::ALL_TOURS, array_keys(TourCatalogue::TOURS));
        foreach (TourCatalogue::TOURS as $tour => $steps) {
            self::assertGreaterThanOrEqual(3, count($steps), $tour);
            self::assertLessThanOrEqual(6, count($steps), $tour);
        }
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
        $this->assertSame(count(TourCatalogue::TOURS['junior']), $meta['step_count']);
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
        foreach ([0 => 0, 1 => count(TourCatalogue::TOURS['mris'])] as $active => $expected) {
            $modules = $this->createStub(ModuleConfigurationService::class);
            $modules->method('isModuleActive')->willReturnCallback(static fn (string $key): bool => $key !== 'mris' || (bool) $active);
            $service = new GuidedTourService(PersonaResolverFactory::create(), $modules);

            self::assertCount($expected, $service->stepsFor(GuidedTourService::TOUR_MRIS), 'module mris ' . ($active ? 'on' : 'off'));
            self::assertSame($expected, $service->metaFor(GuidedTourService::TOUR_MRIS)['step_count']);
        }
    }
}
