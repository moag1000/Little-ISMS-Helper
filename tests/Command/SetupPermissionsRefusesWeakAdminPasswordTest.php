<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Repository\UserRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/** #1710: the first admin never gets "admin123" or another known default, and nothing is created on refusal. */
final class SetupPermissionsRefusesWeakAdminPasswordTest extends KernelTestCase
{
    /** @return iterable<string, array{string}> */
    public static function weakPasswords(): iterable
    {
        yield 'known default' => ['admin123'];
        yield 'known default, other case' => ['Password'];
        yield 'too short' => ['abc123'];
    }

    #[Test]
    #[DataProvider('weakPasswords')]
    public function aWeakPasswordCreatesNoAccount(string $password): void
    {
        self::bootKernel();
        $email = 'weak-' . bin2hex(random_bytes(4)) . '@example.test';
        $tester = new CommandTester((new Application(self::$kernel))->find('app:setup-permissions'));

        $exit = $tester->execute(['--admin-email' => $email, '--admin-password' => $password]);

        self::assertSame(1, $exit);
        self::assertStringContainsString('Admin account not created', $tester->getDisplay());
        self::assertNull(self::getContainer()->get(UserRepository::class)->findOneBy(['email' => $email]));
    }
}
