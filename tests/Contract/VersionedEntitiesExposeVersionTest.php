<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use Doctrine\ORM\Mapping as ORM;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Parallel editing: OptimisticLockFormExtension protects every edit form of an entity that has
 * a `#[ORM\Version]` column AND `getLockVersion()`. A version column without the getter would
 * leave its edit forms silently last-write-wins, so every versioned entity is discovered here.
 */
final class VersionedEntitiesExposeVersionTest extends TestCase
{
    #[Test]
    public function every_versioned_entity_has_get_lock_version(): void
    {
        $versioned = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/Entity')) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            if (!str_contains($src, '#[ORM\Version]') || !preg_match('/^namespace ([^;]+);/m', $src, $ns)
                || !preg_match('/^(?:abstract |final |readonly )*class (\w+)/m', $src, $cl)) {
                continue;
            }
            $class = $ns[1] . '\\' . $cl[1];
            $versioned[] = $class;
            self::assertTrue(method_exists($class, 'getLockVersion'), $class . ' has #[ORM\Version] but no getLockVersion()');
        }
        self::assertGreaterThan(30, \count($versioned), 'discovery found too few versioned entities');
        self::assertNotEmpty(array_filter($versioned, static fn (string $c): bool => (new \ReflectionClass($c))->getAttributes(ORM\Entity::class) !== []));
    }
}
