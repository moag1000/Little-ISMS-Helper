<?php

declare(strict_types=1);

namespace App\Tests\PHPStan\Rule\Gate;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Gate 91 (T3: AST rule, replaces check_mfa_login_state.py): the second factor has one state and no side door.
 *
 * S8 (2026-11): remember-me, a second login and the password re-auth each skipped the TOTP code because every
 * path kept its own session flags. `App\Security\Mfa\MfaSessionState` holds the state of a login.
 *
 *   1. A `_security.mfa_*` session key outside MfaSessionState is a second writer or reader of the state.
 *   2. A hand-made login needs `MfaSessionState::begin()` in the same method: putting a token into the token
 *      storage (`->setToken(<not null>)`, `?->setToken()`, `setToken(...)`, `call_user_func([$ts, 'setToken'])`),
 *      naming a firewall's session key (any string that starts with `_security_`, also as a class constant, built
 *      with sprintf/concatenation, or inside `->replace([...])`) or touching `$_SESSION`. `begin()` counts only on
 *      an MfaSessionState (property, parameter or local of that type), not any `->begin()`. A reviewed exception
 *      carries `// @mfa-ok: <reason>` in the lead of that method.
 *   3. `'/setup'` is not an always-allowed path of the MFA enforcers, and every prefix of their ALLOWED_PREFIXES is on
 *      the pinned list PINNED_PREFIXES (`'/'` or `'/setup/wizard'` would open a way around the challenge).
 *
 * G1a: session keys fold (`implode`, `strrev`, concatenation), `$GLOBALS` counts like `$_SESSION`, call names fold
 * (`call_user_func([$ts, 'set' . 'Token'])`), a `begin()` in dead code or after a return counts no more, traits are
 * read per using class. `Security::login()` / `authenticateUser()` are no sites: they fire LoginSuccessEvent and
 * `MfaLoginListener` starts the state for every login of the web firewall.
 *
 */
final class MfaLoginStateRule extends ClassLikeGateRule
{
    private const STATE = 'App\Security\Mfa\MfaSessionState';
    private const ENFORCERS = [
        'App\EventSubscriber\MfaEnforcerSubscriber',
        'App\EventSubscriber\MfaEnrollmentEnforcerSubscriber',
    ];
    /** Path prefixes the two enforcers may let through while the second factor is outstanding (G100/G101). */
    private const PINNED_PREFIXES = [
        '/profile/mfa', '/mfa', '/mfa-challenge', '/mfa-verify', '/logout', '/_wdt', '/_profiler', '/_error',
        '/login', '/oauth/azure', '/saml', '/preferences/dismiss',
    ];
    /** Strings that start with `_security_` but are no session key of a firewall: [class, value]. */
    private const NOT_A_SESSION_KEY = [
        ['App\EventSubscriber\SecurityEventSubscriber', '_security_token'], // request attribute, read only
    ];

    protected function processClassLike(Node\Stmt\ClassLike $classNode, ClassReflection $reflection, Scope $scope): array
    {
        $class = $reflection;
        if (!str_starts_with($class->getName(), 'App\\') || $class->getName() === self::STATE) {
            return [];
        }
        $file = $scope->getFile();
        $rel = GateAst::relative($file);
        $errors = [];

        foreach (GateAst::find($classNode, static fn (Node $n): bool => $n instanceof Node\Scalar\String_) as $string) {
            \assert($string instanceof Node\Scalar\String_);
            if (preg_match('/^_security\.mfa_/', $string->value) === 1) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Gate 91 [%s]: session key "%s" outside MfaSessionState — use the class.',
                    $rel,
                    $string->value,
                ))->identifier('gate91.sessionKey')->line($string->getStartLine())->build();
            }
        }

        $parents = GateAst::parents($classNode);
        foreach ($this->sites($classNode, $class, $scope) as [$site, $what, $stateKey]) {
            if ($stateKey) {
                $errors[] = RuleErrorBuilder::message(sprintf(
                    'Gate 91 [%s]: session key "%s" outside MfaSessionState — use the class.',
                    $rel,
                    $what,
                ))->identifier('gate91.sessionKey')->line($site->getStartLine())->build();
                continue;
            }
            $method = $this->methodOf($site, $parents);
            if ($method !== null && ($this->begins($method, $class, $scope, $parents)
                || GateAst::markerOnMember($file, '@mfa-ok', $method))) {
                continue;
            }
            $errors[] = RuleErrorBuilder::message(sprintf(
                'Gate 91 [%s]: %s without MfaSessionState::begin() in the same method — a login that never asks '
                . 'for the second factor (or `// @mfa-ok: <reason>` on the method).',
                $rel,
                $what,
            ))->identifier('gate91.handMadeLogin')->line($site->getStartLine())->build();
        }

        if (in_array($class->getName(), self::ENFORCERS, true)) {
            foreach ($classNode->getConstants() as $constants) {
                foreach ($constants->consts as $const) {
                    if ($const->name->toString() === 'ALLOWED_PREFIXES') {
                        array_push($errors, ...$this->prefixErrors($const->value, $rel, $scope));
                    }
                }
            }
        }

        return $errors;
    }

    /**
     * Paths the enforcers let through while the second factor is outstanding. The list is pinned here (G100/G101):
     * a prefix that is not in it (`'/'`, `'/setup/wizard'`, …) opens a way around the challenge.
     *
     * @return list<\PHPStan\Rules\IdentifierRuleError>
     */
    private function prefixErrors(Expr $value, string $rel, Scope $scope): array
    {
        $errors = [];
        if (!$value instanceof Expr\Array_) {
            return [RuleErrorBuilder::message(sprintf(
                'Gate 91 [%s]: ALLOWED_PREFIXES must be a literal list the gate can read.',
                $rel,
            ))->identifier('gate91.prefixNotAllowed')->line($value->getStartLine())->build()];
        }
        foreach ($value->items as $item) {
            foreach (GateAst::fold($item->value, $scope) ?? [null] as $prefix) {
                if ($prefix !== null && rtrim($prefix, '/') === '/setup') {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'Gate 91 [%s]: \'/setup\' always allowed while MFA is outstanding — only before setup.',
                        $rel,
                    ))->identifier('gate91.setupAllowed')->line($item->getStartLine())->build();
                } elseif ($prefix === null || !in_array($prefix, self::PINNED_PREFIXES, true)) {
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        'Gate 91 [%s]: path prefix %s is not on the list of paths allowed while MFA is outstanding '
                        . '(%s).',
                        $rel,
                        $prefix === null ? '(not readable)' : '"' . $prefix . '"',
                        implode(', ', self::PINNED_PREFIXES),
                    ))->identifier('gate91.prefixNotAllowed')->line($item->getStartLine())->build();
                }
            }
        }

        return $errors;
    }

    /** @return list<array{Node, string, bool}> */
    private function sites(Node\Stmt\ClassLike $classNode, ClassReflection $class, Scope $scope): array
    {
        $sites = [];
        $inner = new \SplObjectStorage();
        $literalMfa = static fn (Node $x): bool => $x instanceof Node\Scalar\String_
            && preg_match('/^_security\.mfa_/', $x->value) === 1;
        foreach (GateAst::find($classNode, static fn (Node $n): bool => true) as $n) {
            if ($n instanceof Expr\BinaryOp\Concat || $n instanceof Expr\FuncCall) {
                // T4 F1 / G1a: `'_security' . '_main'`, `sprintf('%s_main', '_security')`,
                // `implode('_', ['', 'security', 'main'])`, `strrev('niam_ytiruces_')`: the folded text names the key.
                if (!isset($inner[$n])) {
                    $texts = GateAst::fold($n, $scope) ?? [];
                    $text = '';
                    foreach ([...$texts, GateAst::template($n, $scope) ?? ''] as $candidate) {
                        if (str_starts_with($candidate, '_security')) {
                            $text = $candidate;
                            break;
                        }
                    }
                    $literalSite = GateAst::find($n, static fn (Node $x): bool => ($x instanceof Node\Scalar\String_
                        && str_starts_with($x->value, '_security_')) || ($x instanceof Node\InterpolatedStringPart
                        && str_starts_with($x->value, '_security_'))) !== [];
                    if (str_starts_with($text, '_security_') && !$literalSite
                        && !in_array([$class->getName(), $text], self::NOT_A_SESSION_KEY, true)) {
                        $sites[] = [$n, sprintf('firewall session key "%s" put together from parts', $text), false];
                    }
                    foreach ($texts as $candidate) {
                        if (preg_match('/^_security\.mfa_/', $candidate) === 1 && GateAst::find($n, $literalMfa) === []) {
                            $sites[] = [$n, $candidate, true];
                            break;
                        }
                    }
                    if ($text !== '' || $texts !== []) {
                        foreach (GateAst::find($n, static fn (Node $x): bool => $x !== $n
                            && ($x instanceof Expr\BinaryOp\Concat || $x instanceof Expr\FuncCall)) as $child) {
                            $inner[$child] = true;
                        }
                    }
                }
            }
            if ($n instanceof Expr\Variable && $n->name === 'GLOBALS') {
                $sites[] = [$n, '$GLOBALS (reaches $_SESSION) used', false];
            } elseif ($n instanceof Node\Scalar\String_ && str_starts_with($n->value, '_security_')
                && !in_array([$class->getName(), $n->value], self::NOT_A_SESSION_KEY, true)) {
                $sites[] = [$n, sprintf('firewall session key "%s"', $n->value), false];
            } elseif ($n instanceof Node\Scalar\InterpolatedString && $n->parts !== []
                && $n->parts[0] instanceof Node\InterpolatedStringPart
                && str_starts_with($n->parts[0]->value, '_security_')) {
                $sites[] = [$n, 'firewall session key built from "_security_"', false];
            } elseif ($n instanceof Expr\Variable && $n->name === '_SESSION') {
                $sites[] = [$n, '$_SESSION written by hand', false];
            }
        }
        // `->setToken($t)`, `?->setToken()`, `->{'set' . 'Token'}()`, `[$ts, 'setToken']`, `call_user_func(…)`
        foreach (GateAst::calls($classNode, $scope) as $call) {
            if ($call['name'] !== 'settoken') {
                continue;
            }
            $node = $call['node'];
            if ($call['kind'] === 'callable') {
                $sites[] = [$node, 'setToken called by name', false];
            } elseif ($node instanceof Expr\CallLike && ($node->isFirstClassCallable()
                || !GateAst::isNull(GateAst::arg($node, 0, 'token')))) {
                $sites[] = [$node, 'token put into the token storage', false];
            }
        }
        $byLine = [];
        foreach ($sites as $site) {
            $byLine[$site[0]->getStartLine() . ($site[2] ? 'k' : '')] ??= $site;
        }

        return array_values($byLine);
    }

    /** @param \SplObjectStorage<Node, Node> $parents */
    private function methodOf(Node $node, \SplObjectStorage $parents): ?ClassMethod
    {
        while ($parents->offsetExists($node)) {
            $node = $parents[$node];
            if ($node instanceof ClassMethod) {
                return $node;
            }
        }

        return null;
    }

    /**
     * `begin()` on an MfaSessionState that runs: not in an `if (false)` branch, not after a return (G89/G99).
     *
     * @param \SplObjectStorage<Node, Node> $parents
     */
    private function begins(ClassMethod $method, ClassReflection $class, Scope $scope, \SplObjectStorage $parents): bool
    {
        foreach (GateAst::calls($method, $scope) as $call) {
            $node = $call['node'];
            if ($call['name'] === 'begin' && $call['kind'] === 'method' && $call['receiver'] !== null
                && $node instanceof Expr\CallLike && !$node->isFirstClassCallable()
                && GateAst::isA($call['receiver'], $class, $method, $scope, self::STATE)
                && !GateAst::dead($node, $parents, $scope)) {
                return true;
            }
        }

        return false;
    }

}
