<?php

declare(strict_types=1);

namespace App\Tests\Instance\Probe;

use App\Schedule;
use App\Tests\Instance\Seed\InstanceScenarioCommand;
use OTPHP\TOTP;

/**
 * Runtime probe (W14): the write paths no HTTP matrix reaches, run against the live instance once per night.
 *
 *  1. Scheduler: every command of `Schedule::COMMAND_TASKS` (read from the class: a new task is run the day it exists)
 *     as its own process, like the worker would; exit code 0, no exception in the output; afterwards every
 *     organisation still holds what it held (no run pinned one organisation, deleted or moved another's rows).
 *  2. Messenger and mail: templated mails go on the real Doctrine queue, a worker (`messenger:consume`) delivers them to
 *     the catching SMTP sink; recipient, organisation marker, template output and `lang` of what arrived are read.
 *  3. Webhooks: loopback, private and metadata targets are refused and recorded.
 *  4. Import: a CSV with `tenant` and `status` columns lands in the batch's organisation, with the default status.
 *  5. MFA sign-in: password alone opens nothing (pages and REST), a wrong code does not, the right one does, the same
 *     code a second time does not.
 *  6. Restore with a foreign tenant_id, a foreign record id and a privileged role (last: it rewrites an organisation).
 *
 * Scenarios 3, 4, 6 and the mails' creation need the application's services: `instance:scenario <name>`
 * (tests/Instance/Seed/InstanceScenarioCommand.php) runs them and prints JSON. What a complete run must reach is stated
 * with `expect()`; the mail templates without `lang` are a known count in budgets.json (W15 brings it to 0).
 */
final class RuntimeProbe
{
    /** @var array<string, string> */
    private array $env;
    private int $scenarioChecks = 0;

    public function __construct(private readonly string $base, private readonly string $dir)
    {
        $this->env = self::environment($dir . '/instance.env');
    }

    public function run(): Result
    {
        $result = new Result('runtime');
        $accounts = json_decode((string) file_get_contents($this->dir . '/accounts.json'), true, 512, JSON_THROW_ON_ERROR);
        $budgets = json_decode((string) file_get_contents(dirname(__DIR__) . '/budgets.json'), true, 512, JSON_THROW_ON_ERROR)['runtime'] ?? [];

        $sessions = [];
        foreach (['holding', 'tochter1', 'tochter2'] as $tenant) {
            $account = array_values(array_filter($accounts, static fn (array $a): bool => $a['tenant'] === $tenant && $a['role'] === 'ROLE_ADMIN'))[0] ?? null;
            $http = new Http($this->base);
            if ($account === null || !$http->login($account['email'], $account['password'])) {
                $result->fail(sprintf('login failed for the %s admin (%s)', $tenant, isset($http) ? $http->loginError() : 'no account'));
                continue;
            }
            $sessions[$tenant] = $http;
        }
        $result->number('sessions', count($sessions));
        $result->expect('sessions', 3);
        if (count($sessions) < 3) {
            return $result;
        }

        $this->scheduler($sessions, $result);
        $this->mail($result, $budgets);
        foreach (['webhook', 'import'] as $scenario) {
            $this->scenario($scenario, $result);
        }
        $this->mfa($result);
        $this->scenario('restore', $result); // last: it rewrites an organisation
        $afterRestore = $this->assetTotals($sessions);
        $result->number('assetsHoldingAfterRestore', $afterRestore['holding'] ?? 0);
        $result->expect('assetsHoldingAfterRestore', 1);

        $result->number('scenarioChecks', $this->scenarioChecks);
        // The sum of what each part reports, not a constant: a part that stops early cannot hide behind the others.
        $result->expect('scenarioChecks', count(Schedule::COMMAND_TASKS) + array_sum(InstanceScenarioCommand::CHECKS) + 3 + 7);

        return $result;
    }

    /** @param array<string, Http> $sessions */
    private function scheduler(array $sessions, Result $result): void
    {
        $before = $this->assetTotals($sessions);
        $ran = 0;
        $slowest = 0.0;
        $seconds = [];
        foreach (Schedule::COMMAND_TASKS as [, $line]) {
            $started = microtime(true);
            $answer = $this->console(explode(' ', $line . ' --no-interaction'), 280);
            $took = microtime(true) - $started;
            $slowest = max($slowest, $took);
            $seconds[$line] = $took;
            ++$ran;
            ++$this->scenarioChecks;
            $output = $answer['stdout'] . $answer['stderr'];
            if ($answer['code'] !== 0 || preg_match('/Exception|Fatal error|Uncaught/', $output) === 1) {
                $result->fail(sprintf('scheduled command `%s` (exit %d): %s', $line, $answer['code'], trim(substr(preg_replace('/\s+/', ' ', $output) ?? '', 0, 220))));
            }
        }
        $after = $this->assetTotals($sessions);
        foreach ($before as $tenant => $count) {
            if (($after[$tenant] ?? null) !== $count) {
                $result->fail(sprintf('after the scheduled commands the organisation %s holds %s assets instead of %d', $tenant, $after[$tenant] ?? '?', $count));
            }
        }
        $result->number('scheduledCommandsRun', $ran);
        $result->number('slowestCommandSeconds', (int) round($slowest));
        // Which command is slow stays readable in the job summary (the artifact is not always reachable).
        arsort($seconds);
        $result->number('slowestCommands', implode('; ', array_map(
            static fn (string $line, float $took): string => sprintf('%s %d s', $line, (int) round($took)),
            array_keys(array_slice($seconds, 0, 3, true)),
            array_slice($seconds, 0, 3, true),
        )));
        $result->expect('scheduledCommandsRun', count(Schedule::COMMAND_TASKS));
    }

    /** @param array<string, mixed> $budgets */
    private function mail(Result $result, array $budgets): void
    {
        $folder = $this->dir . '/mail';
        @mkdir($folder, 0775, true);
        foreach (glob($folder . '/*.eml') ?: [] as $old) {
            @unlink($old);
        }
        $data = $this->scenario('mail', $result);
        $recipient = (string) ($data['mails']['to'] ?? '');
        // A worker: consume the queue until it is empty (the scheduler runs above queued mails too — a few hundred
        // reminder mails stand before the two of this scenario, so the loop is bounded by time, not by a round count).
        $until = time() + 240;
        while (time() < $until) {
            $this->console(['messenger:consume', 'async', '--limit=200', '--time-limit=20', '-q'], 90);
            if ($this->queueDepth() <= 0) {
                break;
            }
        }
        $left = $this->queueDepth();
        if ($left < 0) {
            $result->fail('mail: `messenger:stats` printed no count for the async transport');
        }
        $result->number('mailQueueLeft', $left);
        $mails = [];
        foreach (glob($folder . '/*.eml') ?: [] as $file) {
            $mails[] = (string) file_get_contents($file);
        }
        $result->number('mailsCaught', count($mails));
        $ours = array_values(array_filter($mails, static fn (string $m): bool => str_contains($m, $recipient) && str_contains($m, 'ISMS')));
        $this->scenarioChecks += 3;
        if (count($ours) < 2) {
            $result->fail(sprintf('mail: %d of the 2 queued mails to %s reached the SMTP sink (queue left %d)', count($ours), $recipient, $left));
        }
        $withoutLang = 0;
        $leaks = [];
        foreach ($mails as $mail) {
            $body = quoted_printable_decode($mail);
            // A mail to an account of organisation X carries records of X only: names are `zz<code> …`, accounts
            // `<slug>@<code>.instance.test` (InstanceSeedCommand). Mails to the subsidiaries carry their own marker.
            $envelope = preg_match('/^X-Envelope-To: (.*)$/m', $body, $to) === 1 ? $to[1] : '';
            preg_match_all('/@([a-z0-9]+)\.instance\.test/', $envelope, $domains);
            foreach (array_unique($domains[1]) as $code) {
                preg_match_all('/zz(holding|tochter1|tochter2)\b/', $body, $names);
                foreach (array_unique($names[1]) as $name) {
                    if ($name !== $code) {
                        $leaks[$code . ' → ' . $name] = ($leaks[$code . ' → ' . $name] ?? 0) + 1;
                    }
                }
            }
            if (preg_match('/\{\{|\{%|Twig\\Error|Unable to find template/', $body) === 1) {
                $result->fail('mail: a mail carries unrendered template code');
            }
        }
        foreach ($leaks as $direction => $count) {
            $result->fail(sprintf('mail: %d mails to an account of one organisation carry a record name of another (%s)', $count, $direction));
        }
        // `lang` is judged on the two mails this run asked for (the queue may hold more, from other runs): a count that
        // depended on how many reminders happened to be due would not be a ratchet.
        foreach ($ours as $mail) {
            if (preg_match('/<html[^>]*>/i', quoted_printable_decode($mail), $tag) === 1 && stripos($tag[0], 'lang=') === false) {
                ++$withoutLang;
            }
        }
        $result->number('mailsWithoutLang', $withoutLang);
        $known = (int) ($budgets['mailsWithoutLangKnown'] ?? 0);
        if ($withoutLang > $known) {
            $result->fail(sprintf('mail: %d mails without <html lang> (known %d) — WCAG 3.1.1, one language per mail', $withoutLang, $known));
        }
        $result->expect('mailsCaught', 2);
        if ($left > 0) {
            $result->fail(sprintf('mail: the queue did not empty within 240 s of worker runs (%d left, %d mails caught)', $left, count($mails)));
        }
    }

    private function mfa(Result $result): void
    {
        $data = $this->scenario('mfa-account', $result);
        $account = $data['mfa'] ?? null;
        if (!is_array($account)) {
            return;
        }
        $code = TOTP::createFromSecret((string) $account['secret'])->now();
        $checks = 0;
        $fail = function (string $what) use ($result, &$checks): void {
            ++$checks;
            $result->fail('MFA: ' . $what);
        };
        $pass = function () use (&$checks): void {
            ++$checks;
        };
        foreach (['first sign-in' => true, 'second sign-in with the same code' => false] as $label => $expectOpen) {
            $http = new Http($this->base);
            if (!$http->login((string) $account['email'], (string) $account['password'])) {
                $fail($label . ': the password login itself failed (' . $http->loginError() . ')');
                continue;
            }
            // The password alone opens nothing.
            $page = $http->request('GET', '/de/dashboard');
            $blocked = $page['status'] !== 200 || str_contains($page['headers']['location'] ?? '', 'mfa');
            $blocked ? $pass() : $fail($label . ': the dashboard opened with the password alone');
            $api = $http->request('GET', '/api/assets?itemsPerPage=1', ['Accept' => 'application/ld+json']);
            $api['status'] === 200 ? $fail($label . ': REST answered 200 before the second factor') : $pass();

            $challenge = $http->request('GET', '/de/mfa-challenge');
            $csrf = preg_match('/name="_token" value="([^"]+)"/', $challenge['body'], $m) === 1 ? $m[1] : '';
            if ($challenge['status'] !== 200 || $csrf === '') {
                $fail($label . ': no challenge form (HTTP ' . $challenge['status'] . ')');
                continue;
            }
            $post = static fn (string $c): array => $http->request('POST', '/de/mfa-verify', ['Content-Type' => 'application/x-www-form-urlencoded'], http_build_query(['_token' => $csrf, 'token_id' => $account['tokenId'], 'code' => $c]));
            if ($expectOpen) {
                $wrong = $post($code === '000000' ? '111111' : '000000');
                $stillBlocked = $http->request('GET', '/de/dashboard');
                ($stillBlocked['status'] !== 200) ? $pass() : $fail('a wrong code opened the dashboard (' . $wrong['status'] . ')');
                $challenge = $http->request('GET', '/de/mfa-challenge');
                $csrf = preg_match('/name="_token" value="([^"]+)"/', $challenge['body'], $m) === 1 ? $m[1] : $csrf;
            }
            $post($code);
            $open = $http->request('GET', '/de/dashboard');
            $isOpen = $open['status'] === 200;
            if ($expectOpen && !$isOpen) {
                $fail('the right code did not open the dashboard (HTTP ' . $open['status'] . ' ' . ($open['headers']['location'] ?? '') . ')');
            } elseif (!$expectOpen && $isOpen) {
                $fail('a code accepted once was accepted again (NIS-2 Art. 21(2)(j): a code counts once)');
            } else {
                $pass();
            }
        }
        $this->scenarioChecks += $checks;
        $result->number('mfaChecks', $checks);
        $result->expect('mfaChecks', 7);
    }

    /** @return array<string, mixed> the scenario's data */
    private function scenario(string $name, Result $result): array
    {
        $answer = $this->console(['instance:scenario', $name], 280);
        $decoded = json_decode(substr($answer['stdout'], (int) strpos($answer['stdout'], '{')), true);
        if (!is_array($decoded)) {
            $result->fail(sprintf('scenario %s printed no JSON (exit %d): %s', $name, $answer['code'], substr(trim($answer['stdout'] . $answer['stderr']), 0, 200)));

            return [];
        }
        $count = count($decoded['checks']);
        $least = InstanceScenarioCommand::CHECKS[$name] ?? null;
        if ($least !== null && $count < $least) {
            $result->fail(sprintf('scenario %s reported %d checks, a complete run reports %d (it ended early)', $name, $count, $least));
        }
        foreach ($decoded['checks'] as $check) {
            ++$this->scenarioChecks;
            if ($check['ok'] !== true) {
                $result->fail(sprintf('%s [%s]', $check['name'], $check['detail']));
            }
        }

        return (array) ($decoded['data'] ?? []);
    }

    /** Messages waiting in the async transport; -1 when `messenger:stats` could not be read (never a silent 0). */
    private function queueDepth(): int
    {
        $answer = $this->console(['messenger:stats', '--format=json'], 60);
        // The JSON object comes first; `uncountable_transports` holds a list, so the first `[` is NOT the start.
        $stats = json_decode(substr($answer['stdout'], (int) strpos($answer['stdout'], '{')), true);
        $count = is_array($stats) ? ($stats['transports']['async']['count'] ?? null) : null;

        return is_int($count) ? $count : -1;
    }

    /**
     * @param array<string, Http> $sessions
     * @return array<string, int>
     */
    private function assetTotals(array $sessions): array
    {
        $totals = [];
        foreach ($sessions as $tenant => $http) {
            $answer = $http->request('GET', '/api/assets?itemsPerPage=1', ['Accept' => 'application/ld+json']);
            if (preg_match('/"(?:hydra:)?totalItems":\s*(\d+)/', $answer['body'], $m) === 1) {
                $totals[$tenant] = (int) $m[1];
            }
        }

        return $totals;
    }

    /**
     * @param list<string> $arguments
     * @return array{code: int, stdout: string, stderr: string}
     */
    private function console(array $arguments, int $timeout): array
    {
        $process = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=2G', dirname(__DIR__, 3) . '/bin/console', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            dirname(__DIR__, 3),
            [...getenv(), ...$this->env, 'APP_ENV' => 'instance', 'APP_DEBUG' => '0'],
        );
        if (!is_resource($process)) {
            return ['code' => 127, 'stdout' => '', 'stderr' => 'cannot start php'];
        }
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $out = $err = '';
        $deadline = time() + $timeout;
        while (true) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }
            if (time() > $deadline) {
                proc_terminate($process, 9);
                $err .= ' [timeout after ' . $timeout . ' s]';
                break;
            }
            usleep(100000);
        }
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        $code = proc_close($process);

        return ['code' => isset($status['exitcode']) && $status['exitcode'] >= 0 && !$status['running'] ? (int) $status['exitcode'] : $code, 'stdout' => $out, 'stderr' => $err];
    }

    /** @return array<string, string> */
    private static function environment(string $file): array
    {
        $env = [];
        foreach (is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $line) {
            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $env[$key] = $value;
        }

        return $env;
    }
}
