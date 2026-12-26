<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Job\LoadStarterPackJob;
use App\Service\WorkflowService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A rule that switches itself off when its collaborator is null fails open.
 * These services keep the collaborator nullable for unit fixtures; the
 * productive container must always inject it, or the rule is silently gone
 * (assigned-role steps without admin override, the
 * catalogue write right of the starter pack, every Voter's own collaborators).
 *
 * Voters are discovered from src/Security/Voter, the two services are named.
 */
final class SecurityCollaboratorsWiredTest extends KernelTestCase
{
    /** @return iterable<string, array{class-string, string}> */
    public static function collaborators(): iterable
    {
        yield 'workflow: assigned-role check' => [WorkflowService::class, 'explicitRole'];
        yield 'starter pack: catalogue write right' => [LoadStarterPackJob::class, 'catalogueAccess'];
        yield 'starter pack: acting user lookup' => [LoadStarterPackJob::class, 'users'];

        foreach (glob(\dirname(__DIR__, 2) . '/src/Security/Voter/*.php') ?: [] as $file) {
            $class = 'App\\Security\\Voter\\' . basename($file, '.php');
            if (!class_exists($class)) {
                continue;
            }
            foreach ((new \ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $param) {
                if ($param->isPromoted() && $param->allowsNull() && $param->getType() instanceof \ReflectionNamedType && !$param->getType()->isBuiltin()) {
                    yield basename($class) . '::' . $param->getName() => [$class, $param->getName()];
                }
            }
        }
    }

    /** @param class-string $class */
    #[Test]
    #[DataProvider('collaborators')]
    public function collaboratorIsInjectedInTheProductiveContainer(string $class, string $property): void
    {
        self::bootKernel();
        $container = static::getContainer();
        self::assertTrue($container->has($class), $class . ' is no container service any more: update this contract');

        $value = (new \ReflectionProperty($class, $property))->getValue($container->get($class));

        self::assertNotNull($value, sprintf('%s::$%s is null in the container: its rule would be skipped', $class, $property));
    }
}
