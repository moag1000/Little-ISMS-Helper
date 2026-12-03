<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * `#[OnlyCalledFrom]` (G1a, Welle 13; replaces FulfillmentSingleWriterRule = Gate 85 type part and
 * NoDirectSetStatusRule): a method carrying the attribute is called only by its declaring class and the callers
 * the attribute names. One attribute on the method instead of a list of allowed callers in a rule: the rule holds
 * for every path, also for the import, REST, MCP or job nobody thought of.
 *
 * Reads the receiver's TYPE with PHPStan's flow-sensitive scope, so it sees every spelling of the call:
 * `->m()`, `?->m()`, `X::m()`, the first-class callable `->m(...)`, `->{'m'}()`, `$n = 'm'; ->{$n}()`,
 * `[$o, 'm']` wherever it stands (call_user_func, array_map, Closure::fromCallable) and `'X::m'` handed to
 * call_user_func. A name that does not fold is Gate 107's (DynamicCallRule).
 *
 * The write a setter guards is also refused as bulk SQL: a DQL/SQL `UPDATE <entity|table> … SET <property|column>`
 * (createQuery, executeStatement, executeQuery, prepare, exec) or a QueryBuilder `->update(Entity)` chain with
 * `->set('x.<property>', …)` outside the allowed callers (G10, G11, G23).
 *
 * Not decidable: a receiver typed `mixed` (an untyped array element, a `mixed` parameter, G16/G21) — PHPStan
 * level max would report `method.nonObject`; the project runs level 5.
 *
 * @implements Rule<Expr>
 */
final class OnlyCalledFromRule implements Rule
{
    private const ATTRIBUTE = 'App\Attribute\OnlyCalledFrom';
    private const SQL_CALLS = ['createquery', 'executestatement', 'executequery', 'executeupdate', 'prepare', 'exec', 'query'];

    /** @var array<string, list<array{class: ClassReflection, method: string, property: string, column: string, table: string}>>|null */
    private ?array $guarded = null;

    /** @var array<string, true> */
    private array $reported = [];

    /** @param list<string> $entityDirectories where entities with guarded setters live (bulk-update check) */
    public function __construct(
        private readonly ReflectionProvider $reflectionProvider,
        private readonly array $entityDirectories = [__DIR__ . '/../../../../src/Entity'],
    ) {
    }

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $caller = $scope->getClassReflection();
        if ($caller === null || !GateAst::isAppCode($caller, $scope->getFile())) {
            return [];
        }
        if ($node instanceof MethodCallableNode || $node instanceof StaticMethodCallableNode) {
            $node = $node->getOriginalNode(); // `->m(...)`: PHPStan hands the first-class callable over as its own node
        }
        $errors = [];
        foreach ($this->targets($node, $scope) as [$types, $name]) {
            foreach ($types as $type) {
                foreach ($type->getObjectClassReflections() as $class) {
                    if (!$class->hasMethod($name)) {
                        continue;
                    }
                    $method = $class->getMethod($name, $scope);
                    $rule = $this->attribute($method->getAttributes());
                    if ($rule === null || $this->allowed($caller, $method->getDeclaringClass(), $rule['callers'])
                        || GateAst::markerAbove($scope->getFile(), $rule['marker'], $node->getStartLine())) {
                        continue;
                    }
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s::%s() is #[OnlyCalledFrom] — %s. Called from %s; mark a reviewed exception `// %s: <reason>`.',
                        $method->getDeclaringClass()->getDisplayName(),
                        $method->getName(),
                        $rule['reason'],
                        $caller->getDisplayName(),
                        $rule['marker'],
                    ))->identifier($rule['identifier'])->line($node->getStartLine())->build();
                    break 3;
                }
            }
        }

        $unique = [];
        foreach ([...$errors, ...$this->bulkUpdate($node, $scope, $caller)] as $error) {
            // `?->` is visited twice (as itself and as the MethodCall PHPStan builds from it)
            $key = $scope->getFile() . ':' . $error->getLine() . ':' . $error->getIdentifier() . ':' . $error->getMessage();
            if (!isset($this->reported[$key])) {
                $this->reported[$key] = true;
                $unique[] = $error;
            }
        }

        return $unique;
    }

    /**
     * The receiver types and the method name of $node when it is a call in one of the spellings above.
     *
     * @return list<array{list<Type>, string}>
     */
    private function targets(Node $node, Scope $scope): array
    {
        $names = static function (Node $name) use ($scope): array {
            if ($name instanceof Node\Identifier) {
                return [$name->toString()];
            }

            return $name instanceof Expr ? GateAst::fold($name, $scope) ?? [] : [];
        };
        $classType = function (Node $class) use ($scope): ?Type {
            if ($class instanceof Node\Name) {
                $resolved = $scope->resolveName($class);

                return $this->reflectionProvider->hasClass($resolved) ? new ObjectType($resolved) : null;
            }

            return $class instanceof Expr ? $this->objectOf($scope->getType($class)) : null;
        };
        $targets = [];
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            foreach ($names($node->name) as $name) {
                $targets[] = [[$scope->getType($node->var)], $name];
            }
        } elseif ($node instanceof Expr\StaticCall) {
            $type = $classType($node->class);
            foreach ($type === null ? [] : $names($node->name) as $name) {
                $targets[] = [[$type], $name];
            }
        } elseif ($node instanceof Expr\Array_ && count($node->items) === 2 && $node->items[0] !== null
            && $node->items[1] !== null && $node->items[0]->key === null && !$node->items[0]->unpack) {
            $type = $this->objectOf($scope->getType($node->items[0]->value));
            foreach ($type === null ? [] : GateAst::fold($node->items[1]->value, $scope) ?? [] as $name) {
                $targets[] = [[$type], $name];
            }
        } elseif ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
            && in_array(strtolower($node->name->getLast()), ['call_user_func', 'call_user_func_array'], true)) {
            foreach (GateAst::fold(GateAst::arg($node, 0), $scope) ?? [] as $callable) {
                if (str_contains($callable, '::')) {
                    [$class, $name] = explode('::', ltrim($callable, '\\'), 2);
                    if ($this->reflectionProvider->hasClass($class)) {
                        $targets[] = [[new ObjectType($class)], $name];
                    }
                }
            }
        }

        return $targets;
    }

    /** The object a type stands for, also a class-string (`[X::class, 'm']`). */
    private function objectOf(Type $type): ?Type
    {
        if ($type->getObjectClassReflections() !== []) {
            return $type;
        }
        $names = [];
        foreach ($type->getConstantStrings() as $string) {
            if ($this->reflectionProvider->hasClass($string->getValue())) {
                $names[] = new ObjectType($string->getValue());
            }
        }
        if ($names !== []) {
            return $names[0];
        }
        $object = $type->getClassStringObjectType();

        return $object->getObjectClassReflections() !== [] ? $object : null;
    }

    /**
     * @param list<\PHPStan\Reflection\AttributeReflection> $attributes
     * @return array{callers: list<string>, reason: string, marker: string, identifier: string}|null
     */
    private function attribute(array $attributes): ?array
    {
        foreach ($attributes as $attribute) {
            if ($attribute->getName() !== self::ATTRIBUTE) {
                continue;
            }
            $args = $attribute->getArgumentTypes();
            $string = static fn (string $key): ?string => isset($args[$key]) && count($args[$key]->getConstantStrings()) === 1
                ? $args[$key]->getConstantStrings()[0]->getValue() : null;
            $rule = ['callers' => [], 'reason' => 'see the attribute', 'marker' => '@only-called-from-ok',
                'identifier' => 'onlyCalledFrom.call'];
            $preset = $string('preset');
            if ($preset !== null) {
                $presets = $this->reflectionProvider->getClass(self::ATTRIBUTE)->getNativeReflection()->getConstant('PRESETS');
                $rule = is_array($presets) && is_array($presets[$preset] ?? null) ? [...$rule, ...$presets[$preset]] : $rule;
            }
            foreach (($args['callers'] ?? null)?->getConstantArrays() ?? [] as $array) {
                foreach ($array->getValueTypes() as $value) {
                    foreach ($value->getConstantStrings() as $caller) {
                        $rule['callers'][] = $caller->getValue();
                    }
                }
            }
            foreach (['reason', 'marker', 'identifier'] as $key) {
                $rule[$key] = $string($key) ?? $rule[$key];
            }

            return $rule;
        }

        return null;
    }

    /** @param list<string> $callers */
    private function allowed(ClassReflection $caller, ClassReflection $declaring, array $callers): bool
    {
        if ($caller->getName() === $declaring->getName()) {
            return true;
        }
        foreach ($callers as $allowed) {
            if (str_ends_with($allowed, '\\') ? str_starts_with($caller->getName(), $allowed) : $caller->getName() === $allowed) {
                return true;
            }
        }

        return false;
    }

    /** @return list<IdentifierRuleError> */
    private function bulkUpdate(Node $node, Scope $scope, ClassReflection $caller): array
    {
        if (!$node instanceof Expr\MethodCall) {
            return [];
        }
        $name = GateAst::callName($node);
        $hits = [];
        if (in_array($name, self::SQL_CALLS, true)) {
            $text = GateAst::arg($node, 0) === null ? null : GateAst::template(GateAst::arg($node, 0), $scope);
            if ($text !== null && preg_match('/\bUPDATE\b/i', $text) === 1) {
                foreach ($this->guarded() as $entries) {
                    foreach ($entries as $entry) {
                        $targets = array_unique([$entry['class']->getName(), $entry['class']->getNativeReflection()->getShortName(), $entry['table']]);
                        $target = implode('|', array_map(static fn (string $t): string => preg_quote($t, '/'), $targets));
                        $field = preg_quote($entry['property'], '/') . '|' . preg_quote($entry['column'], '/');
                        if (preg_match('/\bUPDATE\s+[`"]?\\\\?(?:' . $target . ')[`"]?\s.*\bSET\b.*?(?:^|[\s,.`"])(?:' . $field . ')[`"]?\s*=/is', $text) === 1) {
                            $hits[] = $entry;
                        }
                    }
                }
            }
        } elseif ($name === 'set') {
            $field = GateAst::fold(GateAst::arg($node, 0), $scope)[0] ?? '';
            $chain = $node->var;
            while ($chain instanceof Expr\MethodCall) {
                if (GateAst::callName($chain) === 'update') {
                    foreach ($this->objectOf($scope->getType(GateAst::arg($chain, 0) ?? new Expr\ConstFetch(new Node\Name('null'))))
                        ?->getObjectClassReflections() ?? [] as $class) {
                        foreach ($this->guarded()[$class->getName()] ?? [] as $entry) {
                            if (preg_match('/(?:^|\.)' . preg_quote($entry['property'], '/') . '$/', $field) === 1) {
                                $hits[] = $entry;
                            }
                        }
                    }
                }
                $chain = $chain->var;
            }
        }
        $errors = [];
        foreach ($hits as $entry) {
            $method = $entry['class']->getNativeMethod($entry['method']);
            $rule = $this->attribute($method->getAttributes());
            if ($rule === null || $this->allowed($caller, $entry['class'], $rule['callers'])
                || GateAst::markerAbove($scope->getFile(), $rule['marker'], $node->getStartLine())) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Bulk UPDATE of %s.%s bypasses %s::%s(), which is #[OnlyCalledFrom] — %s. Mark a reviewed exception `// %s: <reason>`.',
                $entry['class']->getNativeReflection()->getShortName(),
                $entry['property'],
                $entry['class']->getNativeReflection()->getShortName(),
                $entry['method'],
                $rule['reason'],
                $rule['marker'],
            ))->identifier($rule['identifier'] . 'BulkUpdate')->line($node->getStartLine())->build();
            break;
        }

        return $errors;
    }

    /**
     * Entities whose setter carries the attribute, with the property it writes, its column and the table.
     * Found by reading the entity directories once per process (a new guarded setter needs no list here).
     *
     * @return array<string, list<array{class: ClassReflection, method: string, property: string, column: string, table: string}>>
     */
    private function guarded(): array
    {
        if ($this->guarded !== null) {
            return $this->guarded;
        }
        $this->guarded = [];
        foreach ($this->entityDirectories as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $code = (string) file_get_contents((string) $file);
                if (!str_contains($code, 'OnlyCalledFrom') || preg_match('/^namespace\s+([\w\\\\]+);/m', $code, $ns) !== 1
                    || preg_match('/^(?:final\s+|abstract\s+)*class\s+(\w+)/m', $code, $cls) !== 1) {
                    continue;
                }
                $name = $ns[1] . '\\' . $cls[1];
                if (!$this->reflectionProvider->hasClass($name)) {
                    continue;
                }
                $class = $this->reflectionProvider->getClass($name);
                $native = $class->getNativeReflection();
                $table = null;
                foreach ($native->getAttributes() as $attribute) {
                    if ($attribute->getName() === 'Doctrine\ORM\Mapping\Table') {
                        $table = $attribute->getArguments()['name'] ?? null;
                    }
                }
                foreach ($native->getMethods() as $method) {
                    if ($method->getAttributes(self::ATTRIBUTE) === [] || preg_match('/^set(\w+)$/', $method->getName(), $m) !== 1) {
                        continue;
                    }
                    $property = lcfirst($m[1]);
                    $column = strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $property));
                    if ($native->hasProperty($property)) {
                        foreach ($native->getProperty($property)->getAttributes() as $attribute) {
                            if ($attribute->getName() === 'Doctrine\ORM\Mapping\Column' && is_string($attribute->getArguments()['name'] ?? null)) {
                                $column = $attribute->getArguments()['name'];
                            }
                        }
                    }
                    $this->guarded[$name][] = [
                        'class' => $class,
                        'method' => $method->getName(),
                        'property' => $property,
                        'column' => $column,
                        'table' => is_string($table) ? $table : strtolower((string) preg_replace('/(?<=[a-z0-9])([A-Z])/', '_$1', $native->getShortName())),
                    ];
                }
            }
        }

        return $this->guarded;
    }
}
