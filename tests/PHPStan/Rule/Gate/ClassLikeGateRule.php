<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Node\InTraitNode;
use PHPStan\Node\VirtualNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;

/**
 * Base of the gate rules that read a whole class (G1a, Welle 13).
 *
 * The mutation round of the ninth assessment found three gaps every class rule shared:
 *   - a trait's methods were never read (`InClassNode` carries the class statement, which holds only `use T;`),
 *     so a route, a pin or a `new Markup()` moved into a trait stayed green;
 *   - an anonymous class is named `AnonymousClass…`, so `str_starts_with($name, 'App\\')` skipped it;
 *   - the scope of a class node is the class scope: a string kept in a local variable (`$f = 'gdpr' . 'Dyn';
 *     $builder->add($f)`) was unknown.
 *
 * Subclasses get each class AND each trait in the context of the class that uses it (PHPStan's `InTraitNode`;
 * errors are reported per using class, like PHPStan's own errors in traits), the class reflection of the class
 * the code runs in, and GateAst resolves local variables of the enclosing function while they run.
 *
 * @implements Rule<VirtualNode>
 */
abstract class ClassLikeGateRule implements Rule
{
    final public function getNodeType(): string
    {
        return VirtualNode::class;
    }

    final public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof InClassNode) {
            $classNode = $node->getOriginalNode();
            $class = $node->getClassReflection();
        } elseif ($node instanceof InTraitNode) {
            $classNode = $node->getOriginalNode();
            $class = $node->getImplementingClassReflection();
        } else {
            return [];
        }
        if (!GateAst::isAppCode($class, $scope->getFile())) {
            return [];
        }

        return GateAst::withLocals($classNode, fn (): array => $this->processClassLike($classNode, $class, $scope));
    }

    /**
     * @param Node\Stmt\ClassLike $classNode the class, or the trait while it is analysed for $class
     * @param ClassReflection $class the class the code runs in (for a trait: the class that uses it)
     * @return list<IdentifierRuleError>
     */
    abstract protected function processClassLike(Node\Stmt\ClassLike $classNode, ClassReflection $class, Scope $scope): array;
}
