<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\ObjectType;

/**
 * Shared AST helpers of the gate rules (T3, 2026-11).
 *
 * The regex gates matched source text, so a comment counted as code, an alias, a line break, a constant or a
 * group use slipped past them, and every new spelling had to be caught one at a time. These rules read the
 * parsed tree PHPStan already has: names are resolved (aliases, group use, leading backslash), comments are not
 * code, constants are evaluated. Reviewed exceptions stay comment markers (`@csrf-exempt: <reason>`), read from
 * the file's comment tokens because php-parser does not attach a comment inside a method chain to any node.
 */
final class GateAst
{
    /** @var array<string, list<array{int, int, string}>> file => [startLine, endLine, text] */
    private static array $comments = [];

    /** @var list<\SplObjectStorage<Node, Node\FunctionLike>> enclosing function of each node, see withLocals() */
    private static array $functions = [];

    public static function finder(): NodeFinder
    {
        return new NodeFinder();
    }

    /**
     * Nodes below $nodes that match $filter, without descending into closures, arrow functions or nested classes
     * when $ownScopeOnly is set (code there runs elsewhere).
     *
     * @param Node|list<Node>|array<Node> $nodes
     * @param callable(Node): bool $filter
     * @return list<Node>
     */
    public static function find(Node|array $nodes, callable $filter, bool $ownScopeOnly = false): array
    {
        $visitor = new class ($filter, $ownScopeOnly) extends NodeVisitorAbstract {
            /** @var list<Node> */
            public array $found = [];

            /** @param callable(Node): bool $filter */
            public function __construct(private $filter, private readonly bool $ownScopeOnly)
            {
            }

            public function enterNode(Node $node): ?int
            {
                if (($this->filter)($node)) {
                    $this->found[] = $node;
                }
                if ($this->ownScopeOnly && ($node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction
                    || $node instanceof Node\Stmt\Class_)) {
                    return NodeTraverser::DONT_TRAVERSE_CHILDREN;
                }

                return null;
            }
        };
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse(is_array($nodes) ? array_values($nodes) : [$nodes]);

        return $visitor->found;
    }

    /**
     * Parent of every node below $root (php-parser keeps no parent links; PHPStan's tree must not be changed).
     *
     * @param Node|list<Node> $root
     * @return \SplObjectStorage<Node, Node>
     */
    public static function parents(Node|array $root): \SplObjectStorage
    {
        $map = new \SplObjectStorage();
        $visitor = new class ($map) extends NodeVisitorAbstract {
            /** @var list<Node> */
            private array $stack = [];

            /** @param \SplObjectStorage<Node, Node> $map */
            public function __construct(private readonly \SplObjectStorage $map)
            {
            }

            public function enterNode(Node $node): null
            {
                if ($this->stack !== []) {
                    $this->map[$node] = $this->stack[count($this->stack) - 1];
                }
                $this->stack[] = $node;

                return null;
            }

            public function leaveNode(Node $node): null
            {
                array_pop($this->stack);

                return null;
            }
        };
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse(is_array($root) ? array_values($root) : [$root]);

        return $map;
    }

    /** Lower-case name of a call (`foo` of `->foo()`, `::foo()`, `foo()`), null for a dynamic name. */
    public static function callName(Node $node): ?string
    {
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall
            || $node instanceof Expr\StaticCall) {
            return $node->name instanceof Node\Identifier ? $node->name->toLowerString() : null;
        }
        if ($node instanceof Expr\FuncCall) {
            return $node->name instanceof Node\Name ? strtolower($node->name->getLast()) : null;
        }

        return null;
    }

    public static function isMethodCall(Node $node, string ...$names): bool
    {
        return ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)
            && in_array(self::callName($node), array_map('strtolower', $names), true);
    }

    public static function isNull(?Node $node): bool
    {
        return $node instanceof Expr\ConstFetch && $node->name->toLowerString() === 'null';
    }

    public static function isFalse(?Node $node): bool
    {
        return $node instanceof Expr\ConstFetch && $node->name->toLowerString() === 'false';
    }

    public static function isTrue(?Node $node): bool
    {
        return $node instanceof Expr\ConstFetch && $node->name->toLowerString() === 'true';
    }

    /** First argument (or the named one) of a call / attribute, null when absent. */
    public static function arg(Node $call, int $position, ?string $name = null): ?Expr
    {
        $args = $call instanceof Node\Attribute ? $call->args
            : ($call instanceof Expr\CallLike && !$call->isFirstClassCallable() ? $call->getArgs() : []);
        foreach ($args as $i => $arg) {
            if ($name !== null && $arg->name !== null && $arg->name->toString() === $name) {
                return $arg->value;
            }
        }
        foreach ($args as $i => $arg) {
            if ($arg->name === null && $i === $position) {
                return $arg->value;
            }
        }

        return null;
    }

    /**
     * The constant strings an expression can be: what PHPStan evaluates (literals, class constants, `self::X`,
     * concatenation and sprintf of constants, the strings of a constant array) and, since G1a, what GateAst::fold()
     * resolves beyond the class scope (a local variable assigned constant strings, implode/strrev/strtolower… of
     * constants). Empty when not constant.
     *
     * @return list<string>
     */
    public static function strings(?Expr $expr, Scope $scope): array
    {
        if ($expr === null) {
            return [];
        }
        $values = [];
        $type = $scope->getType($expr);
        foreach ($type->getConstantStrings() as $string) {
            $values[] = $string->getValue();
        }
        foreach ($type->getConstantArrays() as $array) {
            foreach ($array->getValueTypes() as $value) {
                foreach ($value->getConstantStrings() as $string) {
                    $values[] = $string->getValue();
                }
            }
        }
        if ($values === []) {
            $values = self::foldArray($expr, $scope) ?? self::fold($expr, $scope) ?? [];
        }

        return $values;
    }

    /**
     * Runs $work while GateAst knows the enclosing function of every node below $root, so fold() can read the
     * assignments of a local variable. ClassLikeGateRule wraps every class rule in it.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function withLocals(Node $root, callable $work): mixed
    {
        $map = new \SplObjectStorage();
        $visitor = new class ($map) extends NodeVisitorAbstract {
            /** @var list<Node\FunctionLike> */
            private array $stack = [];

            /** @param \SplObjectStorage<Node, Node\FunctionLike> $map */
            public function __construct(private readonly \SplObjectStorage $map)
            {
            }

            public function enterNode(Node $node): null
            {
                if ($this->stack !== []) {
                    $this->map[$node] = $this->stack[count($this->stack) - 1];
                }
                if ($node instanceof Node\FunctionLike) {
                    $this->stack[] = $node;
                }

                return null;
            }

            public function leaveNode(Node $node): null
            {
                if ($node instanceof Node\FunctionLike) {
                    array_pop($this->stack);
                }

                return null;
            }
        };
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse([$root]);
        self::$functions[] = $map;
        try {
            return $work();
        } finally {
            array_pop(self::$functions);
        }
    }

    /**
     * The enclosing-function map of withLocals() for a rule that is not a class rule: an Expr rule builds it when
     * PHPStan enters a method or function (InClassMethodNode / InFunctionNode come before the body) and runs
     * GateAst inside useLocals().
     *
     * @return \SplObjectStorage<Node, Node\FunctionLike>
     */
    public static function localsOf(Node $root): \SplObjectStorage
    {
        return self::withLocals($root, static fn (): \SplObjectStorage => self::$functions[count(self::$functions) - 1]);
    }

    /**
     * @template T
     * @param \SplObjectStorage<Node, Node\FunctionLike>|null $map
     * @param callable(): T $work
     * @return T
     */
    public static function useLocals(?\SplObjectStorage $map, callable $work): mixed
    {
        if ($map === null) {
            return $work();
        }
        self::$functions[] = $map;
        try {
            return $work();
        } finally {
            array_pop(self::$functions);
        }
    }

    /** The function, method, closure or arrow function $node sits in (known inside withLocals()). */
    public static function functionOf(Node $node): ?Node\FunctionLike
    {
        $map = self::$functions[count(self::$functions) - 1] ?? null;

        return $map !== null && $map->offsetExists($node) ? $map[$node] : null;
    }

    /**
     * The strings an expression can be, folded beyond PHPStan's class scope (G1a): literals, constants (through the
     * scope), concatenation, interpolation, ternary/coalesce (both sides), the pure string functions below with
     * constant arguments (`implode('_', ['', 'security', 'main'])`, `strrev('niam_ytiruces_')`) and a local variable
     * whose every assignment in the enclosing function folds (`$m = 'set' . 'NoOrganisation'; …$m`). Null when one
     * part is not decidable (a parameter, a call result, a variable assigned from one).
     *
     * @return list<string>|null
     */
    public static function fold(?Expr $expr, Scope $scope, int $depth = 0): ?array
    {
        if ($expr === null || $depth > 6) {
            return null;
        }
        $constants = [];
        foreach ($scope->getType($expr)->getConstantStrings() as $string) {
            $constants[] = $string->getValue();
        }
        if ($constants !== []) {
            return $constants;
        }
        if ($expr instanceof Node\Scalar\String_) {
            return [$expr->value];
        }
        if ($expr instanceof Node\Scalar\Int_) {
            return [(string) $expr->value];
        }
        if ($expr instanceof Expr\BinaryOp\Concat) {
            return self::product([self::fold($expr->left, $scope, $depth + 1), self::fold($expr->right, $scope, $depth + 1)]);
        }
        if ($expr instanceof Node\Scalar\InterpolatedString) {
            $parts = [];
            foreach ($expr->parts as $part) {
                $parts[] = $part instanceof Node\InterpolatedStringPart ? [$part->value] : self::fold($part, $scope, $depth + 1);
            }

            return self::product($parts);
        }
        if ($expr instanceof Expr\Ternary) {
            $if = $expr->if === null ? self::fold($expr->cond, $scope, $depth + 1) : self::fold($expr->if, $scope, $depth + 1);
            $else = self::fold($expr->else, $scope, $depth + 1);

            return $if === null || $else === null ? null : array_values(array_unique([...$if, ...$else]));
        }
        if ($expr instanceof Expr\BinaryOp\Coalesce) {
            $left = self::fold($expr->left, $scope, $depth + 1);
            $right = self::fold($expr->right, $scope, $depth + 1);

            return $left === null || $right === null ? null : array_values(array_unique([...$left, ...$right]));
        }
        if ($expr instanceof Expr\Assign) {
            return self::fold($expr->expr, $scope, $depth + 1);
        }
        if ($expr instanceof Expr\FuncCall && $expr->name instanceof Node\Name && !$expr->isFirstClassCallable()) {
            return self::foldCall($expr, $scope, $depth);
        }
        if ($expr instanceof Expr\Variable && is_string($expr->name)) {
            $values = [];
            foreach (self::assignedValues($expr) as $value) {
                $folded = self::fold($value, $scope, $depth + 1);
                if ($folded === null) {
                    return null;
                }
                $values = [...$values, ...$folded];
            }

            return $values === [] ? null : array_values(array_unique($values));
        }

        return null;
    }

    /**
     * Strings of an array literal (or a local variable holding one), one per item; null when an item is not
     * decidable or spread.
     *
     * @return list<string>|null
     */
    public static function foldArray(?Expr $expr, Scope $scope, int $depth = 0): ?array
    {
        if ($expr instanceof Expr\Variable && is_string($expr->name) && $depth < 6) {
            $values = [];
            foreach (self::assignedValues($expr) as $value) {
                $folded = self::foldArray($value, $scope, $depth + 1);
                if ($folded === null) {
                    return null;
                }
                $values = [...$values, ...$folded];
            }

            return $values === [] ? null : $values;
        }
        if (!$expr instanceof Expr\Array_) {
            return null;
        }
        $values = [];
        foreach ($expr->items as $item) {
            if ($item === null || $item->unpack) {
                return null;
            }
            $folded = self::fold($item->value, $scope, $depth + 1);
            if ($folded === null || count($folded) !== 1) {
                return null;
            }
            $values[] = $folded[0];
        }

        return $values;
    }

    /**
     * Expressions assigned to the local variable $var in its function: `$v = …`, `$v ??= …`/`.=` make it
     * undecidable. A closure's `use ($v)` and an arrow function read the variable of the function around them.
     *
     * @return list<Expr> empty when the variable has an assignment fold cannot follow (or none)
     */
    private static function assignedValues(Expr\Variable $var): array
    {
        $name = $var->name;
        $fn = self::functionOf($var);
        while ($fn instanceof Expr\ArrowFunction || ($fn instanceof Expr\Closure && array_filter(
            $fn->uses,
            static fn (Node\ClosureUse $use): bool => $use->var->name === $name && !$use->byRef,
        ) !== [])) {
            $fn = self::functionOf($fn);
        }
        if ($fn === null) {
            return [];
        }
        foreach ($fn->getParams() as $param) {
            if ($param->var instanceof Expr\Variable && $param->var->name === $name) {
                return [];
            }
        }
        $values = [];
        $undecidable = false;
        foreach (self::find($fn->getStmts() ?? [], static function (Node $n) use ($name, &$undecidable): bool {
            if (($n instanceof Expr\AssignOp || $n instanceof Expr\AssignRef) && $n->var instanceof Expr\Variable
                && $n->var->name === $name) {
                $undecidable = true;
            }
            $target = static fn (?Node $x): bool => $x !== null && self::find($x, static fn (Node $v): bool => $v instanceof Expr\Variable
                && $v->name === $name) !== [];
            if (($n instanceof Node\Stmt\Foreach_ && ($target($n->valueVar) || $target($n->keyVar)))
                || ($n instanceof Expr\Assign && ($n->var instanceof Expr\List_ || $n->var instanceof Expr\Array_) && $target($n->var))) {
                $undecidable = true; // foreach and destructuring: the value comes from elsewhere
            }

            return $n instanceof Expr\Assign && $n->var instanceof Expr\Variable && $n->var->name === $name;
        }, true) as $assign) {
            \assert($assign instanceof Expr\Assign);
            $values[] = $assign->expr;
        }

        return $undecidable ? [] : $values;
    }

    /** Pure string functions fold() evaluates when every argument folds. */
    private const PURE = ['sprintf', 'vsprintf', 'implode', 'join', 'strrev', 'strtolower', 'strtoupper', 'ucfirst',
        'lcfirst', 'ucwords', 'trim', 'ltrim', 'rtrim', 'str_replace', 'substr', 'str_repeat', 'basename', 'dirname',
        'mb_strtolower', 'mb_strtoupper', 'strval', 'base64_decode', 'hex2bin', 'chr', 'str_pad', 'strtr'];

    /** @return list<string>|null */
    private static function foldCall(Expr\FuncCall $call, Scope $scope, int $depth): ?array
    {
        $name = strtolower(ltrim((string) $call->name, '\\'));
        if (!in_array($name, self::PURE, true)) {
            return null;
        }
        $args = [];
        foreach ($call->getArgs() as $arg) {
            if ($arg->unpack) {
                return null;
            }
            $array = $arg->value instanceof Expr\Array_ || $arg->value instanceof Expr\Variable
                ? self::foldArray($arg->value, $scope, $depth + 1) : null;
            if ($array !== null) {
                $args[] = [$array];
                continue;
            }
            $folded = self::fold($arg->value, $scope, $depth + 1);
            if ($folded === null || count($folded) !== 1) {
                return null;
            }
            $args[] = [$folded[0]];
        }
        try {
            $result = ($name === 'join' ? 'implode' : $name)(...array_map(static fn (array $a): mixed => $a[0], $args));
        } catch (\Throwable) {
            return null;
        }

        return is_string($result) ? [$result] : null;
    }

    /**
     * @param list<list<string>|null> $parts
     * @return list<string>|null
     */
    private static function product(array $parts): ?array
    {
        $result = [''];
        foreach ($parts as $part) {
            if ($part === null) {
                return null;
            }
            $next = [];
            foreach ($result as $prefix) {
                foreach ($part as $value) {
                    $next[] = $prefix . $value;
                }
            }
            $result = array_slice(array_values(array_unique($next)), 0, 32);
        }

        return $result;
    }

    /**
     * Text of an expression that builds a string from parts: constant parts as they are, every other part
     * replaced by `%s` (so `'x.' . $f . ' IS NULL'` reads `x.%s IS NULL`). Null when no part is a string.
     */
    public static function template(Expr $expr, Scope $scope): ?string
    {
        if ($expr instanceof Node\Scalar\String_) {
            return $expr->value;
        }
        if ($expr instanceof Expr\BinaryOp\Concat) {
            $left = self::template($expr->left, $scope);
            $right = self::template($expr->right, $scope);

            return $left === null && $right === null ? null : ($left ?? '%s') . ($right ?? '%s');
        }
        if ($expr instanceof Node\Scalar\InterpolatedString) {
            $text = '';
            foreach ($expr->parts as $part) {
                $text .= $part instanceof Node\InterpolatedStringPart ? $part->value : '%s';
            }

            return $text;
        }
        if ($expr instanceof Expr\FuncCall && self::callName($expr) === 'sprintf') {
            $format = self::arg($expr, 0);
            if ($format === null) {
                return null;
            }
            $text = self::template($format, $scope);
            // All arguments constant: fold the call (`sprintf('%s_%s', '_security', 'main')`).
            $values = [];
            foreach (array_slice($expr->getArgs(), 1) as $arg) {
                $value = $arg->unpack ? null : self::template($arg->value, $scope);
                if ($value === null || str_contains($value, '%s')) {
                    return $text;
                }
                $values[] = $value;
            }
            if ($text !== null && $values !== []) {
                try {
                    return vsprintf($text, $values);
                } catch (\ValueError) {
                    return $text;
                }
            }

            return $text;
        }
        $strings = self::strings($expr, $scope);
        if ($strings === [] && $expr instanceof Expr\Variable && is_string($expr->name)) {
            // `$getter = 'get' . ucfirst($field); …$getter`: the template of its one assignment
            $values = self::assignedValues($expr);

            return count($values) === 1 ? self::template($values[0], $scope) : null;
        }

        return count($strings) === 1 ? $strings[0] : null;
    }

    /**
     * Every call below $nodes in every spelling the gates must see as the same call (G1a): `->m()`, `?->m()`,
     * `X::m()`, `m()`, the first-class callable `->m(...)`, a name built from constants (`->{'set' . 'Status'}()`,
     * `$m = 'setStatus'; ->{$m}()`), an array callable `[$o, 'm']` / `[X::class, 'm']` wherever it stands
     * (`call_user_func`, `array_map`, `Closure::fromCallable`, `[$o, 'm']()`), a string callable `'X::m'` / `'m'`
     * handed to call_user_func(_array), and `$f = 'unlink'; $f($path)`. A name that does not fold is reported
     * with name null (Gate 107 refuses such calls in src/).
     *
     * @param Node|list<Node>|array<Node> $nodes
     * @return list<array{node: Node, receiver: ?Expr, class: ?string, name: ?string, args: list<Node\Arg>, kind: string}>
     *         kind: method (receiver set), static (class set), function, callable (array/string callable)
     */
    public static function calls(Node|array $nodes, Scope $scope, bool $ownScopeOnly = false): array
    {
        $calls = [];
        $names = static fn (?Expr $expr): array => $expr === null ? [] : array_map('strtolower', self::fold($expr, $scope) ?? []);
        foreach (self::find($nodes, static fn (Node $n): bool => $n instanceof Expr\CallLike || $n instanceof Expr\Array_, $ownScopeOnly) as $n) {
            $args = $n instanceof Expr\CallLike && !$n->isFirstClassCallable() ? $n->getArgs() : [];
            if ($n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall) {
                $list = $n->name instanceof Node\Identifier ? [$n->name->toLowerString()] : $names($n->name);
                foreach ($list === [] ? [null] : $list as $name) {
                    $calls[] = ['node' => $n, 'receiver' => $n->var, 'class' => null, 'name' => $name, 'args' => $args, 'kind' => 'method'];
                }
            } elseif ($n instanceof Expr\StaticCall) {
                $class = $n->class instanceof Node\Name ? ltrim($n->class->toString(), '\\') : null;
                $list = $n->name instanceof Node\Identifier ? [$n->name->toLowerString()] : $names($n->name);
                foreach ($list === [] ? [null] : $list as $name) {
                    $calls[] = ['node' => $n, 'receiver' => $n->class instanceof Expr ? $n->class : null, 'class' => $class,
                        'name' => $name, 'args' => $args, 'kind' => 'static'];
                }
            } elseif ($n instanceof Expr\FuncCall) {
                $list = $n->name instanceof Node\Name ? [strtolower($n->name->getLast())] : (
                    $n->name instanceof Expr\Array_ ? [] : $names($n->name)
                );
                if (!$n->name instanceof Expr\Array_) {
                    foreach ($list === [] ? [null] : $list as $name) {
                        $calls[] = ['node' => $n, 'receiver' => null, 'class' => null, 'name' => $name, 'args' => $args, 'kind' => 'function'];
                    }
                }
                if (in_array($list[0] ?? null, ['call_user_func', 'call_user_func_array', 'forward_static_call',
                    'forward_static_call_array'], true)) {
                    $first = self::arg($n, 0);
                    foreach ($first instanceof Expr\Array_ ? [] : $names($first) as $string) {
                        // 'X::m' or 'unlink' as a string callable
                        [$class, $method] = str_contains($string, '::') ? explode('::', $string, 2) : [null, $string];
                        $calls[] = ['node' => $n, 'receiver' => null, 'class' => $class, 'name' => $method,
                            'args' => array_slice($args, 1), 'kind' => 'callable'];
                    }
                }
            } elseif ($n instanceof Expr\Array_ && count($n->items) === 2 && $n->items[0] !== null && $n->items[1] !== null
                && $n->items[0]->key === null && $n->items[1]->key === null && !$n->items[0]->unpack) {
                $target = $n->items[0]->value;
                $class = null;
                if ($target instanceof Expr\ClassConstFetch && $target->class instanceof Node\Name
                    && $target->name instanceof Node\Identifier && $target->name->toLowerString() === 'class') {
                    $class = ltrim($target->class->toString(), '\\');
                } elseif (!$scope->getType($target)->isObject()->yes() && !$target instanceof Expr\Variable
                    && !$target instanceof Expr\PropertyFetch && !$target instanceof Expr\MethodCall
                    && !$target instanceof Expr\New_) {
                    continue; // ['a', 'b'] is a list, not a callable
                }
                foreach ($names($n->items[1]->value) as $name) {
                    if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) === 1) {
                        $calls[] = ['node' => $n, 'receiver' => $class === null ? $target : null, 'class' => $class,
                            'name' => $name, 'args' => [], 'kind' => 'callable'];
                    }
                }
            }
        }

        return $calls;
    }

    /**
     * True when $node never runs: inside `if (false)` / `while (false)` / an `elseif (false)`, on the right of
     * `false &&` or `true ||`, or after a return/throw/exit/continue/break in the same statement list (G1a: a guard
     * call in dead code protected nothing, G89/G99/G113).
     *
     * @param \SplObjectStorage<Node, Node> $parents
     */
    public static function dead(Node $node, \SplObjectStorage $parents, Scope $scope): bool
    {
        $child = $node;
        while (isset($parents[$child])) {
            $parent = $parents[$child];
            if (($parent instanceof Node\Stmt\If_ || $parent instanceof Node\Stmt\ElseIf_ || $parent instanceof Node\Stmt\While_)
                && in_array($child, $parent->stmts, true) && $scope->getType($parent->cond)->toBoolean()->isFalse()->yes()) {
                return true;
            }
            if (($parent instanceof Expr\BinaryOp\BooleanAnd || $parent instanceof Expr\BinaryOp\LogicalAnd)
                && $child === $parent->right && $scope->getType($parent->left)->toBoolean()->isFalse()->yes()) {
                return true;
            }
            if (($parent instanceof Expr\BinaryOp\BooleanOr || $parent instanceof Expr\BinaryOp\LogicalOr)
                && $child === $parent->right && $scope->getType($parent->left)->toBoolean()->isTrue()->yes()) {
                return true;
            }
            if ($parent instanceof Expr\Ternary && $parent->if !== null) {
                $cond = $scope->getType($parent->cond)->toBoolean();
                if (($child === $parent->if && $cond->isFalse()->yes()) || ($child === $parent->else && $cond->isTrue()->yes())) {
                    return true;
                }
            }
            if ($child instanceof Node\Stmt) {
                foreach ($parent->getSubNodeNames() as $sub) {
                    $list = $parent->{$sub};
                    if (!is_array($list) || !in_array($child, $list, true)) {
                        continue;
                    }
                    foreach ($list as $sibling) {
                        if ($sibling === $child) {
                            break;
                        }
                        if ($sibling instanceof Node\Stmt\Return_ || $sibling instanceof Node\Stmt\Continue_
                            || $sibling instanceof Node\Stmt\Break_
                            || ($sibling instanceof Node\Stmt\Expression && ($sibling->expr instanceof Expr\Throw_
                                || $sibling->expr instanceof Expr\Exit_))) {
                            return true;
                        }
                    }
                }
            }
            if ($parent instanceof Node\FunctionLike) {
                return false; // the body of a function is checked above; a caller of it is another question
            }
            $child = $parent;
        }

        return false;
    }

    /** True for an App class (an anonymous class by its file: under src/, not vendor/). */
    public static function isAppCode(ClassReflection $class, string $file): bool
    {
        if ($class->isAnonymous()) {
            $path = str_replace('\\', '/', $class->getFileName() ?? $file);

            return str_contains($path, '/src/') && !str_contains($path, '/vendor/');
        }

        return str_starts_with($class->getName(), 'App\\') && !str_starts_with($class->getName(), 'App\\Tests\\');
    }

    /**
     * Class names an expression is typed as, from what is known without flow analysis: `$this->prop` (declared
     * property type), a parameter of $method, `new X`, `X::create()`-less locals assigned once from one of these.
     *
     * @return list<string>
     */
    public static function classesOf(Expr $expr, ClassReflection $class, ?Node $method, Scope $scope): array
    {
        if ($expr instanceof Expr\New_ && $expr->class instanceof Node\Name) {
            return [$expr->class->toString()];
        }
        if ($expr instanceof Expr\PropertyFetch && $expr->var instanceof Expr\Variable && $expr->var->name === 'this'
            && $expr->name instanceof Node\Identifier && $class->hasProperty($expr->name->toString())) {
            return $class->getProperty($expr->name->toString(), $scope)->getReadableType()->getReferencedClasses();
        }
        if ($expr instanceof Expr\Variable && is_string($expr->name) && $method instanceof Node\FunctionLike) {
            foreach ($method->getParams() as $param) {
                if ($param->var instanceof Expr\Variable && $param->var->name === $expr->name) {
                    return self::typeNames($param->type);
                }
            }
            $names = [];
            foreach (self::find($method, static fn (Node $n): bool => $n instanceof Expr\Assign
                && $n->var instanceof Expr\Variable && $n->var->name === $expr->name) as $assign) {
                if ($assign instanceof Expr\Assign && !$assign->expr instanceof Expr\Variable) {
                    $names = [...$names, ...self::classesOf($assign->expr, $class, $method, $scope)];
                }
            }

            return $names;
        }
        if (self::isMethodCall($expr, 'getManager', 'getEntityManager', 'getManagerForClass')) {
            // `$em = $this->doctrine->getManager();` (T4 C9: a local alias of the registry's manager)
            return ['Doctrine\Persistence\ObjectManager'];
        }
        if (self::isMethodCall($expr, 'getConnection')) {
            return ['Doctrine\DBAL\Connection'];
        }
        if ($expr instanceof Expr\MethodCall || $expr instanceof Expr\StaticCall || $expr instanceof Expr\FuncCall) {
            // A call typed by PHPStan (`$this->registry->getRepository(X::class)`, factories): its return type.
            return $scope->getType($expr)->getReferencedClasses();
        }

        return [];
    }

    /** True when the expression is typed as (a subclass of) one of $types. */
    public static function isA(Expr $expr, ClassReflection $class, ?Node $method, Scope $scope, string ...$types): bool
    {
        foreach (self::classesOf($expr, $class, $method, $scope) as $name) {
            foreach ($types as $type) {
                if ((new ObjectType($type))->isSuperTypeOf(new ObjectType($name))->yes()) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function typeNames(?Node $type): array
    {
        if ($type instanceof Node\Name) {
            return [$type->toString()];
        }
        if ($type instanceof Node\NullableType) {
            return self::typeNames($type->type);
        }
        if ($type instanceof Node\UnionType || $type instanceof Node\IntersectionType) {
            return array_merge(...array_map(self::typeNames(...), $type->types));
        }

        return [];
    }

    /**
     * Comments of the file as [startLine, endLine, text], read from the tokens (a comment inside a method chain
     * belongs to no AST node).
     *
     * @return list<array{int, int, string}>
     */
    public static function comments(string $file): array
    {
        if (!isset(self::$comments[$file])) {
            $list = [];
            $code = is_file($file) ? (string) file_get_contents($file) : '';
            foreach (\PhpToken::tokenize($code) as $token) {
                if ($token->is([T_COMMENT, T_DOC_COMMENT])) {
                    $list[] = [$token->line, $token->line + substr_count($token->text, "\n"), $token->text];
                }
            }
            self::$comments[$file] = $list;
        }

        return self::$comments[$file];
    }

    /**
     * A reviewed marker (`@csrf-exempt: <reason>`) in a comment of lines $from..$to. The marker needs text after
     * the colon, so a bare marker does not count; a marker inside a string literal is no comment and does not count.
     */
    public static function hasMarker(string $file, string $marker, int $from, int $to): bool
    {
        $pattern = '/' . preg_quote($marker, '/') . ':[ \t]*[^\s*\/]/';
        foreach (self::comments($file) as [$start, $end, $text]) {
            if ($end >= $from && $start <= $to && preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * The marker in the lead of a class member: its doc comment, comments above it and between its attributes,
     * down to the line of its name.
     */
    public static function markerOnMember(string $file, string $marker, Node $member): bool
    {
        $from = $member->getStartLine();
        foreach ($member->getComments() as $comment) {
            $from = min($from, $comment->getStartLine());
        }
        $to = $member instanceof ClassMethod || $member instanceof Node\Stmt\Class_
            ? ($member->name?->getStartLine() ?? $member->getStartLine()) : $member->getStartLine();

        return self::hasMarker($file, $marker, $from, $to);
    }

    /**
     * The marker on a statement: in its own comments, on its first line, or in the comment block directly above
     * the line (up to three lines, as the textual gate allowed).
     */
    public static function markerNear(string $file, string $marker, Node $node): bool
    {
        $line = $node->getStartLine();
        foreach ($node->getComments() as $comment) {
            $line = min($line, $comment->getStartLine());
        }

        return self::hasMarker($file, $marker, $line - 3, $node->getStartLine());
    }

    /**
     * The marker on line $line itself or in the comment block directly above it (contiguous comment lines; a line
     * of code ends the block, so a marker of the previous statement does not carry over).
     */
    public static function markerAbove(string $file, string $marker, int $line): bool
    {
        $pattern = '/' . preg_quote($marker, '/') . ':[ \t]*[^\s*\/]/';
        $byEnd = [];
        foreach (self::comments($file) as [$start, $end, $text]) {
            if ($start <= $line && $end >= $line && preg_match($pattern, $text) === 1) {
                return true;
            }
            $byEnd[$end][] = [$start, $text];
        }
        $next = $line - 1;
        while (isset($byEnd[$next])) {
            $start = $next;
            foreach ($byEnd[$next] as [$commentStart, $text]) {
                if (preg_match($pattern, $text) === 1) {
                    return true;
                }
                $start = min($start, $commentStart);
            }
            $next = $start - 1;
        }

        return false;
    }

    /** Relative path of a file inside the repository (`src/...`), for messages and allow lists. */
    public static function relative(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $pos = strrpos($file, '/src/');
        if ($pos === false) {
            $pos = strrpos($file, '/tests/');
        }

        return $pos === false ? $file : substr($file, $pos + 1);
    }

    /** Statements below a node that end the action: return, throw, exit, or a call that throws an access error. */
    public static function endsAction(Node|array $nodes): bool
    {
        return self::find($nodes, static fn (Node $n): bool => $n instanceof Node\Stmt\Return_
            || $n instanceof Expr\Throw_ || $n instanceof Expr\Exit_
            || self::isMethodCall($n, 'denyAccessUnlessGranted'), true) !== [];
    }

    /** Route attributes (`#[Route]`) of a class member. @return list<Node\Attribute> */
    public static function attributes(Node $member, string ...$classes): array
    {
        $found = [];
        if (!property_exists($member, 'attrGroups')) {
            return [];
        }
        foreach ($member->attrGroups as $group) {
            foreach ($group->attrs as $attr) {
                if (in_array(ltrim($attr->name->toString(), '\\'), $classes, true)) {
                    $found[] = $attr;
                }
            }
        }

        return $found;
    }
}
