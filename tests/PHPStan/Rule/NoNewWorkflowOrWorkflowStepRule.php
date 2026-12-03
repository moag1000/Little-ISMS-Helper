<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * PHPStan rule: Prevent instantiation of deprecated Workflow/WorkflowStep entities.
 *
 * Fires an error when `new App\Entity\Workflow()` or `new App\Entity\WorkflowStep()` (also a subclass,
 * an anonymous subclass, or `clone $workflow`)
 * appears in src/ code outside the Repository and Command namespaces.
 *
 * Exempt namespaces (allowed to instantiate for read-only/migration use):
 *   - App\Repository\*   (read-only ORM repository layer)
 *   - App\Command\*      (migration/verification commands only)
 *
 * Background:
 *   Since Sprint Y.4 (2026-06) the canonical source of truth for workflow
 *   definitions is config/workflows/regulatory/*.yaml. New Workflow and
 *   WorkflowStep entities MUST NOT be created; existing DB rows are preserved
 *   read-only for historical display.
 *
 * @see src/Entity/Workflow.php @deprecated notice
 * @see src/Entity/WorkflowStep.php @deprecated notice
 * @see docs/decisions/2026-05-17-workflow-yaml-unification.md
 *
 * @implements Rule<Expr>
 */
class NoNewWorkflowOrWorkflowStepRule implements Rule
{
    private const DEPRECATED_CLASSES = [
        'App\\Entity\\Workflow',
        'App\\Entity\\WorkflowStep',
    ];

    /**
     * Namespace prefixes that are allowed to instantiate the deprecated classes.
     *
     * - Repository: read-only ORM layer, allowed to persist/hydrate existing rows
     * - Command: migration/verification commands (MigrateLegacyWorkflowsCommand, deprecated seeders)
     * - Workflow\Mirror: RegulatoryWorkflowMirror, the one writer of the database rows of the
     *   regulatory YAML chains (S17) — it copies config/workflows/regulatory/*.yaml, nothing else
     *
     * No controller is exempt: WorkflowStepApiController is read-only and its
     * former write endpoints answer 410 Gone.
     */
    private const EXEMPT_NAMESPACE_PREFIXES = [
        'App\\Repository\\',
        'App\\Command\\',
        'App\\Workflow\\Mirror\\',
    ];

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $deprecated = null;
        if ($node instanceof New_) {
            $deprecated = $this->deprecatedOfNew($node, $scope);
        } elseif ($node instanceof Clone_) {
            // `clone $workflow` makes a new row just like `new` does.
            foreach ($scope->getType($node->expr)->getObjectClassReflections() as $reflection) {
                $deprecated = $this->deprecatedOf($reflection);
                if ($deprecated !== null) {
                    break;
                }
            }
        }
        if ($deprecated === null) {
            return [];
        }

        // Check if current namespace is in the exempt list
        $currentNamespace = $scope->getNamespace();
        foreach (self::EXEMPT_NAMESPACE_PREFIXES as $exemptPrefix) {
            if ($currentNamespace !== null && str_starts_with($currentNamespace . '\\', $exemptPrefix)) {
                return [];
            }
        }

        $shortClassName = substr($deprecated, (int) strrpos($deprecated, '\\') + 1);

        return [
            RuleErrorBuilder::message(sprintf(
                'Instantiation of deprecated entity %s is not allowed in production code. '
                . 'Define workflows as YAML files in config/workflows/regulatory/ instead. '
                . 'See docs/decisions/2026-05-17-workflow-yaml-unification.md for details.',
                $shortClassName,
            ))
                ->identifier('app.deprecatedWorkflowEntityInstantiation')
                ->line($node->getStartLine())
                ->build(),
        ];
    }

    /** The deprecated class a `new` creates: the named class, its subclass, an anonymous subclass. */
    private function deprecatedOfNew(New_ $node, Scope $scope): ?string
    {
        $class = $node->class;
        if ($class instanceof Node\Stmt\Class_) {
            return $this->deprecatedOf($this->reflectionProvider->getAnonymousClassReflection($class, $scope));
        }
        if (!$class instanceof Name) {
            return null; // `new $cls` is Gate 107's
        }
        $name = $scope->resolveName($class);
        if (!$this->reflectionProvider->hasClass($name)) {
            return in_array($name, self::DEPRECATED_CLASSES, true) ? $name : null;
        }

        return $this->deprecatedOf($this->reflectionProvider->getClass($name));
    }

    /** `Workflow` / `WorkflowStep` when the class is one of them or extends one. */
    private function deprecatedOf(ClassReflection $reflection): ?string
    {
        foreach (self::DEPRECATED_CLASSES as $deprecated) {
            if ($reflection->is($deprecated)) {
                return $deprecated;
            }
        }

        return null;
    }
}
