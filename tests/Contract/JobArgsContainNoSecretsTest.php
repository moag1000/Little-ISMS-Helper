<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Job\AsyncJobInterface;
use App\Service\Job\JobSecret;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S37b (T7): job arguments end up in `messenger_messages` (Messenger mode) and in logs, so a
 * password, secret or token never travels in them in clear text. A job names such an argument
 * only with the suffix `Sealed` and opens it with {@see JobSecret}. Jobs are found on their
 * own: every `AsyncJobInterface` class reads its arguments with `$ctx->arg('name')`, and every
 * place that dispatches one builds an `$args` array with the same names.
 */
final class JobArgsContainNoSecretsTest extends TestCase
{
    private const string SECRET_NAME = '/pass(?:word|wd)|secret|token|api_?key|credential/i';

    #[Test]
    public function jobsReadNoClearTextSecretArguments(): void
    {
        $jobs = 0;
        foreach (glob(dirname(__DIR__, 2) . '/src/Job/*.php') ?: [] as $file) {
            $class = 'App\\Job\\' . basename($file, '.php');
            if (!(new \ReflectionClass($class))->implementsInterface(AsyncJobInterface::class)) {
                continue;
            }
            ++$jobs;
            preg_match_all('/->arg\(\s*[\'"]([^\'"]+)[\'"]/', (string) file_get_contents($file), $m);
            foreach ($m[1] as $name) {
                self::assertFalse(
                    $this->isClearTextSecret($name),
                    sprintf('%s reads argument "%s": secrets travel sealed (JobSecret) under a name ending in "Sealed".', $class, $name),
                );
            }
        }
        self::assertGreaterThan(5, $jobs, 'the job classes must be found');
    }

    #[Test]
    public function dispatchersPassNoClearTextSecretArguments(): void
    {
        $checked = 0;
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src', \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            // A dispatcher of jobs: names a `…Job::class` and hands arguments to a job dispatcher.
            if (!preg_match('/\\b\w+Job::class/', $source) || !preg_match('/jobDispatcher|asyncJobDispatcher|JobDispatcher/', $source)) {
                continue;
            }
            ++$checked;
            // Keys of `$args = [...]` / `jobArgs: [...]` blocks.
            preg_match_all('/(?:\$args\s*=|jobArgs:)\s*\[(.*?)\];?\s*\n/s', $source, $blocks);
            foreach ($blocks[1] as $block) {
                preg_match_all('/[\'"]([A-Za-z_]+)[\'"]\s*=>/', $block, $keys);
                foreach ($keys[1] as $name) {
                    self::assertFalse(
                        $this->isClearTextSecret($name),
                        sprintf('%s passes job argument "%s" in clear text: seal it with JobSecret under a name ending in "Sealed".', $file->getFilename(), $name),
                    );
                }
            }
        }
        self::assertGreaterThan(3, $checked, 'the dispatching controllers must be found');
    }

    private function isClearTextSecret(string $name): bool
    {
        return preg_match(self::SECRET_NAME, $name) === 1 && !str_ends_with($name, JobSecret::ARG_SUFFIX);
    }
}
