<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use App\Attribute\OnlyCalledFrom;
use App\Entity\ComplianceRequirementFulfillment;
use App\Lifecycle\EntityTypeRegistry;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * G1a (Welle 13): the rule sits on the method (#[OnlyCalledFrom]), so the attribute must be there. Registering an
 * entity in EntityTypeRegistry puts its setStatus() under LifecycleService — this test fails until the setter
 * carries the lifecycle preset (the former NoDirectSetStatusRule read the registry itself). Mutation "remove the
 * attribute from a setter" goes red here.
 */
final class OnlyCalledFromContractTest extends TestCase
{
    /** Writers of a requirement fulfilment's derived values (CLAUDE.md "FulfillmentDerivationService"). */
    private const FULFILLMENT_WRITERS = ['setFulfillmentPercentage', 'setStatus', 'setDerivation', 'markOverride', 'clearOverride'];

    #[Test]
    public function everyLifecycleStatusSetterIsGuarded(): void
    {
        $missing = [];
        foreach (EntityTypeRegistry::managedEntityClasses() as $class) {
            if (self::preset($class, 'setStatus') !== OnlyCalledFrom::LIFECYCLE) {
                $missing[] = $class . '::setStatus()';
            }
        }

        self::assertSame([], $missing, 'Lifecycle entities whose setStatus() lacks #[OnlyCalledFrom(preset: OnlyCalledFrom::LIFECYCLE)]');
    }

    #[Test]
    public function fulfilmentWritersAreGuarded(): void
    {
        $missing = [];
        foreach (self::FULFILLMENT_WRITERS as $method) {
            if (self::preset(ComplianceRequirementFulfillment::class, $method) !== OnlyCalledFrom::FULFILLMENT) {
                $missing[] = $method . '()';
            }
        }

        self::assertSame([], $missing, 'Fulfilment writers without #[OnlyCalledFrom(preset: OnlyCalledFrom::FULFILLMENT)]');
    }

    #[Test]
    public function presetsCarryEveryKeyTheRuleReads(): void
    {
        foreach (OnlyCalledFrom::PRESETS as $name => $preset) {
            self::assertSame(['callers', 'reason', 'marker', 'identifier'], array_keys($preset), $name);
            self::assertNotSame([], $preset['callers'], $name);
        }
    }

    /** @param class-string $class */
    private static function preset(string $class, string $method): ?string
    {
        $reflection = new \ReflectionMethod($class, $method);
        if ($reflection->getDeclaringClass()->getName() !== $class) {
            return null; // the attribute must sit on the entity's own setter
        }
        foreach ($reflection->getAttributes(OnlyCalledFrom::class) as $attribute) {
            return $attribute->newInstance()->preset;
        }

        return null;
    }
}
