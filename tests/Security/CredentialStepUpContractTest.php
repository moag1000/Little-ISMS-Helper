<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Security\StepUp\CredentialStepUp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S45: every controller action that writes a password or a second factor (MfaToken) of a signed-in
 * person asks {@see CredentialStepUp}. The test finds the actions itself (all of src/Controller), so a
 * new route that sets a password or removes a factor without the proof turns it red; exceptions carry
 * a reason.
 */
final class CredentialStepUpContractTest extends TestCase
{
    /** Calls that change what a person signs in with. */
    private const array WRITERS = [
        '->setPassword(',
        '->disableMfaToken(',
        '->regenerateBackupCodes(',
        '->remove($mfaToken)',
        '->resetByAdmin(',
    ];

    /** Class::method => reason why no step-up is needed. */
    private const array EXCEPTIONS = [
        'App\Controller\UserManagementController::new' => 'an administrator creates another person; the new person has no credential to prove with',
    ];

    #[Test]
    public function everyCredentialWritingActionAsksForTheProof(): void
    {
        $missing = [];
        $found = 0;
        foreach ($this->controllerClasses() as $class) {
            $reflection = new \ReflectionClass($class);
            foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
                if ($method->getDeclaringClass()->getName() !== $class || $method->getFileName() === false) {
                    continue;
                }
                $body = $this->body($method);
                $writes = array_filter(self::WRITERS, static fn (string $w): bool => str_contains($body, $w));
                if ($writes === []) {
                    continue;
                }
                ++$found;
                $key = $class . '::' . $method->getName();
                if (isset(self::EXCEPTIONS[$key])) {
                    continue;
                }
                if (!str_contains($body, 'stepUp->') && !str_contains($body, 'credentialStepUp->')) {
                    $missing[] = $key;
                }
            }
        }

        self::assertGreaterThanOrEqual(5, $found, 'the discovery found the known credential writers');
        self::assertSame([], $missing, 'credential-writing actions without CredentialStepUp (S45)');
    }

    #[Test]
    public function exceptionsStillExist(): void
    {
        foreach (array_keys(self::EXCEPTIONS) as $key) {
            [$class, $method] = explode('::', $key);
            self::assertTrue(method_exists($class, $method), $key . ' no longer exists: remove the exception');
        }
    }

    /** @return list<class-string> */
    private function controllerClasses(): array
    {
        $root = dirname(__DIR__, 2) . '/src/Controller';
        $classes = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));
        foreach ($iterator as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1, -4);
            $class = 'App\\Controller\\' . str_replace('/', '\\', $relative);
            if (class_exists($class) && !(new \ReflectionClass($class))->isAbstract()) {
                $classes[] = $class;
            }
        }

        return $classes;
    }

    private function body(\ReflectionMethod $method): string
    {
        $lines = file((string) $method->getFileName());
        if ($lines === false) {
            return '';
        }

        return implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
    }
}
