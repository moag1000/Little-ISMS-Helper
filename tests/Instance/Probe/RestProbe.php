<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

use App\Tests\Instance\Seed\InstanceSeedCommand;
use Symfony\Component\Yaml\Yaml;

/**
 * REST probe: every API operation (var/instance/operations.json, taken from API Platform's own metadata) times
 * every role, as a signed-in session and with the role's API tokens, plus anonymous and sibling-organisation
 * callers. The answer per cell is measured, not expected from a table; what must hold is stated as invariants:
 *
 *  - no answer is a server error (5xx);
 *  - nobody without a session or token gets a 2xx;
 *  - a bearer token never writes over REST (405, `ReadOnlyApiSubscriber`);
 *  - roles that only read (auditors, group roles, top management) never pass a write;
 *  - a role never loses a READ that a role below it in the hierarchy has (monotonic over `role_hierarchy`; writes are
 *    excluded: reading roles are held back from them on purpose);
 *  - a member of the sibling organisation never reads or changes a record of another one.
 *
 * The matrix (operation × role → status) goes into the result; the nightly report shows which cells changed.
 */
final class RestProbe
{
    /** Roles that read everything they see and write nothing (CLAUDE.md "Security Checklist", ReadOnlyRoleSubscriber). */
    private const array READ_ONLY = ['ROLE_AUDITOR', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR', 'ROLE_TOP_MGMT'];

    /** @var array<string, list<string>> */
    private array $reaches = [];

    public function __construct(private readonly string $base, private readonly string $dir)
    {
        $this->reaches = self::hierarchy(dirname(__DIR__, 3) . '/config/packages/security.yaml');
    }

    public function run(): Result
    {
        $result = new Result('rest');
        $accounts = self::json($this->dir . '/accounts.json');
        $operations = self::json($this->dir . '/operations.json');
        $records = self::json($this->dir . '/records.json');

        $sessions = [];
        $read = [];
        $write = [];
        foreach ($accounts as $account) {
            if ($account['tenant'] !== 'holding') {
                continue;
            }
            $http = new Http($this->base);
            if (!$http->login($account['email'], $account['password'])) {
                $result->fail('login failed for ' . $account['email'] . ' (' . $http->loginError() . ')');
                continue;
            }
            $sessions[$account['role']] = $http;
            $read[$account['role']] = new Http($this->base, $account['readToken']);
            $write[$account['role']] = new Http($this->base, $account['writeToken']);
        }
        $siblings = [];
        foreach ($accounts as $account) {
            if (in_array($account['tenant'], ['tochter1', 'tochter2'], true) && in_array($account['role'], ['ROLE_USER', 'ROLE_MANAGER', 'ROLE_ADMIN'], true)) {
                $http = new Http($this->base);
                if ($http->login($account['email'], $account['password'])) {
                    $siblings[$account['tenant']][$account['role']] = $http;
                }
            }
        }
        $anonymous = new Http($this->base);

        $matrix = [];
        $skipped = 0;
        $cells = 0;
        $potential = 0;
        $holdingAccounts = count(array_filter($accounts, static fn (array $a): bool => $a['tenant'] === 'holding'));
        $only = array_filter(explode(',', (string) getenv('INSTANCE_RESOURCES')));
        foreach ($operations as $op) {
            $short = $op['short'];
            if ($only !== [] && !in_array($short, $only, true)) {
                continue;
            }
            $method = $op['method'];
            $template = preg_replace('/\.\{_format\}$/', '', $op['template']) ?? $op['template'];
            $key = $method . ' ' . $template;
            $firstHolding = $records['classes'][$short]['holding']['first'] ?? null;
            $firstSibling = $records['classes'][$short]['tochter2']['first'] ?? null;
            $needsId = str_contains($template, '{id}');
            if (preg_match('/\{(?!id\})[a-zA-Z_]+\}/', $template) === 1 || ($needsId && ($firstHolding === null || $method === 'GET' && $firstHolding === null))) {
                ++$skipped;
                continue;
            }
            $potential += $holdingAccounts;
            $isWrite = !in_array($method, ['GET', 'HEAD', 'OPTIONS'], true);

            // Anonymous: never a 2xx, never a server error.
            [$path, $headers, $body] = $this->shape($method, $template, $firstHolding);
            $answer = $anonymous->request($method, $path, $headers, $body);
            if ($answer['status'] >= 500 || $this->allowed($answer['status'])) {
                $result->fail(sprintf('anonymous %s %s answered %d', $method, $path, $answer['status']));
            }

            foreach ($sessions as $role => $session) {
                $id = $isWrite && $needsId ? ($records['pool'][$short][$role] ?? null) : $firstHolding;
                if ($needsId && $id === null) {
                    continue;
                }
                [$path, $headers, $body] = $this->shape($method, $template, $id);

                if ($isWrite) {
                    // The token first: it must be refused before the record is touched, so the session below still finds it.
                    $token = $write[$role]->request($method, $path, $headers, $body);
                    if ($token['status'] !== 405 && $token['status'] !== 401 && $token['status'] !== 403) {
                        $result->fail(sprintf('%s: a bearer token reached %s %s (%d) — writes over REST must answer 405', $role, $method, $path, $token['status']));
                    }
                    $matrix[$key]['token:' . $role] = $token['status'];
                } else {
                    $token = $read[$role]->request($method, $path, $headers, $body);
                    $matrix[$key]['token:' . $role] = $token['status'];
                }
                $answer = $session->request($method, $path, $headers, $body);
                ++$cells;
                $matrix[$key][$role] = $answer['status'];
                if ($answer['status'] >= 500 || $token['status'] >= 500) {
                    $result->fail(sprintf('%s %s %s answered %d (session) / %d (token)', $role, $method, $path, $answer['status'], $token['status']));
                }
                if ($isWrite && in_array($role, self::READ_ONLY, true) && $this->allowed($answer['status'])) {
                    $result->fail(sprintf('%s passed %s %s (%d) — a reading role must never write', $role, $method, $path, $answer['status']));
                }
                if (!$isWrite && $this->allowed($answer['status']) !== $this->allowed($token['status'])) {
                    $result->fail(sprintf('%s: %s %s answers %d for the session but %d for the token', $role, $method, $path, $answer['status'], $token['status']));
                }
            }

            // Sibling organisation: tochter1 against tochter2's record, and the other way round (reads).
            if ($firstSibling !== null || !$needsId) {
                foreach (['tochter1' => 'tochter2', 'tochter2' => 'tochter1'] as $from => $to) {
                    $target = $records['classes'][$short][$to]['first'] ?? null;
                    foreach ($siblings[$from] ?? [] as $role => $session) {
                        if ($isWrite && $role !== 'ROLE_ADMIN' || ($isWrite && $from !== 'tochter1')) {
                            continue;
                        }
                        $id = $isWrite ? ($records['pool'][$short]['@tochter2'] ?? null) : $target;
                        if ($needsId && $id === null) {
                            continue;
                        }
                        [$path, $headers, $body] = $this->shape($method, $template, $id);
                        $answer = $session->request($method, $path, $headers, $body);
                        $matrix[$key]['cross:' . $from . '>' . $to . ':' . $role] = $answer['status'];
                        $leak = !$isWrite && $needsId && $this->allowed($answer['status']);
                        $leakList = !$isWrite && !$needsId && str_contains($answer['body'], 'zz' . $to . ' ');
                        $leakWrite = $isWrite && $needsId && $this->allowed($answer['status']);
                        if ($leak || $leakList || $leakWrite) {
                            $result->fail(sprintf('CROSS-ORGANISATION %s (%s) %s %s reached a record of %s (%d)', $from, $role, $method, $path, $to, $answer['status']));
                        }
                        if ($answer['status'] >= 500) {
                            $result->fail(sprintf('%s (%s) %s %s answered %d', $from, $role, $method, $path, $answer['status']));
                        }
                    }
                }
            }
        }

        $this->monotonic($matrix, $result);
        $result->number('operations', count($operations));
        $result->number('operationsSkipped', $skipped);
        $result->number('cells', $cells);
        $result->number('sessions', count($sessions));
        $result->number('siblingSessions', array_sum(array_map('count', $siblings)));
        $result->number('cellsPossible', $potential);
        if ($only === []) {
            // Computed from this run's own inputs (accounts, operations): a run that lost its logins or most operations
            // is red here, not only when a failure happened to be counted (W14, F-A1).
            $result->expect('sessions', $holdingAccounts);
            $result->expect('siblingSessions', 6);
            $result->expect('cells', (int) floor($potential * 0.6));
            $result->expect('operations', 50);
        } else {
            $result->expect('cells', 1);
        }
        $result->matrix($matrix);

        return $result;
    }

    /** @return array{0: string, 1: array<string, string>, 2: ?string} */
    private function shape(string $method, string $template, int|string|null $id): array
    {
        $path = str_replace('{id}', (string) $id, preg_replace('/\.\{_format\}$/', '', $template) ?? $template);
        $headers = ['Accept' => 'application/ld+json'];
        $body = null;
        if ($method === 'GET' && !str_contains($template, '{id}')) {
            $path .= '?itemsPerPage=5';
        }
        if (in_array($method, ['POST', 'PUT'], true)) {
            $headers['Content-Type'] = 'application/ld+json';
            $body = '{}';
        } elseif ($method === 'PATCH') {
            $headers['Content-Type'] = 'application/merge-patch+json';
            $body = '{}';
        }

        return [$path, $headers, $body];
    }

    /** The role passed authorisation: success, or a validation answer (the body is empty on purpose). */
    private function allowed(int $status): bool
    {
        return ($status >= 200 && $status < 300) || $status === 400 || $status === 422;
    }

    /**
     * @param array<string, array<string, int>> $matrix
     */
    private function monotonic(array $matrix, Result $result): void
    {
        foreach ($matrix as $key => $cells) {
            if (!str_starts_with($key, 'GET ')) {
                continue; // writes: the reading roles inherit ROLE_USER yet are held back on purpose (ReadOnlyRoleSubscriber)
            }
            foreach ($cells as $lower => $status) {
                if (!str_starts_with($lower, 'ROLE_') || !$this->allowed($status)) {
                    continue;
                }
                foreach ($cells as $higher => $other) {
                    if ($higher !== $lower && str_starts_with($higher, 'ROLE_') && in_array($lower, $this->reaches[$higher] ?? [], true) && !$this->allowed($other)) {
                        $result->fail(sprintf('%s: %s (%d) may do what %s (%d) may — a role must not lose what the roles it inherits may do', $key, $higher, $other, $lower, $status));
                    }
                }
            }
        }
    }

    /** @return array<string, list<string>> role → roles it reaches through role_hierarchy (not itself) */
    public static function hierarchy(string $securityYaml): array
    {
        $raw = Yaml::parseFile($securityYaml)['security']['role_hierarchy'] ?? [];
        $reach = static function (string $role) use (&$reach, $raw): array {
            $out = [];
            foreach ((array) ($raw[$role] ?? []) as $child) {
                $out[] = $child;
                $out = [...$out, ...$reach($child)];
            }

            return array_values(array_unique($out));
        };
        $all = [];
        foreach (array_keys(InstanceSeedCommand::ROLES) as $role) {
            $all[$role] = $reach($role);
        }

        return $all;
    }

    /** @return array<mixed> */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }
}
