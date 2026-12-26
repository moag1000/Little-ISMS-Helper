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

    /**
     * Entities behind a FormType's data_class that are deliberately not versioned: one-shot or
     * system-written rows nobody edits in parallel. Anything else with an edit form needs
     * VersionedTrait — otherwise its form saves last-write-wins, silently.
     */
    private const array NOT_VERSIONED = [
        'MfaToken' => 'secret of one login, written by the system',
        'FourEyesApprovalRequest' => 'approval request, written by the step (evidence)',
        'AuditFreeze' => 'frozen audit snapshot, never edited',
        'Workflow' => 'deprecated since Y.4, YAML is the source',
        'SupplierDoraContract' => 'saved with its supplier in one form, the supplier carries the version',
    ];

    #[Test]
    public function every_entity_with_an_edit_form_is_versioned(): void
    {
        $entities = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/Entity')) as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $entities[$file->getBasename('.php')][] = $file->getPathname();
            }
        }

        $missing = [];
        $found = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../src/Form')) as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            if (!preg_match_all('/[\'"]data_class[\'"]\s*=>\s*([\w\\\\]+)::class/', (string) file_get_contents($file->getPathname()), $m)) {
                continue;
            }
            foreach ($m[1] as $name) {
                $short = ltrim(strrchr('\\' . $name, '\\'), '\\');
                if (!isset($entities[$short])) {
                    continue; // DTO, not an entity
                }
                ++$found;
                $src = (string) file_get_contents($entities[$short][0]);
                $versioned = str_contains($src, '#[ORM\Version]') || str_contains($src, 'use VersionedTrait;');
                if (!$versioned && !isset(self::NOT_VERSIONED[$short])) {
                    $missing[$short] = true;
                }
            }
        }

        self::assertGreaterThan(50, $found, 'discovery found too few entity forms');
        self::assertSame([], array_keys($missing), 'Edit forms of these entities save last-write-wins: add VersionedTrait (+ migration) or list them in NOT_VERSIONED with a reason');
    }
}
