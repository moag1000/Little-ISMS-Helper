<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule;

use App\Tests\PHPStan\Rule\Gate\GateAst;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;

/**
 * Forbids unscoped repository reads on tenant-owned entities from code that
 * runs OUTSIDE an HTTP request.
 *
 * Why this rule exists (two shipped defects, #1023 and #1026):
 *   TenantFilterSubscriber arms the Doctrine `tenant_filter` only on
 *   kernel.request. In a cron command, a Messenger worker or an async admin
 *   job there is no request, so the filter parameter is never set, TenantFilter
 *   returns '' and filters NOTHING. Every findAll() then reads across ALL
 *   tenants — silently, and only in those deployments.
 *
 *   Scheduled reports aggregated foreign tenants' risks into a tenant's report;
 *   three export jobs exported every tenant's rows under
 *   APP_ASYNC_JOB_RUNNER=messenger. Both looked correct in review and were
 *   invisible under the default in_request runner, which masks the bug because
 *   the originating request had already armed the filter.
 *
 * The rule is type-driven, not textual: it resolves the call's return type and
 * only fires when the entity actually declares a `tenant` association. A grep
 * cannot do this — it flags every findAll() in every catalogue command and
 * drowns the real hits.
 *
 * Legitimate ways to satisfy it:
 *   - pass the tenant into the query (findBy(['tenant' => $t]), or a repository
 *     method that takes a Tenant — see CapturePortfolioSnapshotCommand), or
 *   - set the tenant via TenantContext, which arms the filter (see
 *     ExecuteJobHandler).
 *
 * Genuinely instance-wide maintenance code (catalogue rebuilds, migrations)
 * is expected to be frozen in phpstan-baseline.neon rather than exempted here —
 * a new one should be a conscious, reviewed decision.
 *
 * Also read (ninth assessment): the criteria are judged by their type, not by the literal — a variable,
 * a spread (`...$extra`) or `['tenant' => null]` is no scope; `matching()` on a repository, a
 * `createQueryBuilder()` / `createQuery()` on a tenant-owned entity in a method that never mentions the tenant, and
 * the array-callable spelling (`call_user_func([$repo, 'findAll'])`) count like `findAll()`.
 *
 * @implements Rule<Node>
 */
final class NoUnscopedTenantQueryInBackgroundRule implements Rule
{
    /**
     * findAll() always; findBy()/findOneBy() when the criteria (by type) narrow neither by organisation nor by
     * identity: no `tenant` key (or a null one), no `id` key, no key that is a relation of the entity, and a
     * criteria value that is not a known array is no scope either. matching() on a repository reads like findAll()
     * unless its Criteria names the tenant.
     */
    private const UNSCOPED_METHODS = ['findall'];

    /** Unscoped only when the criteria array names no organisation, id or relation. */
    private const CRITERIA_METHODS = ['findby', 'findoneby'];

    /** Query builders: unscoped when the method never mentions the tenant. */
    private const BUILDER_METHODS = ['createquerybuilder', 'createquery'];

    /** Code paths that run without an HTTP request. */
    private const BACKGROUND_FILE_PATTERNS = [
        '#/src/Command/#',
        '#/src/Job/#',
        '#/src/MessageHandler/#',
    ];

    private const REPOSITORY = 'Doctrine\\Persistence\\ObjectRepository';

    /** The method or function PHPStan is walking (its body is read for a tenant predicate). */
    private ?Node\FunctionLike $function = null;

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
            $this->function = $node->getOriginalNode();

            return [];
        }
        if ($node instanceof MethodCallableNode) {
            $node = $node->getOriginalNode(); // `$repo->findAll(...)` reaches the rules wrapped
        }
        if (!$node instanceof Expr\CallLike && !$node instanceof Expr\Array_) {
            return [];
        }
        if (!$this->isBackgroundFile($scope->getFile())) {
            return [];
        }

        $errors = [];
        foreach (GateAst::calls([$node], $scope, true) as $call) {
            if ($call['node'] !== $node || $call['name'] === null) {
                continue;
            }
            $error = $this->check($call, $scope);
            if ($error === null) {
                continue;
            }
            $key = $scope->getFile() . ':' . $node->getStartLine() . ':' . $node->getStartFilePos() . ':' . $error[0];
            if (isset($this->reported[$key])) {
                continue; // PHPStan visits a nullsafe call twice
            }
            $this->reported[$key] = true;
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Unscoped %s() on tenant-owned entity %s outside an HTTP request. '
                . 'The Doctrine tenant_filter is only armed on kernel.request, so this reads across ALL tenants. '
                . 'Pass the tenant into the query, or set it via TenantContext (which arms the filter).',
                $call['name'] === 'findall' ? 'findAll' : $this->displayName($error[0]),
                $error[1],
            ))->identifier('tenant.unscopedBackgroundQuery')->build();
        }

        return $errors;
    }

    /**
     * @param array{node: Node, receiver: ?Expr, class: ?string, name: ?string, args: list<Node\Arg>, kind: string} $call
     * @return array{string, string}|null [method name, entity class]
     */
    private function check(array $call, Scope $scope): ?array
    {
        $name = (string) $call['name'];
        $node = $call['node'];
        $receiver = $call['receiver'];
        $byCriteria = in_array($name, self::CRITERIA_METHODS, true);
        $builder = in_array($name, self::BUILDER_METHODS, true);
        $matching = $name === 'matching';
        if (!$byCriteria && !$builder && !$matching && !in_array($name, self::UNSCOPED_METHODS, true)) {
            return null;
        }
        if ($receiver === null) {
            return null;
        }
        $isRepository = (new ObjectType(self::REPOSITORY))->isSuperTypeOf($scope->getType($receiver))->yes();
        if ($matching && !$isRepository) {
            return null; // Collection::matching() filters what is already loaded
        }

        if ($builder) {
            $entity = $isRepository ? $this->entityOfRepository($scope, $receiver) : $this->entityNamedInQuery($call, $scope);
            if ($entity === null || !$this->ownsTenant($entity) || $this->mentionsTenant($scope)) {
                return null;
            }

            return [$name, $entity];
        }

        $entity = $this->resolveEntityClass($scope, $node, $receiver, $call['kind'] === 'method');
        if ($entity === null || !$this->ownsTenant($entity)) {
            return null;
        }
        if ($byCriteria && !$this->criteriaAreUnscoped($call, $scope, $entity)) {
            return null;
        }
        if ($matching && $this->criteriaNameTenant($call)) {
            return null;
        }

        return [$name, $entity];
    }

    private function displayName(string $lower): string
    {
        return match ($lower) {
            'findby' => 'findBy',
            'findoneby' => 'findOneBy',
            'createquerybuilder' => 'createQueryBuilder',
            'createquery' => 'createQuery',
            default => $lower,
        };
    }

    private function isBackgroundFile(string $file): bool
    {
        foreach (self::BACKGROUND_FILE_PATTERNS as $pattern) {
            if (preg_match($pattern, $file) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Derive the queried entity from the call's return type (array<int, T>), or — for a first-class callable,
     * an array callable and a call whose return type is not typed — from the repository's template type.
     * Returns null when the type is unresolvable — staying silent beats guessing, since a false positive here
     * blocks the build.
     */
    private function resolveEntityClass(Scope $scope, Node $node, Expr $receiver, bool $typedCall): ?string
    {
        if ($typedCall && $node instanceof Expr\CallLike && !$node->isFirstClassCallable()) {
            $type = $scope->getType($node);
            $candidates = $type->isIterable()->yes()
                ? $type->getIterableValueType()->getObjectClassNames()
                : $type->getObjectClassNames(); // findOneBy(): T|null
            foreach ($candidates as $className) {
                if (str_starts_with($className, 'App\\Entity\\')) {
                    return $className;
                }
            }
        }

        return $this->entityOfRepository($scope, $receiver);
    }

    /** `T` of an ObjectRepository<T> (a custom repository extends ServiceEntityRepository<Entity>). */
    private function entityOfRepository(Scope $scope, Expr $receiver): ?string
    {
        $template = $scope->getType($receiver)->getTemplateType(self::REPOSITORY, 'T');
        foreach ($template->getObjectClassNames() as $className) {
            if (str_starts_with($className, 'App\\Entity\\')) {
                return $className;
            }
        }

        return null;
    }

    /**
     * The tenant-owned entity an EntityManager query builder / DQL names: `from(X::class, …)`, `update(X::class)`,
     * `delete(X::class)` anywhere in the method, or `App\Entity\X` in the DQL string.
     *
     * @param array{node: Node, receiver: ?Expr, class: ?string, name: ?string, args: list<Node\Arg>, kind: string} $call
     */
    private function entityNamedInQuery(array $call, Scope $scope): ?string
    {
        $names = [];
        $roots = $this->function === null ? [$call['node']] : [$this->function];
        foreach (GateAst::find($roots, static fn (Node $n): bool => $n instanceof Node\Scalar\String_
            || $n instanceof Expr\ClassConstFetch) as $n) {
            if ($n instanceof Expr\ClassConstFetch && $n->class instanceof Node\Name && $n->name instanceof Node\Identifier
                && $n->name->toLowerString() === 'class') {
                $names[] = $scope->resolveName($n->class);
            } elseif ($n instanceof Node\Scalar\String_
                && preg_match_all('/App\\\\Entity\\\\\w+/', $n->value, $m) > 0) {
                array_push($names, ...$m[0]);
            }
        }
        foreach ($names as $className) {
            if ($this->ownsTenant($className)) {
                return $className;
            }
        }

        return null;
    }

    /** A string or a method name of the enclosing method that mentions the tenant (`a.tenant = :t`, `forTenant()`). */
    private function mentionsTenant(Scope $scope): bool
    {
        if ($this->function === null) {
            return false;
        }
        foreach (GateAst::find([$this->function], static fn (Node $n): bool => $n instanceof Node\Scalar\String_
            || $n instanceof Node\Scalar\InterpolatedString || $n instanceof Expr\CallLike) as $n) {
            if ($n instanceof Node\Scalar\String_ && stripos($n->value, 'tenant') !== false) {
                return true;
            }
            if ($n instanceof Node\Scalar\InterpolatedString && stripos((string) GateAst::template($n, $scope), 'tenant') !== false) {
                return true;
            }
            if (($n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall || $n instanceof Expr\StaticCall)
                && $n->name instanceof Node\Identifier && stripos($n->name->toString(), 'tenant') !== false) {
                return true;
            }
        }

        return false;
    }

    /** A matching() Criteria that spells out `tenant` anywhere in its argument. */
    private function criteriaNameTenant(array $call): bool
    {
        foreach ($call['args'] as $arg) {
            foreach (GateAst::find($arg->value, static fn (Node $n): bool => $n instanceof Node\Scalar\String_
                && stripos($n->value, 'tenant') !== false) as $found) {
                return true;
            }
        }

        return false;
    }

    /**
     * Criteria without `tenant` (or with a null one), `id` or a relation key. The criteria are judged by their
     * type: a spread, a variable of unknown shape, a call result is not a scope either (undecidable → report).
     *
     * @param array{node: Node, receiver: ?Expr, class: ?string, name: ?string, args: list<Node\Arg>, kind: string} $call
     */
    private function criteriaAreUnscoped(array $call, Scope $scope, string $entityClass): bool
    {
        $node = $call['node'];
        if ($call['kind'] !== 'method' || !$node instanceof Expr\CallLike || $node->isFirstClassCallable()) {
            return true; // the criteria are not visible (callable spelling): nothing proves a scope
        }
        $criteria = GateAst::arg($node, 0, 'criteria');
        foreach ($call['args'] as $arg) {
            if ($arg->unpack) {
                return true;
            }
        }
        if ($criteria === null) {
            return true;
        }
        $arrays = $scope->getType($criteria)->getConstantArrays();
        if (count($arrays) !== 1) {
            return true;
        }
        $entity = $this->reflectionProvider->getClass($entityClass);
        foreach ($arrays[0]->getKeyTypes() as $i => $keyType) {
            $keys = $keyType->getConstantStrings();
            if (count($keys) !== 1) {
                continue;
            }
            $key = explode('.', $keys[0]->getValue())[0];
            if ($key === 'tenant') {
                if ($arrays[0]->getValueTypes()[$i]->isNull()->yes()) {
                    continue; // `['tenant' => null]` is the rows without an organisation, not a scope
                }

                return false;
            }
            if ($key === 'id') {
                return false;
            }
            if ($entity->hasNativeProperty($key) && $this->isRelation($entity->getNativeProperty($key)->getNativeType())) {
                return false;
            }
        }

        return true;
    }

    /** A property typed as an entity or a collection of entities. */
    private function isRelation(Type $type): bool
    {
        foreach ($type->getReferencedClasses() as $name) { // also `?User` (a union with null)
            if (str_starts_with($name, 'App\\Entity\\') || str_contains($name, 'Collection')) {
                return true;
            }
        }

        return false;
    }

    /** An entity is tenant-owned when it declares a `tenant` property. */
    private function ownsTenant(string $entityClass): bool
    {
        if (!$this->reflectionProvider->hasClass($entityClass)) {
            return false;
        }

        return $this->reflectionProvider->getClass($entityClass)->hasProperty('tenant');
    }
}
