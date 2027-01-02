<?php

declare(strict_types=1);

namespace App\Tests\Service\Compliance\Fulfillment;

use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Control;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Enum\SuggestionOrigin;
use App\Repository\ComplianceRequirementFulfillmentRepository;
use App\Repository\DocumentRepository;
use App\Repository\SuggestionRepository;
use App\Service\Compliance\Fulfillment\DeliveredEvidenceRule;
use App\Service\Compliance\Fulfillment\FulfillmentDerivation;
use App\Service\Compliance\Fulfillment\FulfillmentRuleEngine;
use App\Service\Evidence\DeliveredEvidenceSource;
use App\Service\ModuleConfigurationService;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use Symfony\Contracts\Translation\TranslatorInterface;

final class DeliveredEvidenceRuleTest extends TestCase
{
    private Tenant $tenant;
    private Control $control;
    private ComplianceRequirement $requirement;
    /** @var list<Suggestion> */
    private array $accepted = [];

    protected function setUp(): void
    {
        $this->tenant = self::withId(new Tenant(), 1);
        $this->control = self::withId((new Control())->setTenant($this->tenant), 7);
        $this->requirement = self::withId(new ComplianceRequirement(), 10);
    }

    #[Test]
    public function anAcceptedDeviationOnAControlCapsTheValueAndShowsAsARow(): void
    {
        $this->delivery('deviation', 'Identity provider', '-1 month');
        $derivation = $this->rule()->apply($this->controls(100), $this->requirement, $this->tenant, [$this->control]);

        self::assertSame(DeliveredEvidenceRule::CAP, $derivation?->percentage);
        self::assertSame(FulfillmentRuleEngine::KIND_CONTROLS, $derivation->kind);
        self::assertSame('delivery', $derivation->basis[1]['type']);
        self::assertFalse($derivation->verified);
    }

    #[Test]
    public function aDeliveryNeverRaisesAValue(): void
    {
        $this->delivery('deviation', 'Identity provider', '-1 month');
        self::assertSame(30, $this->rule()->apply($this->controls(30), $this->requirement, $this->tenant, [$this->control])?->percentage);

        $this->accepted = [];
        $this->delivery('ok', 'Identity provider', '-1 month');
        $plain = $this->controls(60);
        self::assertSame($plain, $this->rule()->apply($plain, $this->requirement, $this->tenant, [$this->control]));
    }

    #[Test]
    public function aNewerOkOfTheSameSystemReplacesTheDeviationButAnotherSystemDoesNot(): void
    {
        $this->delivery('deviation', 'Identity provider', '-2 months');
        $this->delivery('ok', 'Identity provider', '-1 month');
        self::assertSame(100, $this->rule()->apply($this->controls(100), $this->requirement, $this->tenant, [$this->control])?->percentage);

        $this->delivery('ok', 'Other system', '-1 week');
        self::assertSame(100, $this->rule()->apply($this->controls(100), $this->requirement, $this->tenant, [$this->control])?->percentage);
        $this->delivery('deviation', 'Third system', '-1 week');
        self::assertSame(50, $this->rule()->apply($this->controls(100), $this->requirement, $this->tenant, [$this->control])?->percentage);
    }

    #[Test]
    public function aDeviationOlderThanTheValidityAndAControlOfNoInterestChangeNothing(): void
    {
        $this->delivery('deviation', 'Identity provider', '-14 months');
        $plain = $this->controls(100);
        self::assertSame($plain, $this->rule()->apply($plain, $this->requirement, $this->tenant, [$this->control]));

        $this->accepted = [];
        $this->delivery('deviation', 'Identity provider', '-1 month');
        $other = self::withId((new Control())->setTenant($this->tenant), 8);
        self::assertSame($plain, $this->rule()->apply($plain, $this->requirement, $this->tenant, [$other]));
    }

    #[Test]
    public function aNotApplicableOrUnvaluedRequirementStaysUntouched(): void
    {
        $this->delivery('deviation', 'Identity provider', '-1 month');
        $excluded = new FulfillmentDerivation(null, FulfillmentRuleEngine::KIND_CONTROLS, [], false);

        self::assertSame($excluded, $this->rule()->apply($excluded, $this->requirement, $this->tenant, [$this->control]));
        self::assertNull($this->rule()->apply(null, $this->requirement, $this->tenant, [$this->control]));
    }

    #[Test]
    public function aDeviationOnTheOrganisationsFulfilmentRowCapsItsRequirement(): void
    {
        $row = self::withId((new ComplianceRequirementFulfillment())->setTenant($this->tenant)->setRequirement($this->requirement), 5);
        $this->delivery('deviation', 'Scanner', '-1 week', ComplianceRequirementFulfillment::class, 5);
        $fulfillments = $this->createStub(ComplianceRequirementFulfillmentRepository::class);
        $fulfillments->method('findBy')->willReturn([$row]);

        $derivation = $this->rule($fulfillments)->apply($this->controls(90), $this->requirement, $this->tenant, []);

        self::assertSame(50, $derivation?->percentage);
    }

    private function rule(?ComplianceRequirementFulfillmentRepository $fulfillments = null): DeliveredEvidenceRule
    {
        $suggestions = $this->createStub(SuggestionRepository::class);
        $suggestions->method('findAcceptedByKind')->willReturn($this->accepted);
        $modules = $this->createStub(ModuleConfigurationService::class);
        $modules->method('isModuleActiveForTenant')->willReturn(true);
        $source = new DeliveredEvidenceSource(
            $suggestions,
            $this->createStub(DocumentRepository::class),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(TranslatorInterface::class),
            $modules,
        );

        $locator = new \Symfony\Component\DependencyInjection\ServiceLocator([DeliveredEvidenceSource::class => static fn (): DeliveredEvidenceSource => $source]);

        return new DeliveredEvidenceRule($locator, $fulfillments ?? $this->createStub(ComplianceRequirementFulfillmentRepository::class));
    }

    private function controls(int $value): FulfillmentDerivation
    {
        return new FulfillmentDerivation($value, FulfillmentRuleEngine::KIND_CONTROLS, [['type' => 'control', 'value' => $value]]);
    }

    private function delivery(string $result, string $source, string $observed, string $class = Control::class, int $id = 7): void
    {
        static $next = 100;
        $suggestion = (new Suggestion($this->tenant, EvidenceOfferKind::KEY, SuggestionOrigin::Delivery, 't', 'r', 'k' . $next))
            ->setSubject($class, $id)
            ->setPayload([
                'source' => $source,
                'summary' => 'checked',
                'result' => $result,
                'observed_at' => (new DateTimeImmutable($observed))->format('Y-m-d'),
            ]);
        self::withId($suggestion, ++$next);
        $this->accepted[] = $suggestion;
    }

    /**
     * @template T of object
     * @param T $entity
     * @return T
     */
    private static function withId(object $entity, int $id): object
    {
        (new ReflectionProperty($entity, 'id'))->setValue($entity, $id);

        return $entity;
    }
}
