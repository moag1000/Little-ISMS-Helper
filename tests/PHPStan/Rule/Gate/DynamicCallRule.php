<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\Type;

/**
 * Gate 107 (G1a, Welle 13): no call, class or write the gates cannot read. Half of the 118 green mutations of the
 * ninth assessment were not slips but hiding (`$m = 'set' . 'NoOrganisation'; $tc->{$m}()`, `Closure::bind`,
 * `ReflectionProperty::setValue`, `new $cls`): a gate protects against a slip, not against an author who goes
 * around it. Instead of hardening every gate against every spelling, one statement for all of src/:
 *
 *   dynamicName      `->{$expr}()`, `?->{$expr}()`, `X::{$expr}()`, `X::$m()` — write the method name
 *   dynamicFunction  `$f()` where $f is a string or an array callable (a Closure or a `callable` parameter is fine)
 *   dynamicNew       `new $class()`, `new ($expr)()` (anonymous classes and `new static` are fine)
 *   reflection       ReflectionProperty::setValue()/setRawValue(), ReflectionMethod::invoke()/invokeArgs()/
 *                    getClosure()/setAccessible(), ReflectionClass::newInstance*() on an App class, a guarded
 *                    framework class (Markup, PhpWord, token storage, session) or an unknown one
 *   closureBind      Closure::bind(), ->bindTo(), ->call() with a new `$this`/scope of such a class
 *   unserialize      unserialize() without `allowed_classes` (an object out of a string is a `new` nobody sees)
 *   classNameString  an App class named by a string literal (`$em->find('App\Entity\X', …)`) — use `X::class`,
 *                    so the type is known to every rule
 *
 * A reviewed exception (a generic import setter, the restore writer) carries `// @dynamic-call-ok: <reason>` on the
 * line or in the comment block above it, or an entry with reason in phpstan-gates-baseline.neon.
 *
 * @implements Rule<Node>
 */
final class DynamicCallRule implements Rule
{
    private const MARKER = '@dynamic-call-ok';
    /** Names of read accessors: a dynamic getter writes nothing. */
    private const READ = '/^(?:get|is|has|can)(?:[A-Z_%]|$)/';
    private const REFLECTION_WRITES = [
        'ReflectionProperty' => ['setvalue', 'setrawvalue', 'setaccessible', 'setrawvaluewithoutlazyinitialization'],
        'ReflectionMethod' => ['invoke', 'invokeargs', 'getclosure', 'setaccessible'],
        'ReflectionClass' => ['newinstance', 'newinstanceargs', 'newinstancewithoutconstructor', 'newlazyghost',
            'newlazyproxy', 'setstaticpropertyvalue'],
    ];
    /** Framework classes the gates guard (Gate 91 token/session, Gate 92 Markup/PhpWord, Gate 93 SAML). */
    private const GUARDED = ['Twig\Markup', 'PhpOffice\PhpWord\PhpWord',
        'Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface',
        'Symfony\Component\HttpFoundation\Session\SessionInterface', 'OneLogin\Saml2\Auth'];

    /** @var \SplObjectStorage<Node, Node\FunctionLike>|null */
    private ?\SplObjectStorage $locals = null;
    /** @var array<string, true> */
    private array $reported = [];

    public function __construct(private readonly ReflectionProvider $reflectionProvider)
    {
    }

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node instanceof InClassMethodNode || $node instanceof InFunctionNode) {
            // the locals of the method PHPStan is about to walk, so `$getter = 'get' . …; ->$getter()` reads as get%s
            $this->locals = GateAst::localsOf($node->getOriginalNode());

            return [];
        }
        $class = $scope->getClassReflection();
        if ($class === null ? !str_contains(str_replace('\\', '/', $scope->getFile()), '/src/')
            : !GateAst::isAppCode($class, $scope->getFile())) {
            return [];
        }
        [$id, $message] = GateAst::useLocals($this->locals, fn (): ?array => $this->finding($node, $scope)) ?? [null, null];
        if ($id === null || GateAst::markerAbove($scope->getFile(), self::MARKER, $node->getStartLine())) {
            return [];
        }

        $key = $scope->getClassReflection()?->getName() . $scope->getFile() . ':' . $node->getStartLine() . ':' . $node->getStartFilePos() . ':' . $id;
        if (isset($this->reported[$key])) {
            return []; // PHPStan visits a nullsafe call twice
        }
        $this->reported[$key] = true;

        return [$this->error($id, (string) $message, $node, $scope)];
    }

    /** @return array{string, string}|null */
    private function finding(Node $node, Scope $scope): ?array
    {
        if (($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall)
            && !$node->name instanceof Node\Identifier) {
            $names = array_map(static fn ($s): string => $s->getValue(), $scope->getType($node->name)->getConstantStrings());
            $template = $node->name instanceof Expr ? GateAst::template($node->name, $scope) : null;
            if (($names !== [] && array_filter($names, static fn (string $n): bool => preg_match(self::READ, $n) !== 1) === [])
                || ($names === [] && $template !== null && preg_match(self::READ, $template) === 1)) {
                return null; // a read accessor (`->{'get' . ucfirst($f)}()`, a loop over ['getName', 'getTitle'])
            }

            return ['dynamicName', count($names) === 1
                ? sprintf('method name `%s` given as an expression — write `->%1$s()`, so the gates read the call.', $names[0])
                : 'method name built at run time — no gate can tell which method runs; call it by name (a map of '
                    . 'closures or a match for a generic accessor).'];
        }
        if ($node instanceof Expr\StaticCall && $node->class instanceof Expr
            && !$scope->getType($node->class)->isObject()->yes()) {
            $object = $scope->getType($node->class)->getClassStringObjectType();
            if ($node->name instanceof Node\Identifier && $object->getObjectClassReflections() !== []
                && $object->hasMethod($node->name->toString())->yes()) {
                return null; // `class-string<X>::m()`: the method is known, the rules read it through X
            }

            return ['dynamicName', 'class of a static call given as a string expression — name the class '
                . '(or type it `class-string<X>`).'];
        }
        if ($node instanceof Expr\FuncCall && !$node->name instanceof Node\Name) {
            $type = $scope->getType($node->name);
            if ($type->isString()->yes() || $type->isArray()->yes()) {
                return ['dynamicFunction', sprintf(
                    'function or callable given as %s — call it by name (a Closure is fine).',
                    $type->describe(\PHPStan\Type\VerbosityLevel::typeOnly()),
                )];
            }

            return null;
        }
        if ($node instanceof Expr\New_ && !$node->class instanceof Node\Name && !$node->class instanceof Node\Stmt\Class_) {
            return ['dynamicNew', '`new` of a class given as an expression — write `new X()` (or a factory with a match), '
                . 'so the gates see which class is built.'];
        }
        if ($node instanceof Expr\MethodCall && $node->name instanceof Node\Identifier) {
            return $this->reflectionWrite($node, $scope) ?? $this->bind($node, $scope);
        }
        if ($node instanceof Expr\StaticCall && $node->class instanceof Node\Name && $node->name instanceof Node\Identifier
            && strcasecmp(ltrim($scope->resolveName($node->class), '\\'), 'Closure') === 0
            && $node->name->toLowerString() === 'bind') {
            $target = $this->targetOf([GateAst::arg($node, 1), GateAst::arg($node, 2)], $scope);

            return $target === null ? null : ['closureBind', sprintf('Closure::bind() into %s — code with its private '
                . 'state bypasses its setters and every rule on them.', $target)];
        }
        if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
            && strtolower($node->name->getLast()) === 'unserialize' && !$node->isFirstClassCallable()) {
            $options = GateAst::arg($node, 1, 'options');
            if ($options === null || !$this->limitsClasses($options, $scope)) {
                return ['unserialize', 'unserialize() without `allowed_classes` builds any object from a string — pass '
                    . '[\'allowed_classes\' => false] or the list of classes.'];
            }

            return null;
        }
        if ($node instanceof Node\Scalar\String_ && preg_match('/^\\\\?App\\\\[A-Za-z0-9_\\\\]+$/', $node->value) === 1
            && $this->reflectionProvider->hasClass(ltrim($node->value, '\\'))) {
            return ['classNameString', sprintf(
                'class `%s` named by a string — write `%s::class`, so its type is known.',
                ltrim($node->value, '\\'),
                substr((string) strrchr('\\' . $node->value, '\\'), 1)
            )];
        }

        return null;
    }

    /** @return array{string, string}|null */
    private function reflectionWrite(Expr\MethodCall $node, Scope $scope): ?array
    {
        $method = $node->name instanceof Node\Identifier ? $node->name->toLowerString() : '';
        $type = $scope->getType($node->var);
        foreach (self::REFLECTION_WRITES as $reflectionClass => $writes) {
            if (!in_array($method, $writes, true) || !(new \PHPStan\Type\ObjectType($reflectionClass))->isSuperTypeOf($type)->yes()) {
                continue;
            }
            $target = match ($reflectionClass) {
                'ReflectionClass' => $this->targetOfType($type->getTemplateType('ReflectionClass', 'T')),
                'ReflectionProperty', 'ReflectionMethod' => $method === 'setaccessible'
                    ? 'a private member' : $this->targetOf([GateAst::arg($node, 0)], $scope, true),
            };

            return $target === null ? null : ['reflection', sprintf('%s::%s() on %s — reflection writes past the '
                . 'setters, constructors and every rule on them.', $reflectionClass, $node->name->toString(), $target)];
        }

        return null;
    }

    /** @return array{string, string}|null */
    private function bind(Expr\MethodCall $node, Scope $scope): ?array
    {
        $method = $node->name instanceof Node\Identifier ? $node->name->toLowerString() : '';
        if (!in_array($method, ['bindto', 'call'], true)
            || !(new \PHPStan\Type\ObjectType('Closure'))->isSuperTypeOf($scope->getType($node->var))->yes()) {
            return null;
        }
        $target = $this->targetOf([GateAst::arg($node, 0), GateAst::arg($node, 1)], $scope);

        return $target === null ? null : ['closureBind', sprintf('Closure::%s() into %s — code with its private state '
            . 'bypasses its setters and every rule on them.', $node->name->toString(), $target)];
    }

    /**
     * Description of the guarded class among the arguments (object or class-string), null when every one is a known
     * class outside App and the guarded list. An unknown or `object` target counts.
     *
     * @param list<?Expr> $args
     */
    private function targetOf(array $args, Scope $scope, bool $nullIsStatic = false): ?string
    {
        foreach ($args as $arg) {
            if ($arg === null || GateAst::isNull($arg)) {
                continue;
            }
            $type = $scope->getType($arg);
            if ($type->isString()->yes()) {
                $type = $type->getClassStringObjectType();
                foreach ($scope->getType($arg)->getConstantStrings() as $string) {
                    if ($this->reflectionProvider->hasClass($string->getValue())) {
                        $type = new \PHPStan\Type\ObjectType($string->getValue());
                    }
                }
            }
            $target = $this->targetOfType($type);
            if ($target !== null) {
                return $target;
            }
        }

        return null;
    }

    private function targetOfType(?Type $type): ?string
    {
        if ($type === null) {
            return 'an unknown class';
        }
        $classes = $type->getObjectClassReflections();
        if ($classes === []) {
            return 'an unknown class';
        }
        foreach ($classes as $class) {
            if (str_starts_with($class->getName(), 'App\\')) {
                return $class->getName();
            }
            foreach (self::GUARDED as $guarded) {
                if ($class->is($guarded)) {
                    return $class->getName();
                }
            }
        }

        return null;
    }

    private function limitsClasses(Expr $options, Scope $scope): bool
    {
        foreach ($scope->getType($options)->getConstantArrays() as $array) {
            foreach ($array->getKeyTypes() as $i => $key) {
                foreach ($key->getConstantStrings() as $string) {
                    if ($string->getValue() === 'allowed_classes') {
                        $value = $array->getValueTypes()[$i];

                        return !$value->isTrue()->yes();
                    }
                }
            }
        }

        return false;
    }

    private function error(string $id, string $message, Node $node, Scope $scope): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf(
            'Gate 107 [%s]: %s Reviewed exception: `// %s: <reason>`.',
            GateAst::relative($scope->getFile()),
            $message,
            self::MARKER
        ))
            ->identifier('gate107.' . $id)->line($node->getStartLine())->build();
    }
}
