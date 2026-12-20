<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Gate 11 module gate (T3: AST rule, replaces check_module_gating.py). Every feature of an optional framework is
 * gated by its module (CLAUDE.md "Module-Awareness").
 *
 * Form pass (every class below App\Form): a field whose name signals a framework (DORA, NIS-2, LkSG, MaRisk,
 * TISAX, GDPR/DPIA, BaFin, ...) is added inside `if ($this->isModuleActive('<its module>'))` /
 * `isAnyModuleActive(...)` — the condition is the module call, alone or joined with `&&` (an `||`, a negation or
 * the `else` branch gates nothing) — through `addModuleGatedField($builder, '<its module>', ...)`, or in a helper
 * method every call of which sits in such a block. Field names are evaluated, so `self::DORA_FIELD` counts; a
 * call spread over several lines is one node. A reviewed exception carries
 * `// @no-module-gate-required: <reason>` on or directly above the field.
 *
 * Controller pass (every class below App\Controller): an action whose class name, route path or route name
 * signals an optional module is gated by one of those modules through `#[RequiresModule]` (the attribute, not a
 * commented-out one) on the action or class, or through `checkModuleActive()` / `isModuleActive()` whose result
 * ends the action (an `if` that returns or throws, a return) — a bare call or one only logged gates nothing, nor
 * does `false && ...`. Exception: `// @no-module-gate-required: <reason>` in the lead of the action or class.
 *
 */
final class ModuleGateRule extends ClassLikeGateRule
{
    private const MARKER = '@no-module-gate-required';
    private const ROUTE = ['Symfony\Component\Routing\Attribute\Route', 'Symfony\Component\Routing\Annotation\Route'];
    private const REQUIRES_MODULE = 'App\Attribute\RequiresModule';

    /** Field names that signal a framework (case-insensitive). */
    private const REGULATORY = '/dora|lksg|marisk|nis2|tisax|gdpr|^bafin|^leiCode$|^naceCode$|^requiresDpia$|^legalBasis'
        . '|^processingActivities$|^outsourcingClassification$|^outsourcingDueDiligence|^outsourcingExitStrategy$'
        . '|^riskBearingCapacityImpact$|^boardLevelRiskAcceptance$|^complianceFunctionInvolvement$'
        . '|^internalAuditFunctionInvolvement$/i';

    /** The module(s) a regulatory field belongs to; the first match wins. Unlisted fields accept any module gate. */
    private const FIELD_MODULES = [
        '/gdpr|dpia|^legalBasis|^processingActivities$/i' => ['privacy'],
        '/tisax/i' => ['tisax'],
        '/lksg/i' => ['lksg'],
        '/dora|nis2|bafin|^leiCode$|^naceCode$|^outsourcing|marisk|^riskBearingCapacityImpact$|^boardLevelRiskAcceptance$'
            . '|^complianceFunctionInvolvement$|^internalAuditFunctionInvolvement$/i' => ['nis2_dora', 'marisk'],
    ];

    /** Pattern over "<ControllerClass> <full route path> <route names>" => module. */
    public const CONTROLLER_MODULES = [
        '/dora|nis2|ict[-_]?provider|kritis/i' => 'nis2_dora',
        '/lksg/i' => 'lksg',
        '/grundschutz|gstool|cross[-_]gap/i' => 'bsi_grundschutz',
        '/tisax|prototype[-_]?protection/i' => 'tisax',
        '/training/i' => 'training',
        '/supplier/i' => 'suppliers',
        '/data[-_]?breach|dpia|consent|processing[-_]?activit|data[-_]?subject|privacy|(?<![a-z])dpo(?![a-z])|'
            . 'dpodashboard|gdpr|verfahrensverzeichnis|(?<![a-z])vvt(?![a-z])|transfer[-_]?impact|(?<![a-z])dpa(?![a-z])|'
            . 'dpacontroller/i' => 'privacy',
        '/bcm|business[-_]?continuity|bc[-_]?exercise|crisis[-_]?team|business[-_]?process/i' => 'bcm',
        '/mris/i' => 'mris',
        '/vulnerabilit|threat[-_]?intel/i' => 'vulnerability_intel',
        '/(?<![a-z])patch/i' => 'patches',
        '/marisk/i' => 'marisk',
        '/ai[-_]?agent|ai[-_]?governance/i' => 'ai_governance',
        '/authority/i' => 'eu_authority_reporting',
        '/answer[-_]?library/i' => 'answer_library',
        '/(?<![a-z])planning/i' => 'resource_planning',
        '/change[-_]?request/i' => 'change_requests',
        '/(?<![a-z])locations?(?=[^a-z]|controller|$)/i' => 'locations',
        '/(?<![a-z])persons?(?=[^a-z]|controller|$)/i' => 'persons',
        '/interested[-_]?part/i' => 'interested_parties',
        '/corrective[-_]?action/i' => 'corrective_actions',
        '/risk[-_]?appetite/i' => 'risk_appetite',
        '/risk[-_]?treatment[-_]?plan/i' => 'risk_treatment_plans',
        '/access[-_]?review/i' => 'access_review',
        '/analytics|fte[-_]?tracking/i' => 'analytics',
        '/report[-_]?builder/i' => 'report_builder',
        '/reports\/scheduled|scheduled[-_]?report/i' => 'scheduled_reports',
        '/portfolio|group[-_]?report/i' => 'portfolio_reports',
        '/admin\/notification\/|notification[-_]?center|\s\/notifications/i' => 'notifications',
    ];

    /**
     * S32: a download (export, PDF, Excel, CSV, report) of a record type whose module can be switched off is gated
     * by that module as well — the pages of these core modules predate the gate, their downloads must not outlive
     * the switch. Checked over "<route path> <route names> <route requirements>" of routes that look like a download,
     * so `/export/{entityType}` with `requirements: ['entityType' => 'risk|asset']` expects risks or assets.
     */
    public const DOWNLOAD_ROUTE = '/export|pdf|excel|xlsx|csv|download|(?:^|\/)reports?(?:\/|$)/i';

    /** Pattern over the download haystack => module. */
    public const DOWNLOAD_MODULES = [
        '/(?<![a-z])risks?(?![a-z]|[-_]?(appetite|treatment|quant|acceptance))/i' => 'risks',
        '/(?<![a-z])assets?(?![a-z])/i' => 'assets',
        '/(?<![a-z])incidents?(?![a-z])/i' => 'incidents',
        '/(?<![a-z])controls?(?![a-z])/i' => 'controls',
        '/(?<![a-z])(internal[-_]?)?audits?(?![a-z]|[-_]?(log|freeze|trail|package|workbook))/i' => 'audits',
    ];

    protected function processClassLike(Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope): array
    {
        $name = $reflection->getName();
        if (str_starts_with($name, 'App\Form\\')) {
            return $this->formPass($classNode, $reflection, $scope);
        }
        if (str_starts_with($name, 'App\Controller\\') && !$reflection->isAbstract()) {
            return $this->controllerPass($classNode, $reflection, $scope);
        }

        return [];
    }

    // ── Form pass ────────────────────────────────────────────────────────

    /** @return list<IdentifierRuleError> */
    private function formPass(Node\Stmt\ClassLike $classNode, ClassReflection $class, Scope $scope): array
    {
        $file = $scope->getFile();
        $parents = GateAst::parents($classNode);
        $methods = [];
        foreach ($classNode->getMethods() as $method) {
            $methods[$method->name->toLowerString()] = $method;
        }
        $errors = [];
        $calls = GateAst::find($classNode, static fn (Node $n): bool => GateAst::isMethodCall($n, 'add', 'addModuleGatedField'));
        $regulatoryClass = false;
        foreach ($calls as $call) {
            $viaHelper = GateAst::callName($call) === 'addmodulegatedfield';
            foreach (GateAst::strings(GateAst::arg($call, $viaHelper ? 2 : 0, $viaHelper ? 'name' : 'child'), $scope) as $field) {
                $regulatoryClass = $regulatoryClass || preg_match(self::REGULATORY, $field) === 1;
            }
        }
        foreach ($calls as $call) {
            \assert($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall);
            $viaHelper = GateAst::callName($call) === 'addmodulegatedfield';
            $nameArg = GateAst::arg($call, $viaHelper ? 2 : 0, $viaHelper ? 'name' : 'child');
            $fields = GateAst::strings($nameArg, $scope);
            if ($fields === [] && !$viaHelper && $nameArg !== null && $regulatoryClass
                && $this->dynamicNameMayBeRegulatory($nameArg)
                && !$this->markerAt($file, $call, $parents)
                && $this->gateOf($call, $parents, $methods, $scope, $class) === null) {
                // G58: a name that is no constant (`$prefix . 'DoraNote'`) cannot be matched against REGULATORY.
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Gate 11 [%s:?]: form field with a name that is not constant, added without a module gate in a '
                    . 'form with regulatory fields (isModuleActive() block, or `// %s: <reason>` naming the field).',
                    GateAst::relative($file),
                    self::MARKER,
                ))->identifier('gate11.formFieldDynamic')->line($call->name instanceof Node\Identifier
                    ? $call->name->getStartLine() : $call->getStartLine())->build();
            }
            foreach ($fields as $field) {
                if (preg_match(self::REGULATORY, $field) !== 1) {
                    continue;
                }
                if ($this->markerAt($file, $call, $parents)) {
                    continue;
                }
                $expected = $this->fieldModules($field);
                if ($viaHelper) {
                    $keys = GateAst::strings(GateAst::arg($call, 1, 'moduleKey'), $scope);
                    $gate = $keys === [] ? ['*'] : $keys;
                } else {
                    $gate = $this->gateOf($call, $parents, $methods, $scope, $class);
                }
                if ($gate === null) {
                    $errors[] = $this->formError($file, $call, $field, sprintf(
                        'regulatory field "%s" added without a module gate (isModuleActive() block, '
                        . 'addModuleGatedField(), a helper only called from such a block, or `// %s: <reason>`).',
                        $field,
                        self::MARKER,
                    ));
                } elseif ($expected !== [] && !in_array('*', $gate, true) && array_intersect($gate, $expected) === []) {
                    $errors[] = $this->formError($file, $call, $field, sprintf(
                        'regulatory field "%s" is gated by %s, not by %s.',
                        $field,
                        implode('/', $gate),
                        implode('/', $expected),
                    ));
                }
            }
        }

        return $errors;
    }

    /** A non-constant field name is a finding unless its constant parts show it is no framework field (`'sdm_' . $x`). */
    private function dynamicNameMayBeRegulatory(Expr $name): bool
    {
        $literals = GateAst::find($name, static fn (Node $n): bool => $n instanceof Node\Scalar\String_);
        foreach ($literals as $literal) {
            \assert($literal instanceof Node\Scalar\String_);
            if (preg_match(self::REGULATORY, $literal->value) === 1) {
                return true;
            }
        }

        return $literals === [];
    }

    /** @param \SplObjectStorage<Node, Node> $parents */
    private function markerAt(string $file, Node $call, \SplObjectStorage $parents): bool
    {
        // The marker sits above the `->add(` line of a chain, which may start lines below the statement.
        $line = $call instanceof Expr\MethodCall && $call->name instanceof Node\Identifier
            ? $call->name->getStartLine() : $call->getStartLine();
        if (GateAst::markerAbove($file, self::MARKER, $line)) {
            return true;
        }
        $node = $call;
        while ($parents->offsetExists($node) && !$node instanceof Node\Stmt) {
            $node = $parents[$node];
        }

        return $node instanceof Node\Stmt && GateAst::markerAbove($file, self::MARKER, $node->getStartLine());
    }

    /**
     * Modules of the gate around a node: ['*'] for a dynamic key, null when ungated. Walks up through if/elseif
     * blocks (the node must sit in the statements of the gated branch, not its else) and through private helpers
     * every call of which is gated.
     *
     * @param \SplObjectStorage<Node, Node> $parents
     * @param array<string, ClassMethod> $methods
     * @param list<string> $seen
     * @return list<string>|null
     */
    private function gateOf(
        Node $node,
        \SplObjectStorage $parents,
        array $methods,
        Scope $scope,
        ClassReflection $class,
        array $seen = [],
    ): ?array {
        $child = $node;
        while ($parents->offsetExists($child)) {
            $parent = $parents[$child];
            if (($parent instanceof Node\Stmt\If_ || $parent instanceof Node\Stmt\ElseIf_)
                && in_array($child, $parent->stmts, true)) {
                $modules = $this->gateCondition($parent->cond, $scope, $class, $this->enclosingMethod($parent, $parents));
                if ($modules !== null) {
                    return $modules;
                }
            }
            if ($parent instanceof ClassMethod) {
                $name = $parent->name->toLowerString();
                if (!$parent->isPrivate() && !$parent->isProtected() || in_array($name, $seen, true)) {
                    return null;
                }
                // G59: `$this->m()`, `$this->m(...)`, `[$this, 'm']` (array_map, call_user_func) and `self::m()` call it.
                $callers = [];
                foreach (GateAst::calls(array_values($methods), $scope) as $call) {
                    $own = $call['receiver'] instanceof Expr\Variable && $call['receiver']->name === 'this'
                        || in_array($call['class'], ['self', 'static', $class->getName()], true);
                    if ($call['name'] === $name && $own) {
                        $callers[] = $call['node'];
                    }
                }
                if ($callers === []) {
                    return null;
                }
                $all = [];
                foreach ($callers as $caller) {
                    $modules = $this->gateOf($caller, $parents, $methods, $scope, $class, [...$seen, $name]);
                    if ($modules === null) {
                        return null;
                    }
                    $all = [...$all, ...$modules];
                }

                return array_values(array_unique($all));
            }
            $child = $parent;
        }

        return null;
    }

    /**
     * Modules a condition gates on: the module call alone or as an operand of `&&`. Null otherwise.
     *
     * @return list<string>|null
     */
    private function gateCondition(Expr $cond, Scope $scope, ClassReflection $class, ?Node $method): ?array
    {
        if ($cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\LogicalAnd) {
            if (GateAst::isFalse($cond->left) || GateAst::isFalse($cond->right)) {
                return null;
            }
            $left = $this->gateCondition($cond->left, $scope, $class, $method);
            $right = $this->gateCondition($cond->right, $scope, $class, $method);
            if ($left === null && $right === null) {
                return null;
            }

            return array_values(array_unique([...$left ?? [], ...$right ?? []]));
        }
        if ($this->isModuleCall($cond, ['isModuleActive', 'isAnyModuleActive'], $class, $method, $scope)) {
            \assert($cond instanceof Expr\MethodCall || $cond instanceof Expr\NullsafeMethodCall);
            $keys = [];
            foreach ($cond->getArgs() as $arg) {
                $values = GateAst::strings($arg->value, $scope);
                if ($values === []) {
                    return ['*'];
                }
                $keys = [...$keys, ...$values];
            }

            return $keys === [] ? ['*'] : $keys;
        }

        return null;
    }

    /** @param \SplObjectStorage<Node, Node> $parents */
    private function enclosingMethod(Node $node, \SplObjectStorage $parents): ?Node
    {
        while ($parents->offsetExists($node)) {
            $node = $parents[$node];
            if ($node instanceof Node\FunctionLike) {
                return $node;
            }
        }

        return null;
    }

    /**
     * A call of the module switch: on `$this` (own method, ModuleAwareFormTrait, ModuleGatedControllerTrait) or on
     * something typed ModuleConfigurationService (G60: `$this->flags->isModuleActive()` of a foreign object decides
     * nothing). Without a class (ModuleEntityUseRule) the receiver is not checked.
     *
     * @param list<string> $names
     */
    private function isModuleCall(Node $node, array $names, ?ClassReflection $class, ?Node $method, Scope $scope): bool
    {
        if (!GateAst::isMethodCall($node, ...$names)) {
            return false;
        }
        \assert($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall);
        if ($class === null || ($node->var instanceof Expr\Variable && $node->var->name === 'this')) {
            return true;
        }

        return GateAst::isA($node->var, $class, $method, $scope, 'App\Service\ModuleConfigurationService');
    }

    /** @return list<string> */
    private function fieldModules(string $field): array
    {
        foreach (self::FIELD_MODULES as $pattern => $modules) {
            if (preg_match($pattern, $field) === 1) {
                return $modules;
            }
        }

        return [];
    }

    private function formError(string $file, Node $call, string $field, string $message): IdentifierRuleError
    {
        $line = $call instanceof Expr\MethodCall && $call->name instanceof Node\Identifier
            ? $call->name->getStartLine() : $call->getStartLine();

        return RuleErrorBuilder::message(sprintf('Gate 11 [%s:%s]: %s', GateAst::relative($file), $field, $message))
            ->identifier('gate11.formField')->line($line)->build();
    }

    // ── Controller pass ──────────────────────────────────────────────────

    /** @return list<IdentifierRuleError> */
    private function controllerPass(Node\Stmt\ClassLike $classNode, ClassReflection $class, Scope $scope): array
    {
        $file = $scope->getFile();
        if (GateAst::markerOnMember($file, self::MARKER, $classNode)) {
            return [];
        }
        $className = $classNode->name?->toString() ?? '';
        $classRoutes = GateAst::attributes($classNode, ...self::ROUTE);
        [$prefixes, $classNames] = $this->routeParts($classRoutes, $scope);
        $classModules = $this->requiredModules($classNode, $scope);

        $errors = [];
        foreach ($classNode->getMethods() as $method) {
            if (!$method->isPublic()) {
                continue;
            }
            $routes = GateAst::attributes($method, ...self::ROUTE);
            if ($routes === [] && !($method->name->toLowerString() === '__invoke' && $classRoutes !== [])) {
                continue;
            }
            if (GateAst::markerOnMember($file, self::MARKER, $method)) {
                continue;
            }
            $gated = [...$classModules, ...$this->requiredModules($method, $scope), ...$this->decidingChecks($method, $scope, $class)];
            [$paths, $names, $requirements] = $routes === [] ? [[''], [''], [[]]] : $this->routeParts($routes, $scope);
            foreach ($paths as $i => $path) {
                foreach ($prefixes === [] ? [''] : $prefixes as $prefix) {
                    $haystack = sprintf('%s %s%s %s%s', $className, $prefix, $path, implode(' ', $classNames), $names[$i] ?? '');
                    $expected = [];
                    foreach (self::CONTROLLER_MODULES as $pattern => $module) {
                        if (preg_match($pattern, $haystack) === 1) {
                            $expected[] = $module;
                        }
                    }
                    if ($expected === [] && preg_match(self::DOWNLOAD_ROUTE, $prefix . $path) === 1) {
                        $download = sprintf('%s%s %s %s', $prefix, $path, $names[$i], implode(' ', $requirements[$i] ?? []));
                        foreach (self::DOWNLOAD_MODULES as $pattern => $module) {
                            if (preg_match($pattern, $download) === 1) {
                                $expected[] = $module;
                            }
                        }
                    }
                    if ($expected !== [] && array_intersect($expected, $gated) === []) {
                        $errors[] = RuleErrorBuilder::message(sprintf(
                            'Gate 11 [%s:%s:route]: route "%s%s" (%s::%s) serves module %s but has no '
                            . '#[RequiresModule], deciding checkModuleActive() or `// %s: <reason>`.',
                            GateAst::relative($file),
                            $method->name->toString(),
                            $prefix,
                            $path,
                            $className,
                            $method->name->toString(),
                            implode('/', array_unique($expected)),
                            self::MARKER,
                        ))->identifier('gate11.route')->line($method->name->getStartLine())->build();
                        continue 3;
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Paths and names of route attributes.
     *
     * @param list<Node\Attribute> $routes
     * @return array{list<string>, list<string>, list<list<string>>}
     */
    private function routeParts(array $routes, Scope $scope): array
    {
        $paths = [];
        $names = [];
        $requirements = [];
        foreach ($routes as $route) {
            $path = GateAst::strings(GateAst::arg($route, 0, 'path'), $scope);
            $name = GateAst::strings(GateAst::arg($route, 1, 'name'), $scope);
            $requirement = GateAst::strings(GateAst::arg($route, 2, 'requirements'), $scope);
            foreach ($path === [] ? [''] : $path as $p) {
                $paths[] = $p;
                $names[] = implode(' ', $name);
                $requirements[] = $requirement;
            }
        }

        return [$paths, $names, $requirements];
    }

    /** @return list<string> */
    public function requiredModules(Node $member, Scope $scope): array
    {
        $modules = [];
        foreach (GateAst::attributes($member, self::REQUIRES_MODULE) as $attr) {
            foreach ($attr->args as $arg) {
                $modules = [...$modules, ...GateAst::strings($arg->value, $scope)];
            }
        }

        return $modules;
    }

    /**
     * Modules of checkModuleActive()/isModuleActive() calls whose result ends the action when the module is off
     * (T4 M1–M3): the failure branch of an `if` refuses (redirect, 403/404, throw — G52: any other `return` serves
     * the page anyway), and its condition is true whenever the module is off — `!isModuleActive('x')`,
     * `isModuleActive('x') === false`, `checkModuleActive('x')` (a redirect when off), `!a || !b`. An
     * `if (isModuleActive('x')) { return redirect }` (inverted), `&&` with another condition and a module flag
     * passed into `render([...])` gate nothing. `if (isModuleActive('x')) { … } else { return refusal }` and
     * `return isModuleActive('x') ? page : refusal` / `return checkModuleActive('x') ?? page` decide as well (G51:
     * the branch taken with the module off must be the refusal). G53: the check must stand before the first side
     * effect (flush, persist, remove, save…, file writes) of the action. G60: the receiver is `$this` or a
     * ModuleConfigurationService (checked when $class is given).
     *
     * @return list<string>
     */
    public function decidingChecks(ClassMethod $method, Scope $scope, ?ClassReflection $class = null): array
    {
        $ctx = ['class' => $class, 'method' => $method];
        $variables = [];
        $refusing = [];
        foreach (GateAst::find($method, static fn (Node $n): bool => $n instanceof Expr\Assign, true) as $assign) {
            \assert($assign instanceof Expr\Assign);
            if ($assign->var instanceof Expr\Variable && is_string($assign->var->name)) {
                if ($this->isModuleCall($assign->expr, ['checkModuleActive', 'isModuleActive', 'isAnyModuleActive'], $class, $method, $scope)) {
                    $variables[$assign->var->name] = $assign->expr;
                }
                if ($this->isModuleCall($assign->expr, ['checkModuleActive'], $class, $method, $scope)
                    || $this->refusalExpr($assign->expr, [])) {
                    $refusing[] = $assign->var->name;
                }
            }
        }
        $firstEffect = $this->firstSideEffect($method, $scope);

        $modules = [];
        foreach (GateAst::find($method, static fn (Node $n): bool => true, true) as $n) {
            if ($firstEffect !== null && $n->getStartFilePos() > $firstEffect) {
                continue;
            }
            if ($n instanceof Node\Stmt\If_ || $n instanceof Node\Stmt\ElseIf_) {
                if ($this->refuses($n->stmts, $refusing)) {
                    $modules = [...$modules, ...$this->offWhen($n->cond, $variables, $scope, false, $ctx)];
                }
                if ($n instanceof Node\Stmt\If_ && $n->else !== null && $n->elseifs === []
                    && $this->refuses($n->else->stmts, $refusing)) {
                    $modules = [...$modules, ...$this->offWhen($n->cond, $variables, $scope, true, $ctx)];
                }
            }
            if ($n instanceof Node\Stmt\Return_) {
                $expr = $n->expr;
                if ($expr instanceof Expr\Ternary) {
                    if ($this->refusalExpr($expr->if ?? $expr->cond, $refusing)) {
                        $modules = [...$modules, ...$this->offWhen($expr->cond, $variables, $scope, false, $ctx)];
                    }
                    if ($this->refusalExpr($expr->else, $refusing)) {
                        $modules = [...$modules, ...$this->offWhen($expr->cond, $variables, $scope, true, $ctx)];
                    }
                }
                if ($expr instanceof Expr\BinaryOp\Coalesce
                    && $this->isModuleCall($expr->left, ['checkModuleActive'], $class, $method, $scope)) {
                    $modules = [...$modules, ...$this->modulesOf($expr->left, $scope)];
                }
            }
        }

        return $modules;
    }

    /** Start offset of the first call in the action that writes (G53), null when there is none. */
    private function firstSideEffect(ClassMethod $method, Scope $scope): ?int
    {
        $first = null;
        foreach (GateAst::calls($method, $scope, true) as $call) {
            if ($call['name'] !== null && preg_match(
                '/^(flush|persist|remove|executestatement|executeupdate|file_put_contents|unlink|save\w*|delete\w*)$/',
                $call['name'],
            ) === 1) {
                $pos = $call['node']->getStartFilePos();
                $first = $first === null ? $pos : min($first, $pos);
            }
        }

        return $first;
    }

    /**
     * True when the statements refuse the request: they throw, deny access or return a redirect / error response.
     *
     * @param Node|list<Node> $nodes
     * @param list<string> $refusing variables that hold a refusal (`$r = $this->checkModuleActive(…)`)
     */
    private function refuses(Node|array $nodes, array $refusing): bool
    {
        foreach (GateAst::find($nodes, static fn (Node $n): bool => true, true) as $n) {
            if ($n instanceof Expr\Throw_ || GateAst::isMethodCall($n, 'denyAccessUnlessGranted')) {
                return true;
            }
            if ($n instanceof Node\Stmt\Return_ && $n->expr !== null && $this->refusalExpr($n->expr, $refusing)) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $refusing */
    private function refusalExpr(?Expr $expr, array $refusing): bool
    {
        if ($expr === null) {
            return false;
        }
        if ($expr instanceof Expr\Variable) {
            return is_string($expr->name) && in_array($expr->name, $refusing, true);
        }
        foreach (GateAst::find($expr, static fn (Node $n): bool => true) as $n) {
            if ($n instanceof Expr\Throw_) {
                return true;
            }
            if (($n instanceof Expr\MethodCall || $n instanceof Expr\NullsafeMethodCall || $n instanceof Expr\StaticCall)
                && preg_match('/^(redirect\w*|createnotfoundexception|createaccessdeniedexception|forward)$/', GateAst::callName($n) ?? '') === 1) {
                return true;
            }
            if ($n instanceof Expr\New_ && $n->class instanceof Node\Name
                && preg_match('/RedirectResponse$|AccessDenied\w*Exception$|NotFound\w*Exception$|Forbidden\w*Exception$/', $n->class->toString()) === 1) {
                return true;
            }
            if ($n instanceof Node\Arg && (($n->value instanceof Node\Scalar\Int_ && $n->value->value >= 300 && $n->value->value < 600)
                || ($n->value instanceof Expr\ClassConstFetch && $n->value->name instanceof Node\Identifier
                    && preg_match('/^HTTP_(?!OK$|CREATED$|ACCEPTED$|NO_CONTENT$|CONTINUE$)/', $n->value->name->toString()) === 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Modules for which $cond is true whenever the module is off ($negate: false whenever it is off).
     *
     * @param array<string, Expr> $variables
     * @param array{class: ?ClassReflection, method: ?Node} $ctx
     * @return list<string>
     */
    private function offWhen(Expr $cond, array $variables, Scope $scope, bool $negate, array $ctx): array
    {
        if ($cond instanceof Expr\Variable && is_string($cond->name) && isset($variables[$cond->name])) {
            $cond = $variables[$cond->name];
        }
        if ($cond instanceof Expr\Assign && $cond->var instanceof Expr\Variable) {
            $cond = $cond->expr;
        }
        if ($cond instanceof Expr\BooleanNot) {
            return $this->offWhen($cond->expr, $variables, $scope, !$negate, $ctx);
        }
        if ($cond instanceof Expr\BinaryOp\Identical || $cond instanceof Expr\BinaryOp\Equal
            || $cond instanceof Expr\BinaryOp\NotIdentical || $cond instanceof Expr\BinaryOp\NotEqual) {
            $flip = $cond instanceof Expr\BinaryOp\NotIdentical || $cond instanceof Expr\BinaryOp\NotEqual;
            foreach ([[$cond->left, $cond->right], [$cond->right, $cond->left]] as [$side, $literal]) {
                if (GateAst::isFalse($literal) || GateAst::isNull($literal)) {
                    return $this->offWhen($side, $variables, $scope, $negate !== !$flip, $ctx);
                }
                if (GateAst::isTrue($literal)) {
                    return $this->offWhen($side, $variables, $scope, $negate !== $flip, $ctx);
                }
            }

            return [];
        }
        if (!$negate && ($cond instanceof Expr\BinaryOp\BooleanOr || $cond instanceof Expr\BinaryOp\LogicalOr)) {
            return [...$this->offWhen($cond->left, $variables, $scope, false, $ctx),
                ...$this->offWhen($cond->right, $variables, $scope, false, $ctx)];
        }
        if ($negate && ($cond instanceof Expr\BinaryOp\BooleanAnd || $cond instanceof Expr\BinaryOp\LogicalAnd)) {
            // `if (a && b) { page } else { refuse }`: off a or off b ends the action.
            return [...$this->offWhen($cond->left, $variables, $scope, true, $ctx),
                ...$this->offWhen($cond->right, $variables, $scope, true, $ctx)];
        }
        // checkModuleActive() is truthy (a redirect) when the module is off; isModuleActive() is true when it is on.
        if ($this->isModuleCall($cond, ['checkModuleActive'], $ctx['class'], $ctx['method'], $scope)) {
            return $negate ? [] : $this->modulesOf($cond, $scope);
        }
        if ($this->isModuleCall($cond, ['isModuleActive', 'isAnyModuleActive'], $ctx['class'], $ctx['method'], $scope)) {
            return $negate ? $this->modulesOf($cond, $scope) : [];
        }

        return [];
    }

    /** @return list<string> */
    private function modulesOf(Expr $call, Scope $scope): array
    {
        return GateAst::strings(GateAst::arg($call, 0), $scope);
    }
}
