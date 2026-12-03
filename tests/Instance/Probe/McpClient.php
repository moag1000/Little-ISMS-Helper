<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/** One signed-in MCP caller (bearer token) for the probes that do more than read: tools/call and what came back. */
final class McpClient
{
    public const string TOOL_FAILED = 'The tool failed.';

    public function __construct(private readonly Http $http)
    {
    }

    public static function forToken(string $base, string $token): self
    {
        return new self(new Http($base, $token));
    }

    /**
     * @param array<string, mixed> $arguments
     * @return array{status: int, offered: bool, error: bool, text: string, data: array<string, mixed>}
     *         offered = the server knows the tool for this caller (a reading role is not offered `save_record`)
     */
    public function call(string $tool, array $arguments = []): array
    {
        $answer = $this->http->request('POST', '/mcp', ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'], (string) json_encode([
            'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => $arguments === [] ? new \stdClass() : $arguments],
        ]));
        $decoded = json_decode($answer['body'], true);
        $decoded = is_array($decoded) ? $decoded : [];
        $result = is_array($decoded['result'] ?? null) ? $decoded['result'] : [];
        $text = (string) ($result['content'][0]['text'] ?? ($decoded['error']['message'] ?? ''));

        return [
            'status' => $answer['status'],
            'offered' => !isset($decoded['error']) || ($decoded['error']['code'] ?? 0) !== -32602,
            'error' => isset($decoded['error']) || ($result['isError'] ?? false) === true || $answer['status'] >= 400,
            'text' => $text,
            'data' => is_array($result['structuredContent'] ?? null) ? $result['structuredContent'] : [],
        ];
    }
}
