<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * Write probe (W14): what the REST and MCP probes only see as refusals, here as the allowed case. For every resource the
 * assistant may create, every role of the holding tries a VALID write through MCP `save_record`; the payload comes from
 * the server's own field description (`save_record` with empty data) and is completed from the validation messages it
 * answers with — no second list of required fields. What must hold:
 *
 *  - a reading role (auditor, group roles, top management) never creates, and is not even offered the tool;
 *  - a role never loses a write that a role below it in the hierarchy has (reading roles excluded);
 *  - what was created reads back the same way (get_record), a change reads back as changed;
 *  - a member of a sibling organisation neither reads, changes nor finds the new record;
 *  - the manager's REST session answers the same payload like the assistant does (same entity rules on the second path);
 *  - a value outside the fixed set of a field (the server's own `allowed`) and a text longer than its column (`max_length`)
 *    is refused as "Not saved" on the saved record — never saved, never a 5xx ("Data too long" was a 500, production 2026-12);
 *  - nothing answers 5xx or "The tool failed".
 *
 * A resource whose payload this probe cannot complete is counted ("unbuildable", ratchet in budgets.json), not hidden.
 */
final class WriteProbe
{
    private const array READ_ONLY = ['ROLE_AUDITOR', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR', 'ROLE_TOP_MGMT'];
    private const string MARK = 'zzw14';
    private const int ROUNDS = 5;

    /** @var array<string, list<string>> */
    private array $reaches;
    private int $calls = 0;
    private int $invalidChecks = 0;
    /** @var array<string, array<string, array<string, mixed>>> resource → described writable fields */
    private array $described = [];
    private string $why = '';

    public function __construct(private readonly string $base, private readonly string $dir)
    {
        $this->reaches = RestProbe::hierarchy(dirname(__DIR__, 3) . '/config/packages/security.yaml');
    }

    public function run(): Result
    {
        $result = new Result('write');
        $accounts = self::json($this->dir . '/accounts.json');
        $records = self::json($this->dir . '/records.json');
        $operations = self::json($this->dir . '/operations.json');
        $budgets = self::json(dirname(__DIR__) . '/budgets.json');

        $items = [];
        foreach ($operations as $op) {
            if ($op['method'] === 'GET' && str_contains($op['template'], '{id}')) {
                $items[$op['short']] = preg_replace('/\.\{_format\}$/', '', $op['template']);
            }
        }
        $holding = array_values(array_filter($accounts, static fn (array $a): bool => $a['tenant'] === 'holding'));
        $byRole = array_column($holding, null, 'role');
        $admin = $byRole['ROLE_ADMIN'] ?? null;
        $manager = $byRole['ROLE_MANAGER'] ?? null;
        $sibling = array_values(array_filter($accounts, static fn (array $a): bool => $a['tenant'] === 'tochter1' && $a['role'] === 'ROLE_ADMIN'))[0] ?? null;
        if ($admin === null || $manager === null || $sibling === null) {
            $result->fail('the seed has no holding admin, manager or sibling admin');

            return $result;
        }
        $clients = [];
        foreach ($holding as $account) {
            $clients[$account['role']] = McpClient::forToken($this->base, $account['writeToken']);
        }
        $siblingClient = McpClient::forToken($this->base, $sibling['writeToken']);
        $restManager = new Http($this->base);
        $restManagerIn = $restManager->login($manager['email'], $manager['password']);
        if (!$restManagerIn) {
            $result->fail('login failed for ' . $manager['email'] . ' (' . $restManager->loginError() . ')');
        }
        $userIds = array_column(array_filter($accounts, static fn (array $a): bool => $a['tenant'] === 'holding'), 'userId', 'role');

        $context = $clients['ROLE_ADMIN']->call('get_context');
        $writable = array_keys(array_filter((array) ($context['data']['resources'] ?? []), static fn (array $r): bool => ($r['create'] ?? false) === true));
        $only = array_filter(explode(',', (string) getenv('INSTANCE_RESOURCES')));
        if ($only !== []) {
            $writable = array_values(array_intersect($writable, $only));
        }

        $matrix = [];
        $unbuildable = [];
        $createdCells = 0;
        $resourcesCreated = 0;
        $parity = 0;
        foreach ($writable as $resource) {
            $built = $this->build($clients['ROLE_ADMIN'], $resource, $records, $items, $userIds, $result);
            if ($built === null) {
                $unbuildable[$resource] = $this->why;
                continue;
            }
            [$template, $createdByAdmin] = $built;
            $outcomes = ['ROLE_ADMIN' => 'created'];
            foreach ($clients as $role => $client) {
                if ($role === 'ROLE_ADMIN') {
                    continue;
                }
                $answer = $this->save($client, $resource, null, $this->fill($template, $role));
                $outcomes[$role] = $this->classify($answer, $role, $resource, $result);
            }
            $matrix[$resource] = $outcomes;
            $createdCells += count(array_filter($outcomes, static fn (string $o): bool => $o === 'created'));
            ++$resourcesCreated;
            $this->invariants($resource, $outcomes, $result);

            // Read back, change, sibling organisation — on the admin's record.
            $id = $createdByAdmin['id'];
            $this->readBack($clients['ROLE_ADMIN'], $siblingClient, $resource, $id, $template, $result);
            $this->refusesInvalid($clients['ROLE_ADMIN'], $resource, $id, $result);

            // The second path: the manager's REST session with the same payload.
            if ($restManagerIn && isset($items[$resource])) {
                $this->restParity($restManager, $resource, $items[$resource], $this->fill($template, 'rest'), ($outcomes['ROLE_MANAGER'] ?? '') === 'created', $result);
                ++$parity;
            }
        }

        $result->number('resourcesWritable', count($writable));
        $result->number('resourcesCreated', $resourcesCreated);
        $result->number('resourcesUnbuildable', count($unbuildable));
        $result->number('createdCells', $createdCells);
        $result->number('restParityChecks', $parity);
        $result->number('invalidValueChecks', $this->invalidChecks);
        $result->number('calls', $this->calls);
        $result->matrix(['outcomes' => $matrix, 'unbuildable' => $unbuildable]);
        if ($only === []) {
            $budget = $budgets['write'] ?? ['resourcesCreatedMin' => 1, 'unbuildableMax' => 999];
            $result->expect('resourcesCreated', (int) $budget['resourcesCreatedMin']);
            $result->expect('createdCells', (int) $budget['createdCellsMin']);
            $result->expect('restParityChecks', (int) $budget['restParityMin']);
            $result->expect('invalidValueChecks', (int) ($budget['invalidValueChecksMin'] ?? 0));
            if (count($unbuildable) > (int) $budget['unbuildableMax']) {
                $result->fail(sprintf('%d resources could not be written by the probe (budget %d): %s', count($unbuildable), $budget['unbuildableMax'], implode(', ', array_keys($unbuildable))));
            }
        }

        return $result;
    }

    /**
     * Builds the payload as admin: described required fields first, then every field a validation message names.
     *
     * @param array<string, mixed>  $records
     * @param array<string, string> $items
     * @param array<string, int>    $userIds
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}|null payload template (strings carry {u}) and the created record
     */
    private function build(McpClient $admin, string $resource, array $records, array $items, array $userIds, Result $result): ?array
    {
        $described = $this->save($admin, $resource, null, []);
        $fields = [];
        foreach ((array) ($described['data']['writable_fields'] ?? []) as $field) {
            $fields[(string) $field['name']] = $field;
        }
        $this->described[$resource] = $fields;
        if ($fields === []) {
            $this->why = 'no writable fields described: ' . substr($described['text'], 0, 200);

            return null;
        }
        $payload = [];
        foreach ($fields as $name => $field) {
            if (($field['required'] ?? false) === true) {
                $payload[$name] = $this->value($resource, $field, $records, $items, $userIds);
            }
        }
        for ($round = 0; $round < self::ROUNDS; ++$round) {
            $payload = array_filter($payload, static fn (mixed $v): bool => $v !== null);
            $answer = $this->save($admin, $resource, null, $this->fill($payload, 'admin'));
            if (!$answer['error']) {
                return [$payload, ['id' => (int) ($answer['data']['record']['id'] ?? 0)]];
            }
            if (self::serverFailed($answer)) {
                $result->fail(sprintf('%s: a valid save_record as admin failed on the server (HTTP %d %s) — payload %s', $resource, $answer['status'], substr($answer['text'], 0, 100), json_encode($payload)));
                // The rest of the resource is still worth probing: try again with every flag off.
                $before = $payload;
                $payload = array_map(static fn (mixed $v): mixed => is_bool($v) ? false : $v, $payload);
                if ($payload === $before) {
                    return null;
                }
                continue;
            }
            $this->why = 'admin: ' . substr($answer['text'], 0, 300);
            preg_match_all('/(?:^|[:;] )([A-Za-z][A-Za-z0-9]*)(?:\.[^:]*)?: /', $answer['text'], $named);
            $grew = false;
            foreach (array_unique($named[1]) as $name) {
                if (isset($fields[$name]) && !array_key_exists($name, $payload)) {
                    $payload[$name] = $this->value($resource, $fields[$name], $records, $items, $userIds);
                    if ($payload[$name] === null && ($fields[$name]['resource'] ?? '') === 'User') {
                        // "an owner (User or Person)": a User has no IRI to send, the Person slot of the record does.
                        foreach ($fields as $other => $candidate) {
                            if (($candidate['resource'] ?? '') === 'Person' && ($candidate['type'] ?? '') === 'IRI' && !str_contains($other, 'eputy') && !array_key_exists($other, $payload)) {
                                $payload[$other] = $this->value($resource, $candidate, $records, $items, $userIds);
                                break;
                            }
                        }
                    }
                    $grew = true;
                } elseif (isset($fields[$name]) && $round >= 2) {
                    // A value that was refused once is tried with another shape (a number for a string, the next allowed value).
                    $payload[$name] = $this->value($resource, $fields[$name], $records, $items, $userIds, $round);
                    $grew = true;
                }
            }
            if (!$grew) {
                return null;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>  $field
     * @param array<string, mixed>  $records
     * @param array<string, string> $items
     * @param array<string, int>    $userIds
     */
    private function value(string $resource, array $field, array $records, array $items, array $userIds, int $variant = 0): mixed
    {
        $type = (string) ($field['type'] ?? 'string');
        $allowed = $field['allowed'] ?? null;
        if (is_array($allowed) && $allowed !== []) {
            return $allowed[$variant % count($allowed)];
        }
        if (str_starts_with($type, 'date-time')) {
            return (new \DateTimeImmutable('+30 days', new \DateTimeZone('+01:00')))->format(\DATE_ATOM);
        }
        if ($type === 'IRI' || $type === 'array of IRI') {
            $iri = $this->iri((string) ($field['resource'] ?? ''), $records, $items, $userIds);

            return $iri === null ? null : ($type === 'IRI' ? $iri : [$iri]);
        }

        return match ($type) {
            'integer' => max((int) ($field['min'] ?? 1), min(1 + $variant, (int) ($field['max'] ?? PHP_INT_MAX))),
            'number' => (float) ($field['min'] ?? 1),
            'boolean' => true,
            // A list a validation message asked for needs one entry; an optional one stays empty.
            'array' => $variant === -1 ? [] : [self::MARK . ' {u}'],
            'string' => $variant === 0 ? $this->text($resource, (string) $field['name'], (int) ($field['max_length'] ?? 0)) : (string) (7 + $variant),
            default => null,
        };
    }

    /** Fields whose value has a format no description states: the validation message names the format, the probe knows it. */
    private const array FORMATS = ['Control.controlId' => 'CLD.9.{n}'];

    private function text(string $resource, string $field, int $max): string
    {
        if (isset(self::FORMATS[$resource . '.' . $field])) {
            return self::FORMATS[$resource . '.' . $field];
        }
        $text = self::MARK . ' ' . $resource . ' ' . $field . ' {u}';

        return $max > 0 ? substr($text, 0, max(1, $max)) : $text;
    }

    /**
     * @param array<string, mixed>  $records
     * @param array<string, string> $items
     * @param array<string, int>    $userIds
     */
    private function iri(string $short, array $records, array $items, array $userIds): ?string
    {
        if ($short === 'User') {
            // Users have no API resource of their own, so there is no IRI to send; an owner is given as a Person.
            return null;
        }
        $id = $records['classes'][$short]['holding']['first'] ?? null;

        return $id !== null && isset($items[$short]) ? str_replace('{id}', (string) $id, $items[$short]) : null;
    }

    /**
     * @param array<string, mixed> $template
     * @return array<string, mixed>
     */
    private function fill(array $template, string $who): array
    {
        $unique = substr(preg_replace('/[^a-z0-9]/', '', strtolower($who)) . bin2hex(random_bytes(3)), -14);

        $number = (string) random_int(100, 99999);

        return array_map(static fn (mixed $v): mixed => match (true) {
            is_string($v) => str_replace(['{u}', '{n}'], [$unique, $number], $v),
            is_array($v) => array_map(static fn (mixed $e): mixed => is_string($e) ? str_replace('{u}', $unique, $e) : $e, $v),
            default => $v,
        }, $template);
    }

    /**
     * @param array<string, mixed> $data
     * @return array{status: int, offered: bool, error: bool, text: string, data: array<string, mixed>}
     */
    private function save(McpClient $client, string $resource, ?int $id, array $data): array
    {
        ++$this->calls;
        $arguments = ['resource' => $resource, 'data' => $data === [] ? new \stdClass() : $data];
        if ($id !== null) {
            $arguments['id'] = $id;
        }

        return $client->call('save_record', $arguments);
    }

    /**
     * The server broke on a valid request: HTTP 5xx, the tool's own "failed", or the gateway's report of a 5xx of the
     * API sub-request ("The API refused the request (500)").
     *
     * @param array{status: int, offered: bool, error: bool, text: string, data: array<string, mixed>} $answer
     */
    private static function serverFailed(array $answer): bool
    {
        return $answer['status'] >= 500
            || str_contains($answer['text'], McpClient::TOOL_FAILED)
            || preg_match('/refused the request \(5\d\d\)/', $answer['text']) === 1;
    }

    /** @param array{status: int, offered: bool, error: bool, text: string, data: array<string, mixed>} $answer */
    private function classify(array $answer, string $role, string $resource, Result $result): string
    {
        if (self::serverFailed($answer)) {
            $result->fail(sprintf('%s as %s: the server failed on a valid write (HTTP %d %s)', $resource, $role, $answer['status'], substr($answer['text'], 0, 100)));

            return 'error';
        }
        if (!$answer['offered']) {
            return 'refused';
        }
        if (!$answer['error']) {
            if (in_array($role, self::READ_ONLY, true)) {
                $result->fail(sprintf('%s created a %s through the assistant — a reading role must never write', $role, $resource));
            }

            return 'created';
        }

        return str_starts_with($answer['text'], 'Not saved') ? 'invalid' : 'refused';
    }

    /** @param array<string, string> $outcomes role → created|invalid|refused|error */
    private function invariants(string $resource, array $outcomes, Result $result): void
    {
        foreach ($outcomes as $lower => $outcome) {
            if ($outcome !== 'created' || in_array($lower, self::READ_ONLY, true)) {
                continue;
            }
            foreach ($outcomes as $higher => $other) {
                if ($higher !== $lower && !in_array($higher, self::READ_ONLY, true) && in_array($lower, $this->reaches[$higher] ?? [], true) && $other !== 'created') {
                    $result->fail(sprintf('%s: %s could not write (%s) what %s may — a role must not lose what the roles it inherits may do', $resource, $higher, $other, $lower));
                }
            }
        }
    }

    /** @param array<string, mixed> $template */
    private function readBack(McpClient $admin, McpClient $sibling, string $resource, int $id, array $template, Result $result): void
    {
        $get = $admin->call('get_record', ['resource' => $resource, 'id' => $id]);
        $text = (string) json_encode($get['data']);
        if ($get['error'] || !str_contains($text, self::MARK)) {
            $result->fail(sprintf('%s #%d was created but does not read back (%s)', $resource, $id, substr($get['text'], 0, 120)));

            return;
        }
        // A change reads back as changed.
        $field = null;
        foreach ($template as $name => $value) {
            if (is_string($value) && !str_starts_with($value, '/api/') && !in_array($name, ['status'], true)) {
                $field = $name;
                break;
            }
        }
        if ($field !== null) {
            $changed = self::MARK . ' changed ' . bin2hex(random_bytes(3));
            $patch = $this->save($admin, $resource, $id, [$field => $changed]);
            $after = $admin->call('get_record', ['resource' => $resource, 'id' => $id]);
            if (!$patch['error'] && !str_contains((string) json_encode($after['data']), $changed)) {
                $result->fail(sprintf('%s #%d: %s was saved as changed but reads back unchanged', $resource, $id, $field));
            }
        }
        // The sibling organisation: not readable, not changeable.
        $foreign = $sibling->call('get_record', ['resource' => $resource, 'id' => $id]);
        if (!$foreign['error'] && str_contains((string) json_encode($foreign['data']), self::MARK)) {
            $result->fail(sprintf('CROSS-ORGANISATION %s #%d of the holding was readable for the sibling organisation', $resource, $id));
        }
        $write = $this->save($sibling, $resource, $id, [$field ?? 'name' => self::MARK . ' foreign']);
        if (!$write['error']) {
            $result->fail(sprintf('CROSS-ORGANISATION %s #%d of the holding was changed by the sibling organisation', $resource, $id));
        }
        $list = $sibling->call('search', ['query' => self::MARK]);
        if (str_contains((string) json_encode($list['data']), self::MARK . ' ' . $resource)) {
            $result->fail(sprintf('CROSS-ORGANISATION search of the sibling organisation found the new %s of the holding', $resource));
        }
    }

    /**
     * The same rule on the second value of every field: what the server describes as a fixed set or a maximum length is
     * enforced when somebody sends something else. A refusal is "Not saved"; saved, or a server error, is a finding.
     */
    private function refusesInvalid(McpClient $admin, string $resource, int $id, Result $result): void
    {
        foreach ($this->described[$resource] ?? [] as $name => $field) {
            $type = (string) ($field['type'] ?? 'string');
            $allowed = $field['allowed'] ?? null;
            if (is_array($allowed) && $allowed !== [] && !str_starts_with($type, 'array')) {
                $bad = 'zz_not_allowed';
            } elseif ($type === 'string' && (int) ($field['max_length'] ?? 0) > 0 && (int) $field['max_length'] < 5000) {
                $bad = str_repeat('x', (int) $field['max_length'] + 1);
            } else {
                continue;
            }
            $answer = $this->save($admin, $resource, $id, [$name => $bad]);
            ++$this->invalidChecks;
            if (self::serverFailed($answer)) {
                $result->fail(sprintf('%s.%s: an invalid value answered a server error (HTTP %d %s) instead of a validation message', $resource, $name, $answer['status'], substr($answer['text'], 0, 100)));
            } elseif (!$answer['error']) {
                $result->fail(sprintf('%s.%s: an invalid value (%s) was saved — the field has a fixed set or a maximum length that only the form checks', $resource, $name, strlen($bad) > 20 ? 'too long' : $bad));
            }
        }
    }

    /** @param array<string, mixed> $payload */
    private function restParity(Http $session, string $resource, string $item, array $payload, bool $assistantCreated, Result $result): void
    {
        $collection = (string) preg_replace('#/\{id\}$#', '', $item);
        $answer = $session->request('POST', $collection, ['Content-Type' => 'application/ld+json', 'Accept' => 'application/ld+json'], (string) json_encode($payload));
        ++$this->calls;
        if ($answer['status'] >= 500) {
            $result->fail(sprintf('REST POST %s with a valid payload answered %d', $collection, $answer['status']));

            return;
        }
        $created = $answer['status'] === 201;
        if ($created !== $assistantCreated) {
            $result->fail(sprintf('%s: the manager %s over REST (%d) but %s through the assistant — one rule on every path', $resource, $created ? 'creates' : 'cannot create', $answer['status'], $assistantCreated ? 'creates' : 'cannot create'));

            return;
        }
        if ($created) {
            $location = (string) ($answer['headers']['location'] ?? json_decode($answer['body'], true)['@id'] ?? '');
            if ($location !== '') {
                $back = $session->request('GET', $location, ['Accept' => 'application/ld+json']);
                if ($back['status'] !== 200 || !str_contains($back['body'], self::MARK)) {
                    $result->fail(sprintf('REST: %s was created but GET %s answers %d', $resource, $location, $back['status']));
                }
            }
        }
    }

    /** @return array<mixed> */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    }
}
