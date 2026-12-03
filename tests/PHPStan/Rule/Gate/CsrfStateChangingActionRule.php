<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Gate 65 (T3: AST rule, replaces check_csrf_state_changing.py): a controller action that answers POST, PUT,
 * PATCH or DELETE checks a CSRF token, and an action that answers GET does not write.
 *
 * Protected is an action with
 *   - `#[IsCsrfTokenValid]` on the action or the class (the attribute, not the word in a comment),
 *   - a token check (`isCsrfTokenValid()`, `isBulkCsrfTokenValid()`, `isTokenValid(new CsrfToken())`) whose result
 *     ends the action: in an `if` that returns or throws, in a `return`, beside a `throw`, or through a variable
 *     used that way — a bare call or a check whose failure only logs protects nothing,
 *   - `handleBulkDelete()` (BulkActionTrait checks the shared bulk token),
 *   - a Symfony form that is handled and checked (`handleRequest()`/`submit()` and `isSubmitted()`/`isValid()`),
 *     unless the method switches the form's CSRF off (`'csrf_protection' => false`),
 * in its body or in a private helper of the class it calls. A genuinely non-state-changing action carries
 * `// @csrf-exempt: <reason>` in its lead. Route verbs are evaluated, so `Request::METHOD_POST` counts.
 *
 * A GET action (only safe verbs, or no `methods:`) must not call `flush()`/`persist()`/`remove()` on a Doctrine
 * object manager (property, parameter, `->getManager()`), itself or in a helper; a deliberate write carries
 * `// @get-write-ok: <reason>`. A static token id with a route placeholder (`'delete_{id}'`) is never interpolated.
 *
 */
final class CsrfStateChangingActionRule extends ClassLikeGateRule
{
    private const ROUTE = ['Symfony\Component\Routing\Attribute\Route', 'Symfony\Component\Routing\Annotation\Route'];
    private const CSRF_ATTRIBUTE = ['Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid'];
    private const WRITE_VERBS = ['POST', 'PUT', 'PATCH', 'DELETE'];
    private const TOKEN_CHECKS = ['iscsrftokenvalid', 'isbulkcsrftokenvalid'];
    private const OBJECT_MANAGER = 'Doctrine\Persistence\ObjectManager';
    private const CONNECTION = 'Doctrine\DBAL\Connection';
    private const BULK_TRAIT = 'App\Controller\Trait\BulkActionTrait';
    private const REPOSITORY = 'Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository';
    /** G44: calls on a service that write, whatever the service is called. */
    private const SERVICE_WRITES = ['save', 'delete', 'update', 'remove', 'persist', 'flush', 'apply', 'approve',
        'reject', 'archive', 'import', 'execute', 'transition', 'store', 'assign', 'revoke', 'restore', 'record'];
    /** Calls named like a write that are none (factories of forms and responses). */
    private const NOT_WRITES = ['createview', 'createform', 'createformbuilder', 'createnotfoundexception',
        'createaccessdeniedexception', 'handlerequest'];
    private const LIFECYCLE = 'App\Lifecycle\LifecycleService';
    /** Calls that write when they follow a positive guard `if (valid) { … }` outside its branch (T4 C4). */
    private const WRITE_PREFIXES = ['flush', 'persist', 'remove', 'save', 'delete', 'update', 'create', 'apply',
        'approve', 'reject', 'archive', 'import', 'execute', 'transition', 'send', 'dispatch', 'record', 'store',
        'assign', 'revoke', 'restore', 'handle'];

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    protected function processClassLike(Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope): array
    {
        $class = $reflection;
        $file = $scope->getFile();
        if (str_starts_with($class->getName(), 'App\Form\\')) {
            return $this->formCsrfOff($classNode, $class, $file, $scope);
        }
        if (!str_starts_with($class->getName(), 'App\Controller\\') || $class->isAbstract()
            || !($classNode instanceof Node\Stmt\Class_ || $classNode instanceof Node\Stmt\Trait_)) {
            // T4 (C6, C10): a route on an abstract parent, a trait or a class outside App\Controller is checked by
            // nobody here; Symfony still serves it. Routes live only on concrete controllers (RouteDeclarationTest).
            if (!str_starts_with($class->getName(), 'App\\') || str_starts_with($class->getName(), 'App\Tests\\')) {
                return [];
            }
            $errors = [];
            foreach ($classNode->getMethods() as $method) {
                foreach ($this->routeAttributes($method) as $route) {
                    $errors[] = $this->error($file, $class, $method, 'route-outside-controller', sprintf(
                        'Route on %s() of %s, which is no concrete class in App\Controller: Gates 65 and 11 do not '
                        . 'check it — move the action to a concrete controller.',
                        $method->name->toString(),
                        $class->getName(),
                    ), $route->getStartLine());
                }
            }

            return $errors;
        }
        $methods = [];
        foreach ($classNode->getMethods() as $method) {
            $methods[$method->name->toLowerString()] = $method;
        }
        $classRoutes = $this->routeAttributes($classNode);

        $errors = [];
        foreach ([$classNode, ...$classNode->getMethods()] as $member) {
            foreach (GateAst::attributes($member, ...self::CSRF_ATTRIBUTE) as $attr) {
                foreach (GateAst::strings(GateAst::arg($attr, 0, 'id'), $scope) as $id) {
                    if (preg_match('/\{\w+\}/', $id) === 1) {
                        $errors[] = $this->error($file, $class, $member, 'literal-id', sprintf(
                            'CSRF token id "%s" carries a route placeholder that is never interpolated — use '
                            . 'new Expression(\'"prefix_" ~ args["entity"].getId()\').',
                            $id,
                        ), $attr->getStartLine());
                    }
                }
            }
        }

        foreach ($classNode->getMethods() as $method) {
            if (!$method->isPublic() || $method->isStatic() || $method->stmts === null) {
                continue;
            }
            $routes = $this->routeAttributes($method);
            if ($routes === [] && !($method->name->toLowerString() === '__invoke' && $classRoutes !== [])) {
                continue;
            }
            $verbs = $this->verbs($routes === [] ? $classRoutes : $routes, $scope, $classRoutes);
            $helpers = $this->helpers($method, $methods);

            $everyVerb = $this->acceptsEveryVerb($routes === [] ? $classRoutes : $routes, $classRoutes);
            if (array_intersect($verbs, self::WRITE_VERBS) === [] || $everyVerb) {
                if (!GateAst::markerOnMember($file, '@get-write-ok', $method)) {
                    $found = false;
                    foreach ([$method, ...$helpers] as $body) {
                        $write = $this->firstWrite($body, $class, $scope);
                        if ($write !== null) {
                            $found = true;
                            $errors[] = $this->error($file, $class, $method, 'get-writes', sprintf(
                                'GET action %s() writes (->%s()%s): move the write to a POST '
                                . 'route with #[IsCsrfTokenValid] or mark it `// @get-write-ok: <reason>`.',
                                $method->name->toString(),
                                $write[1],
                                $body === $method ? '' : ' in ' . $body->name->toString() . '()',
                            ), $write[0]->getStartLine());
                            break;
                        }
                    }
                    // G44: a route without `methods:` answers POST too — a write through a service is no GET link.
                    if (!$found && $everyVerb && !GateAst::markerOnMember($file, '@csrf-exempt', $method)
                        && GateAst::attributes($classNode, ...self::CSRF_ATTRIBUTE) === []
                        && GateAst::attributes($method, ...self::CSRF_ATTRIBUTE) === []
                        && !$this->isProtected($method, $helpers, $class, $methods, $scope)) {
                        foreach ([$method, ...$helpers] as $body) {
                            $service = $this->serviceWrite($body, $scope);
                            if ($service !== null) {
                                $errors[] = $this->error($file, $class, $method, 'csrf', sprintf(
                                    'Route %s() has no `methods:` (answers POST too) and writes (->%s()) without a '
                                    . 'CSRF check: declare `methods: [\'POST\']` + #[IsCsrfTokenValid], or the verb '
                                    . 'list, or mark it `// @csrf-exempt: <reason>`.',
                                    $method->name->toString(),
                                    $service,
                                ), $method->name->getStartLine());
                                break;
                            }
                        }
                    }
                }
                continue;
            }

            $attributes = [...GateAst::attributes($classNode, ...self::CSRF_ATTRIBUTE), ...GateAst::attributes($method, ...self::CSRF_ATTRIBUTE)];
            $unchecked = $this->verbsTheAttributesSkip($attributes, $verbs, $scope);
            if ($attributes !== [] && $unchecked !== []) {
                // T4 C1: #[IsCsrfTokenValid(methods: ['GET'])] checks only the listed verbs; the POST goes through.
                $errors[] = $this->error($file, $class, $method, 'attribute-methods', sprintf(
                    '#[IsCsrfTokenValid] on %s() leaves %s unchecked (its `methods:` does not list them).',
                    $method->name->toString(),
                    implode('/', $unchecked),
                ), $method->name->getStartLine());
                continue;
            }
            if ($attributes !== [] || GateAst::markerOnMember($file, '@csrf-exempt', $method)) {
                continue;
            }
            $protected = $this->isProtected($method, $helpers, $class, $methods, $scope);
            if (!$protected) {
                $errors[] = $this->error($file, $class, $method, 'csrf', sprintf(
                    '%s action %s() has no CSRF check: add #[IsCsrfTokenValid(\'<id>\')] (tokenSource: '
                    . 'IsCsrfTokenValid::SOURCE_HEADER for fetch()), a token check that ends the action, a handled '
                    . 'Symfony form — or `// @csrf-exempt: <reason>` for an action that changes nothing.',
                    implode('/', array_values(array_intersect($verbs, self::WRITE_VERBS))),
                    $method->name->toString(),
                ), $method->name->getStartLine());
            }
        }

        return $errors;
    }

    /**
     * @param list<ClassMethod> $helpers
     * @param array<string, ClassMethod> $methods
     */
    private function isProtected(ClassMethod $method, array $helpers, ClassReflection $class, array $methods, Scope $scope): bool
    {
        $deciders = $this->decidingHelpers($helpers);
        $tail = $this->tailCalled($method);
        foreach ([$method, ...$helpers] as $body) {
            // `return $this->helper(...)`: the helper's return is the action's, so it decides like the action.
            $asAction = $body === $method || in_array($body->name->toLowerString(), $tail, true);
            if ($this->protects($body, $class, $methods, $asAction ? $deciders : [], !$asAction, $scope)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Route attributes of a member, also subclasses of #[Route] (G40: `class MyRoute extends Route`).
     *
     * @return list<Node\Attribute>
     */
    private function routeAttributes(Node $member): array
    {
        if (!property_exists($member, 'attrGroups')) {
            return [];
        }
        $found = [];
        foreach ($member->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                $name = ltrim($attr->name->toString(), '\\');
                if (in_array($name, self::ROUTE, true) || ($this->reflectionProvider->hasClass($name)
                    && $this->reflectionProvider->getClass($name)->is(self::ROUTE[0]))) {
                    $found[] = $attr;
                }
            }
        }

        return $found;
    }

    /**
     * G44: no `methods:` (or an empty list) on the action route and on the class route = every verb.
     *
     * @param list<Node\Attribute> $routes
     * @param list<Node\Attribute> $classRoutes
     */
    private function acceptsEveryVerb(array $routes, array $classRoutes): bool
    {
        foreach ($routes as $route) {
            $methods = GateAst::arg($route, 6, 'methods');
            if ($methods === null && $routes !== $classRoutes) {
                foreach ($classRoutes as $classRoute) {
                    $methods ??= GateAst::arg($classRoute, 6, 'methods');
                }
            }
            if ($methods === null || ($methods instanceof Expr\Array_ && $methods->items === [])) {
                return true;
            }
        }

        return false;
    }

    /**
     * G44: a write-named call on an injected service (`$this->service->save()`) or on a service parameter of the
     * action. Name of the call or null.
     */
    private function serviceWrite(ClassMethod $body, Scope $scope): ?string
    {
        $params = [];
        foreach ($body->params as $param) {
            if ($param->var instanceof Expr\Variable && is_string($param->var->name)
                && $param->type instanceof Node\Name && str_starts_with($param->type->toString(), 'App\\')) {
                $params[] = $param->var->name;
            }
        }
        foreach (GateAst::calls($body, $scope, true) as $call) {
            $receiver = $call['receiver'];
            if ($call['kind'] !== 'method' || $call['name'] === null || !in_array($call['name'], self::SERVICE_WRITES, true)) {
                continue;
            }
            if (($receiver instanceof Expr\PropertyFetch && $receiver->var instanceof Expr\Variable
                    && $receiver->var->name === 'this')
                || ($receiver instanceof Expr\Variable && in_array($receiver->name, $params, true))) {
                return $call['name'];
            }
        }

        return null;
    }

    /**
     * Verbs the routes accept; a route without `methods:` counts as GET (the old gate's reading — Symfony would
     * accept every verb, but such routes are links).
     *
     * A route without `methods:` takes the class route's verbs (Symfony merges them, T4 C7).
     *
     * @param list<Node\Attribute> $routes
     * @param list<Node\Attribute> $classRoutes
     * @return list<string>
     */
    private function verbs(array $routes, Scope $scope, array $classRoutes = []): array
    {
        $verbs = [];
        foreach ($routes as $route) {
            $methods = GateAst::arg($route, 6, 'methods');
            if ($methods === null && $routes !== $classRoutes) {
                foreach ($classRoutes as $classRoute) {
                    $methods ??= GateAst::arg($classRoute, 6, 'methods');
                }
            }
            if ($methods === null) {
                $verbs[] = 'GET';
                continue;
            }
            foreach (GateAst::strings($methods, $scope) as $value) {
                foreach (explode('|', strtoupper($value)) as $verb) {
                    $verbs[] = trim($verb);
                }
            }
        }

        return array_values(array_unique($verbs));
    }

    /**
     * Private/protected methods of the class the action calls through `$this->x()` (one level, like the old gate).
     *
     * @param array<string, ClassMethod> $methods
     * @return list<ClassMethod>
     */
    private function helpers(ClassMethod $method, array $methods): array
    {
        $helpers = [];
        foreach (GateAst::find($method, static fn (Node $n): bool => $n instanceof Expr\MethodCall
            && $n->var instanceof Expr\Variable && $n->var->name === 'this') as $call) {
            $name = GateAst::callName($call);
            if ($name !== null && isset($methods[$name]) && $methods[$name] !== $method
                && $methods[$name]->stmts !== null) {
                $helpers[$name] = $methods[$name];
            }
        }

        return array_values($helpers);
    }

    /**
     * @param array<string, ClassMethod> $methods
     * @param list<string> $deciders helpers whose result is the token check (their call counts as one)
     */
    private function protects(ClassMethod $body, ClassReflection $class, array $methods, array $deciders, bool $helper, Scope $scope): bool
    {
        // T4 C2: only BulkActionTrait's handleBulkDelete() checks the bulk token, not a look-alike of the class.
        if (!isset($methods['handlebulkdelete']) && $class->hasTraitUse(self::BULK_TRAIT)
            && GateAst::find($body, static fn (Node $n): bool => GateAst::isMethodCall($n, 'handleBulkDelete')) !== []) {
            return true;
        }
        $handled = GateAst::calls($body, $scope, true);
        $handled = array_filter($handled, static fn (array $c): bool => in_array($c['name'], ['handlerequest', 'submit'], true));
        $form = $handled !== [] && !$this->csrfSwitchedOff($body, $scope);
        if ($this->tokenCheckDecides($body, $deciders, $helper, $form)) {
            return true;
        }
        // A helper that handles the form: its caller decides on the result, as before.
        $checked = GateAst::find($body, static fn (Node $n): bool => GateAst::isMethodCall($n, 'isSubmitted', 'isValid'));

        return $helper && $form && $checked !== [];
    }

    /** G36: `'csrf_protection' => 0|false|'0'|null` in the method (key folded, value anything but a true constant). */
    private function csrfSwitchedOff(ClassMethod $body, Scope $scope): bool
    {
        foreach (GateAst::find($body, static fn (Node $n): bool => $n instanceof Node\ArrayItem && $n->key !== null) as $item) {
            \assert($item instanceof Node\ArrayItem && $item->key !== null);
            if (in_array('csrf_protection', GateAst::strings($item->key, $scope), true)
                && $this->isOff($item->value, $scope)) {
                return true;
            }
        }

        return false;
    }

    /** The option value is off: a constant that is falsy (false, 0, '0', '', null). Unknown values count as on. */
    private function isOff(Expr $value, Scope $scope): bool
    {
        return GateAst::isFalse($value) || $scope->getType($value)->toBoolean()->isFalse()->yes();
    }

    /**
     * Helpers the action returns directly (`return $this->helper(...);`).
     *
     * @return list<string>
     */
    private function tailCalled(ClassMethod $method): array
    {
        $names = [];
        foreach (GateAst::find($method, static fn (Node $n): bool => $n instanceof Node\Stmt\Return_, true) as $return) {
            \assert($return instanceof Node\Stmt\Return_);
            $expr = $return->expr;
            if ($expr instanceof Expr\MethodCall && $expr->var instanceof Expr\Variable && $expr->var->name === 'this'
                && GateAst::callName($expr) !== null) {
                $names[] = (string) GateAst::callName($expr);
            }
        }

        return $names;
    }

    /** @param list<string> $deciders */
    private function isTokenCheck(Node $node, array $deciders = [], bool $form = false): bool
    {
        if (($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
            && in_array(GateAst::callName($node), self::TOKEN_CHECKS, true)) {
            return true;
        }
        // G37: a handled form's isSubmitted()/isValid() is a check where a condition uses it, not as a bare call.
        if ($form && GateAst::isMethodCall($node, 'isSubmitted', 'isValid')) {
            return true;
        }
        if ($deciders !== [] && $node instanceof Expr\MethodCall && $node->var instanceof Expr\Variable
            && $node->var->name === 'this' && in_array(GateAst::callName($node), $deciders, true)) {
            return true;
        }

        return GateAst::isMethodCall($node, 'isTokenValid')
            && GateAst::arg($node, 0) instanceof Expr\New_;
    }

    /**
     * Helpers that hand the token check back as their result (`return $this->isCsrfTokenValid(…)`): their call
     * protects only where the action itself decides on it (T4 C3), a bare `$this->check($request);` does not.
     *
     * @param list<ClassMethod> $helpers
     * @return list<string>
     */
    private function decidingHelpers(array $helpers): array
    {
        $names = [];
        foreach ($helpers as $helper) {
            [$contains, $decides] = $this->deciders($helper, [], false);
            foreach (GateAst::find($helper, static fn (Node $n): bool => $n instanceof Node\Stmt\Return_, true) as $return) {
                \assert($return instanceof Node\Stmt\Return_);
                if ($decides($return->expr)) {
                    $names[] = $helper->name->toLowerString();
                    break;
                }
            }
        }

        return $names;
    }

    /**
     * @param list<string> $deciders
     * @return array{callable(?Node): bool, callable(?Node): bool}
     */
    private function deciders(ClassMethod $body, array $deciders, bool $form): array
    {
        $contains = fn (?Node $n): bool => $n !== null
            && GateAst::find($n, fn (Node $x): bool => $this->isTokenCheck($x, $deciders, $form)) !== [];
        $variables = [];
        foreach (GateAst::find($body, static fn (Node $n): bool => $n instanceof Expr\Assign) as $assign) {
            if ($assign instanceof Expr\Assign && $assign->var instanceof Expr\Variable
                && is_string($assign->var->name) && $contains($assign->expr)) {
                $variables[] = $assign->var->name;
            }
        }
        $decides = static function (?Node $n) use ($contains, $variables): bool {
            if ($n === null) {
                return false;
            }
            if ($contains($n)) {
                return true;
            }

            return GateAst::find($n, static fn (Node $x): bool => $x instanceof Expr\Variable
                && in_array($x->name, $variables, true)) !== [];
        };

        return [$contains, $decides];
    }

    /**
     * A token check decides when its result ends the action: the condition of an if/elseif/while/match whose
     * failure branch returns or throws, a return, an expression with a throw (`$ok || throw ...`), or a variable
     * assigned from it and used in one of those. A positive guard `if (valid) { work }` counts only when nothing
     * after it writes (T4 C4). In a helper a `return` ends the helper, not the action: there only a throw counts.
     *
     * @param list<string> $deciders
     */
    private function tokenCheckDecides(ClassMethod $body, array $deciders = [], bool $helper = false, bool $form = false): bool
    {
        [, $decides] = $this->deciders($body, $deciders, $form);
        $ends = $helper
            ? static fn (array $stmts): bool => GateAst::find($stmts, static fn (Node $n): bool => $n instanceof Expr\Throw_
                || $n instanceof Expr\Exit_ || GateAst::isMethodCall($n, 'denyAccessUnlessGranted'), true) !== []
            : static fn (array $stmts): bool => GateAst::endsAction($stmts);
        $parents = null;

        foreach (GateAst::find($body, static fn (Node $n): bool => true, true) as $n) {
            if (($n instanceof Node\Stmt\If_ || $n instanceof Node\Stmt\ElseIf_ || $n instanceof Node\Stmt\While_)
                && $decides($n->cond)) {
                if ($this->refusing($n->cond, $decides)) {
                    // T4 C5: only the failure branch counts, not an `else { return }` after it.
                    if ($ends($n->stmts)) {
                        return true;
                    }
                    continue;
                }
                if ($this->negated($n->cond)) {
                    // G35: `!check && other` refuses only when `other` holds too — no guard.
                    continue;
                }
                if ($n->stmts !== [] && !$helper) {
                    $parents ??= GateAst::parents($body);
                    if (!$this->writesOutside($n, $body)) {
                        return true;
                    }
                }
            }
            if (!$helper && $n instanceof Node\Stmt\Return_ && $decides($n->expr)) {
                return true;
            }
            if ($n instanceof Node\Stmt\Expression && !$n->expr instanceof Expr\Assign && $decides($n->expr)
                && GateAst::find($n, static fn (Node $x): bool => $x instanceof Expr\Throw_) !== []) {
                return true;
            }
            if (!$helper && $n instanceof Expr\Match_) {
                // `match (true) { !valid => refuse, default => work }`: the arm decides.
                foreach ($n->arms as $arm) {
                    foreach ($arm->conds ?? [] as $armCond) {
                        if ($decides($armCond)) {
                            return true;
                        }
                    }
                }
            }
        }

        return false;
    }

    /**
     * G34: a write-like call outside the branch of the positive guard `if (valid) { … }` (before it, after it,
     * in its else): the guard then does not hold all the work.
     */
    private function writesOutside(Node\Stmt\If_|Node\Stmt\ElseIf_|Node\Stmt\While_ $guard, ClassMethod $method): bool
    {
        $inside = GateAst::find($guard->stmts, static fn (Node $n): bool => true);
        $writes = GateAst::find($method->stmts ?? [], function (Node $n) use ($inside): bool {
            $name = GateAst::callName($n);
            if ($name === null || in_array($name, self::NOT_WRITES, true) || in_array($n, $inside, true)) {
                return false;
            }
            // `$filters->restore()` on a local variable is no write; `$this->svc->restore()` and `$em->flush()` are.
            $receiver = $n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall ? $n->var : null;
            if ($receiver instanceof Expr\Variable && $receiver->name !== 'this'
                && !in_array($name, ['flush', 'persist'], true)) {
                return false;
            }
            foreach (self::WRITE_PREFIXES as $prefix) {
                if (str_starts_with($name, $prefix)) {
                    return true;
                }
            }

            return false;
        }, true);

        return $writes !== [];
    }

    /**
     * The condition refuses on an invalid token and nothing else: `!check`, `check === false`, `!a || !b`.
     * An `&&` never refuses on one operand (G35).
     *
     * @param callable(?Node): bool $decides
     */
    private function refusing(Expr $cond, callable $decides): bool
    {
        if ($cond instanceof Expr\BooleanNot) {
            return $decides($cond->expr);
        }
        if ($cond instanceof Expr\BinaryOp\BooleanOr || $cond instanceof Expr\BinaryOp\LogicalOr) {
            return $this->refusing($cond->left, $decides) || $this->refusing($cond->right, $decides);
        }
        if ($cond instanceof Expr\BinaryOp\Identical || $cond instanceof Expr\BinaryOp\Equal) {
            return (GateAst::isFalse($cond->left) && $decides($cond->right))
                || (GateAst::isFalse($cond->right) && $decides($cond->left));
        }
        if ($cond instanceof Expr\BinaryOp\NotIdentical || $cond instanceof Expr\BinaryOp\NotEqual) {
            return (GateAst::isTrue($cond->left) && $decides($cond->right))
                || (GateAst::isTrue($cond->right) && $decides($cond->left));
        }

        return false;
    }

    /** The condition asks for an invalid token: `!check`, `check === false`, `false === $ok`, `!$ok`. */
    private function negated(Expr $cond): bool
    {
        return GateAst::find($cond, static fn (Node $n): bool => $n instanceof Expr\BooleanNot
            || (($n instanceof Expr\BinaryOp\Identical || $n instanceof Expr\BinaryOp\Equal)
                && (GateAst::isFalse($n->left) || GateAst::isFalse($n->right)))
            || (($n instanceof Expr\BinaryOp\NotIdentical || $n instanceof Expr\BinaryOp\NotEqual)
                && (GateAst::isTrue($n->left) || GateAst::isTrue($n->right)))) !== [];
    }

    /**
     * T4 C1: the verbs of the action a `#[IsCsrfTokenValid(methods: [...])]` leaves out (empty: all checked).
     *
     * @param list<Node\Attribute> $attributes
     * @param list<string> $verbs
     * @return list<string>
     */
    private function verbsTheAttributesSkip(array $attributes, array $verbs, Scope $scope): array
    {
        $checked = [];
        foreach ($attributes as $attribute) {
            $methods = GateAst::arg($attribute, 2, 'methods');
            if ($methods === null) {
                return [];
            }
            foreach (GateAst::strings($methods, $scope) as $verb) {
                $checked[] = strtoupper(trim($verb));
            }
        }

        return array_values(array_diff(array_intersect($verbs, self::WRITE_VERBS), $checked));
    }

    /**
     * T4 C8: a FormType that switches CSRF off for every form of its kind (`'csrf_protection' => false` in its
     * defaults) leaves each controller's `handleRequest()` unprotected.
     *
     * @return list<IdentifierRuleError>
     */
    private function formCsrfOff(Node\Stmt\ClassLike $classNode, ClassReflection $class, string $file, Scope $scope): array
    {
        $errors = [];
        foreach ($classNode->getMethods() as $method) {
            if (GateAst::markerOnMember($file, '@csrf-exempt', $method)) {
                continue;
            }
            foreach (GateAst::find($method, fn (Node $n): bool => ($n instanceof Node\ArrayItem && $n->key !== null
                && in_array('csrf_protection', GateAst::strings($n->key, $scope), true)
                && !GateAst::isTrue($n->value))
                || (GateAst::isMethodCall($n, 'setDefault')
                    && in_array('csrf_protection', GateAst::strings(GateAst::arg($n, 0), $scope), true)
                    && !GateAst::isTrue(GateAst::arg($n, 1)))) as $off) {
                $errors[] = $this->error($file, $class, $method, 'form-csrf-off', 'FormType switches CSRF protection off '
                    . 'for every form of its kind: drop the option or mark the method `// @csrf-exempt: <reason>`.', $off->getStartLine());
            }
        }

        return $errors;
    }

    /**
     * First write of the method: flush()/persist()/remove() on a Doctrine object manager (also through a local
     * alias), and since T4 (C9) executeStatement() on a DBAL connection, a DQL UPDATE/DELETE, a repository
     * save()/remove() with flush, a lifecycle transition().
     */
    /** @return array{Node, string}|null the node of the first write and the name of the call */
    private function firstWrite(ClassMethod $method, ClassReflection $class, Scope $scope): ?array
    {
        foreach (GateAst::calls($method, $scope, true) as $call) {
            if ($call['kind'] !== 'method' && $call['kind'] !== 'callable') {
                continue;
            }
            $receiver = $call['receiver'];
            $name = $call['name'];
            $node = $call['node'];
            if ($receiver === null || $name === null) {
                continue;
            }
            if (in_array($name, ['flush', 'persist', 'remove'], true)
                && (GateAst::isMethodCall($receiver, 'getManager', 'getEntityManager', 'getManagerForClass')
                    || GateAst::isA($receiver, $class, $method, $scope, self::OBJECT_MANAGER))) {
                return [$node, $name];
            }
            if (in_array($name, ['executestatement', 'executeupdate'], true)
                && GateAst::isA($receiver, $class, $method, $scope, self::CONNECTION)) {
                return [$node, $name];
            }
            if ($name === 'createquery') {
                $dql = GateAst::arg($node, 0);
                $text = $dql === null ? null : GateAst::template($dql, $scope);
                if ($text !== null && preg_match('/^\s*(UPDATE|DELETE)\b/i', $text) === 1) {
                    return [$node, $name];
                }
            }
            // G38: `$qb->delete()|update()` run by `->execute()` / `->getQuery()->execute()`.
            if ($name === 'execute' && $this->bulkQueryBuilder($receiver, $method)) {
                return [$node, $name];
            }
            if (in_array($name, ['save', 'remove'], true) && GateAst::isTrue(GateAst::arg($node, 1, 'flush'))
                && GateAst::isA($receiver, $class, $method, $scope, self::REPOSITORY)) {
                return [$node, $name];
            }
            if ($name === 'transition' && GateAst::isA($receiver, $class, $method, $scope, self::LIFECYCLE)) {
                return [$node, $name];
            }
        }

        return null;
    }

    /**
     * The receiver of `->execute()` is a query builder chain that was switched to `delete()`/`update()`, in the
     * chain itself (`createQueryBuilder()->delete()->…->getQuery()`) or through its local variable
     * (`$qb = …->delete(…); …; $qb->getQuery()->execute()`).
     */
    private function bulkQueryBuilder(Expr $receiver, ClassMethod $method): bool
    {
        $names = $this->chainNames($receiver);
        $root = $receiver;
        while ($root instanceof Expr\MethodCall || $root instanceof Expr\NullsafeMethodCall) {
            $root = $root->var;
        }
        if ($root instanceof Expr\Variable && is_string($root->name)) {
            foreach (GateAst::find($method, static fn (Node $n): bool => $n instanceof Expr\Assign
                || $n instanceof Expr\MethodCall) as $other) {
                $chain = $other instanceof Expr\Assign ? ($other->var instanceof Expr\Variable
                    && $other->var->name === $root->name ? $other->expr : null) : $other;
                if ($chain === null) {
                    continue;
                }
                $base = $chain;
                while ($base instanceof Expr\MethodCall || $base instanceof Expr\NullsafeMethodCall) {
                    $base = $base->var;
                }
                if ($chain !== $other || ($base instanceof Expr\Variable && $base->name === $root->name)) {
                    $names = [...$names, ...$this->chainNames($chain)];
                }
            }
        }

        return in_array('getquery', $names, true) && array_intersect($names, ['delete', 'update']) !== [];
    }

    /** @return list<string> names of the method calls of a `a->b()->c()` chain */
    private function chainNames(Expr $chain): array
    {
        $names = [];
        while ($chain instanceof Expr\MethodCall || $chain instanceof Expr\NullsafeMethodCall) {
            $names[] = (string) GateAst::callName($chain);
            $chain = $chain->var;
        }

        return $names;
    }

    private function error(string $file, ClassReflection $class, Node $member, string $kind, string $message, int $line): IdentifierRuleError
    {
        $name = $member instanceof ClassMethod ? $member->name->toString() : '(class)';

        return RuleErrorBuilder::message(sprintf('Gate 65 [%s::%s#%s]: %s', GateAst::relative($file), $name, $kind, $message))
            ->identifier('gate65.' . str_replace('-', '', lcfirst(ucwords($kind, '-'))))
            ->line($line)
            ->build();
    }
}
