<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Gate 97 (T4: AST rule, replaces check_tenant_pin_restore.py): an organisation pinned in TenantContext is put
 * back. The worker runs scheduled commands and jobs in one container (S23); a pin left behind scopes the next
 * command to one organisation.
 *
 * A pin is a call of setCurrentTenant(), setCurrentTenantById() or setNoOrganisation() on the tenant context — in
 * every spelling GateAst::calls() knows (line break after `->`, `?->`, first-class callable, `->{'setCurrent' .
 * 'Tenant'}()`, `$m = 'set' . 'NoOrganisation'; ->{$m}()`, `[$tc, '…']`, `call_user_func`), plus a string naming
 * one of the three that no such call carries (`new \ReflectionMethod($tc, 'setCurrent' . 'Tenant')`). The receiver
 * is checked by type (G1a): another class with a method of that name is no pin, an untyped receiver is one.
 * Traits are read in the context of the class that uses them (ClassLikeGateRule).
 * It is fine when it sits in the `try` of a try/finally in the same function (a closure or arrow function is its
 * own function: its body runs elsewhere, maybe after the finally) whose `finally` really restores — reset(),
 * restore*(), runAs() or runWithoutOrganisation() on the tenant context, or a `$restore…()` callable; a finally that
 * only reads the context or pins again (G8) restores nothing — or carries `// @tenant-pin-ok: <reason>` on its line
 * or in the comment block above. TenantContext itself (runAs, the reset) is the mechanism and exempt.
 */
final class TenantPinRestoreRule extends ClassLikeGateRule
{
    private const PINS = ['setcurrenttenant', 'setcurrenttenantbyid', 'setnoorganisation'];
    private const RESTORES = ['reset', 'restore', 'restorestate', 'runas', 'runwithoutorganisation'];
    private const CONTEXT = 'App\Service\TenantContext';
    private const EXEMPT = [self::CONTEXT];

    protected function processClassLike(Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope): array
    {
        if (in_array($reflection->getName(), self::EXEMPT, true)) {
            return [];
        }
        $file = $scope->getFile();
        $parents = GateAst::parents($classNode);
        $pins = [];
        foreach (GateAst::calls($classNode, $scope) as $call) {
            if (in_array($call['name'], self::PINS, true) && $this->onContext($call['receiver'], $classNode, $reflection, $scope, $parents)) {
                $pins[] = $call['node'];
            }
        }
        // A pin named by a string that no call above carries (`new \ReflectionMethod($tc, 'setCurrentTenant')`).
        foreach (GateAst::find($classNode, static fn (Node $n): bool => $n instanceof Node\Scalar\String_
            || $n instanceof Expr\BinaryOp\Concat) as $string) {
            \assert($string instanceof Expr);
            if (!in_array(strtolower((string) GateAst::template($string, $scope)), self::PINS, true)) {
                continue;
            }
            foreach ($pins as $pin) {
                if (GateAst::find($pin, static fn (Node $n): bool => $n === $string) !== []) {
                    continue 2;
                }
            }
            $parent = $parents->offsetExists($string) ? $parents[$string] : null;
            // Inside a longer concatenation it is a part; assigned to a local it is read where the call folds it.
            if (!$parent instanceof Expr\BinaryOp\Concat
                && !($parent instanceof Expr\Assign && $parent->var instanceof Expr\Variable)) {
                $pins[] = $string;
            }
        }
        $errors = [];
        foreach ($pins as $pin) {
            if ($this->restored($pin, $parents, $classNode, $reflection, $scope)
                || GateAst::markerAbove($file, '@tenant-pin-ok', $pin->getStartLine())) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Gate 97 [%s]: organisation pinned in TenantContext without putting it back — use '
                . 'TenantContext::runAs()/runWithoutOrganisation(), a try/finally that restores, or '
                . '`// @tenant-pin-ok: <reason>`.',
                GateAst::relative($file),
            ))->identifier('gate97.pinNotRestored')->line($pin->getStartLine())->build();
        }

        return $errors;
    }

    /**
     * G1a (G4): the receiver is the tenant context by its TYPE; an untyped receiver counts too (a pin must not hide
     * behind `mixed`), another class with a method of the same name does not.
     *
     * @param \SplObjectStorage<Node, Node> $parents
     */
    private function onContext(?Expr $receiver, Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope, \SplObjectStorage $parents): bool
    {
        if ($receiver === null) {
            return true; // string callable / static spelling: name only
        }
        if ($receiver instanceof Expr\Variable && $receiver->name === 'this') {
            return $reflection->is(self::CONTEXT);
        }
        $method = GateAst::functionOf($receiver);
        $classes = GateAst::classesOf($receiver, $reflection, $method, $scope);

        return $classes === [] || GateAst::isA($receiver, $reflection, $method, $scope, self::CONTEXT);
    }

    /** @param \SplObjectStorage<Node, Node> $parents */
    private function restored(Node $pin, \SplObjectStorage $parents, Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope): bool
    {
        $child = $pin;
        while (isset($parents[$child])) {
            $parent = $parents[$child];
            if ($parent instanceof Expr\Closure || $parent instanceof Expr\ArrowFunction
                || $parent instanceof Node\Stmt\ClassMethod || $parent instanceof Node\Stmt\Function_) {
                return false;
            }
            if ($parent instanceof Node\Stmt\Finally_ && $this->putsPreviousBack($pin)) {
                return true; // the restore itself: `setCurrentTenant($previous)` with the value read before the try
            }
            if ($parent instanceof Node\Stmt\TryCatch && in_array($child, $parent->stmts, true)
                && $parent->finally !== null && $this->restores($parent->finally, $reflection, $scope, $parents)) {
                return true;
            }
            $child = $parent;
        }

        return false;
    }

    /**
     * A pin whose argument is a local read from the context (`$previous = $tc->getCurrentTenant()`) puts the
     * previous organisation back; a pin with any other value pins again (G8).
     */
    private function putsPreviousBack(Node $pin): bool
    {
        $arg = $pin instanceof Expr\CallLike && !$pin->isFirstClassCallable() ? GateAst::arg($pin, 0) : null;
        if (!$arg instanceof Expr\Variable || !is_string($arg->name)) {
            return false;
        }
        $fn = GateAst::functionOf($pin);
        $assigns = $fn === null ? [] : GateAst::find($fn->getStmts() ?? [], static fn (Node $n): bool => $n instanceof Expr\Assign
            && $n->var instanceof Expr\Variable && $n->var->name === $arg->name, true);
        foreach ($assigns as $assign) {
            \assert($assign instanceof Expr\Assign);
            if (GateAst::find($assign->expr, static fn (Node $n): bool => GateAst::isMethodCall($n, 'getCurrentTenant', 'getCurrentTenantId')) === []) {
                return false;
            }
        }

        return $assigns !== [];
    }

    /**
     * The finally puts the previous state back: reset()/restore*()/runAs()/runWithoutOrganisation() on the tenant
     * context (by type), or a `$restore…()` callable. Another pin is no restore (G1a, G8): it pins a second time.
     *
     * @param \SplObjectStorage<Node, Node> $parents
     */
    private function restores(Node\Stmt\Finally_ $finally, ClassReflection $reflection, Scope $scope, \SplObjectStorage $parents): bool
    {
        foreach (GateAst::find($finally->stmts, static fn (Node $n): bool => $n instanceof Expr\FuncCall
            || $n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall, true) as $n) {
            if ($n instanceof Expr\FuncCall && $n->name instanceof Expr\Variable && is_string($n->name->name)
                && str_starts_with(strtolower($n->name->name), 'restore')) {
                return true;
            }
            if (in_array(GateAst::callName($n), self::PINS, true) && $this->putsPreviousBack($n)) {
                return true;
            }
            if (($n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall)
                && in_array(GateAst::callName($n), self::RESTORES, true)
                && GateAst::isA($n->var, $reflection, GateAst::functionOf($n->var), $scope, self::CONTEXT)) {
                return true;
            }
        }

        return false;
    }
}
