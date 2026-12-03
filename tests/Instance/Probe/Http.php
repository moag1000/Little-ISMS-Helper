<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

/**
 * Minimal curl client for the probes: one cookie jar per instance of this class (a signed-in browser session),
 * no redirects followed, 429 answers retried after the pause the server asks for.
 */
final class Http
{
    private readonly string $jar;
    private string $loginError = '';

    public function __construct(private readonly string $base, private readonly ?string $bearer = null)
    {
        $this->jar = tempnam(sys_get_temp_dir(), 'instance-jar-') ?: throw new \RuntimeException('no temp file');
    }

    public function __destruct()
    {
        @unlink($this->jar);
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public function request(string $method, string $path, array $headers = [], ?string $body = null): array
    {
        for ($attempt = 0; ; ++$attempt) {
            $answer = $this->once($method, $path, $headers, $body);
            if ($answer['status'] !== 429 || $attempt >= 3) {
                return $answer;
            }
            sleep(min(65, max(1, (int) ($answer['headers']['retry-after'] ?? 30))));
        }
    }

    /** Form login like the browser: stateless CSRF accepts the literal token value with a same-origin header. */
    public function login(string $email, string $password, string $locale = 'de'): bool
    {
        $page = $this->request('GET', "/$locale/login");
        if ($page['status'] !== 200) {
            $this->loginError = sprintf('GET login: HTTP %d %s', $page['status'], $page['headers']['location'] ?? '');

            return false;
        }
        $answer = $this->request('POST', "/$locale/login", [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Origin' => $this->base,
        ], http_build_query(['_username' => $email, '_password' => $password, '_csrf_token' => 'csrf-token']));

        $this->loginError = sprintf('POST login: HTTP %d -> %s', $answer['status'], $answer['headers']['location'] ?? '-');

        return $answer['status'] === 302 && !str_contains($answer['headers']['location'] ?? '', '/login');
    }

    /** What the last {@see login()} saw, for the failure message. */
    public function loginError(): string
    {
        return $this->loginError;
    }

    /**
     * @param array<string, string> $headers
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    private function once(string $method, string $path, array $headers, ?string $body): array
    {
        $curl = curl_init($this->base . $path);
        $lines = [];
        foreach ($headers + ($this->bearer !== null ? ['Authorization' => 'Bearer ' . $this->bearer] : []) as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $responseHeaders = [];
        curl_setopt_array($curl, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_COOKIEFILE => $this->jar,
            CURLOPT_COOKIEJAR => $this->jar,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HEADERFUNCTION => static function ($c, string $line) use (&$responseHeaders): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $responseHeaders[strtolower(trim($name))] = trim($value);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

        return ['status' => $status, 'headers' => $responseHeaders, 'body' => is_string($raw) ? $raw : ''];
    }
}
