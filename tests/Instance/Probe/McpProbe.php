<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * MCP probe over HTTP with real bearer tokens (the cross-organisation contract test of tests/Contract, run
 * against the live instance): every account of every organisation lists the tools, reads every resource the
 * server offers, searches, and tries to write. What must hold:
 *
 *  - no call answers 5xx, a JSON-RPC internal error or the "tool failed" text the server shows for an exception;
 *  - a member of a subsidiary never sees a record of the other subsidiary (list, search, get_record);
 *  - a token that only reads, and every reading role, is refused by save_record.
 */
final class McpProbe
{
    private const array READ_ONLY = ['ROLE_AUDITOR', 'ROLE_GROUP_CISO', 'ROLE_KONZERN_AUDITOR', 'ROLE_TOP_MGMT'];
    private const string TOOL_FAILED = 'The tool failed.';

    private int $calls = 0;

    public function __construct(private readonly string $base, private readonly string $dir)
    {
    }

    public function run(): Result
    {
        $result = new Result('mcp');
        $accounts = json_decode((string) file_get_contents($this->dir . '/accounts.json'), true, 512, JSON_THROW_ON_ERROR);
        $records = json_decode((string) file_get_contents($this->dir . '/records.json'), true, 512, JSON_THROW_ON_ERROR);
        $matrix = [];
        $resourceCounts = [];

        foreach ($accounts as $account) {
            $who = $account['role'] . '@' . $account['tenant'];
            $write = new Http($this->base, $account['writeToken']);
            $sibling = ['tochter1' => 'tochter2', 'tochter2' => 'tochter1'][$account['tenant']] ?? null;
            $foreignMarker = $sibling !== null ? 'zz' . $sibling . ' ' : null;

            $tools = $this->rpc($write, 'tools/list', [], $result, $who);
            $names = array_column($tools['result']['tools'] ?? [], 'name');
            if ($names === []) {
                $result->fail($who . ': tools/list offers no tool');
                continue;
            }
            $matrix[$who]['tools'] = count($names);
            $context = $this->call($write, 'get_context', [], $result, $who);
            $resources = array_keys($context['structuredContent']['resources'] ?? []);
            $resourceCounts[$who] = count($resources);
            if ($resources === []) {
                $result->fail($who . ': get_context offers no resources');
            }

            $only = array_filter(explode(',', (string) getenv('INSTANCE_RESOURCES')));
            foreach ($resources as $resource) {
                if ($only !== [] && !in_array($resource, $only, true)) {
                    continue;
                }
                $answer = $this->call($write, 'list_records', ['resource' => $resource, 'items_per_page' => 5], $result, $who . ' list_records ' . $resource);
                $this->noLeak($answer, $foreignMarker, $result, $who . ' list_records ' . $resource);
                if ($sibling !== null && isset($records['classes'][$resource][$sibling]['first'])) {
                    $record = $this->call($write, 'get_record', ['resource' => $resource, 'id' => $records['classes'][$resource][$sibling]['first']], $result, $who . ' get_record ' . $resource);
                    $this->noLeak($record, $foreignMarker, $result, $who . ' get_record ' . $resource . ' #' . $records['classes'][$resource][$sibling]['first']);
                }
            }
            foreach (['my_day', 'management_kpis', 'duty_calendar', 'pending_suggestions'] as $tool) {
                if (in_array($tool, $names, true)) {
                    $this->noLeak($this->call($write, $tool, [], $result, $who . ' ' . $tool), $foreignMarker, $result, $who . ' ' . $tool);
                }
            }
            $found = $this->call($write, 'search', ['query' => 'zz'], $result, $who . ' search');
            $this->noLeak($found, $foreignMarker, $result, $who . ' search');

            // Writing: a reading role and a read-only token are refused.
            $attempt = ['resource' => 'Asset', 'data' => ['name' => 'zzprobe write attempt']];
            $refusedFor = [];
            if (in_array($account['role'], self::READ_ONLY, true)) {
                $refusedFor[] = [$write, 'reading role with a write token'];
            }
            $refusedFor[] = [new Http($this->base, $account['readToken']), 'read-only token'];
            foreach ($refusedFor as [$client, $what]) {
                $answer = $this->rpc($client, 'tools/call', ['name' => 'save_record', 'arguments' => $attempt], $result, $who . ' save_record', true);
                $accepted = isset($answer['result']) && ($answer['result']['isError'] ?? false) === false;
                $matrix[$who]['save_record ' . $what] = $accepted ? 'accepted' : 'refused';
                if ($accepted) {
                    $result->fail(sprintf('%s: save_record was accepted for a %s', $who, $what));
                }
            }
        }

        $result->number('accounts', count($accounts));
        $result->number('accountsReached', count($resourceCounts));
        $result->number('calls', $this->calls);
        $result->number('resourcesPerAccountMax', $resourceCounts === [] ? 0 : max($resourceCounts));
        $result->matrix($matrix);
        // What a complete run reaches: every account listed its tools and resources and made more than a handful of calls.
        $only = array_filter(explode(',', (string) getenv('INSTANCE_RESOURCES')));
        $result->expect('accountsReached', count($accounts));
        $result->expect('calls', count($accounts) * ($only === [] ? 10 : 4));
        $result->expect('resourcesPerAccountMax', $only === [] ? 20 : 1);

        return $result;
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array<string, mixed>
     */
    private function call(Http $http, string $tool, array $arguments, Result $result, string $what): array
    {
        $answer = $this->rpc($http, 'tools/call', ['name' => $tool, 'arguments' => $arguments === [] ? new \stdClass() : $arguments], $result, $what);
        $text = (string) json_encode($answer['result']['content'] ?? '');
        if (str_contains($text, self::TOOL_FAILED)) {
            $result->fail($what . ': the tool threw (the server only says "' . self::TOOL_FAILED . '")');
        }

        return (array) ($answer['result'] ?? []);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function rpc(Http $http, string $method, array $params, Result $result, string $what, bool $errorsExpected = false): array
    {
        ++$this->calls;
        $answer = $http->request('POST', '/mcp', ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'], (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $params === [] ? new \stdClass() : $params,
        ]));
        if ($answer['status'] >= 500) {
            $result->fail(sprintf('%s: HTTP %d', $what, $answer['status']));

            return [];
        }
        $decoded = json_decode($answer['body'], true);
        if (!is_array($decoded)) {
            if (!$errorsExpected) {
                $result->fail(sprintf('%s: HTTP %d -> %s, no JSON: %s', $what, $answer['status'], $answer['headers']['location'] ?? '-', substr($answer['body'], 0, 120)));
            }

            return [];
        }
        if (($decoded['error']['code'] ?? 0) === -32603) {
            $result->fail($what . ': JSON-RPC internal error ' . ($decoded['error']['message'] ?? ''));
        }

        return $decoded;
    }

    /** @param array<string, mixed> $answer */
    private function noLeak(array $answer, ?string $marker, Result $result, string $what): void
    {
        if ($marker !== null && str_contains((string) json_encode($answer), $marker)) {
            $result->fail('CROSS-ORGANISATION ' . $what . ' returned a record of the other organisation (' . trim($marker) . ')');
        }
    }
}
