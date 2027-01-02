<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\DatabaseTestService;
use App\Service\EnvironmentWriter;
use App\Service\Setup\DatabaseProvisioner;
use App\Service\Setup\InstallationDefaults;
use App\Service\Setup\SetupDatabaseConfigurator;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Step 2 save: real services on a temp project dir with SQLite (no server needed).
 */
final class SetupDatabaseConfiguratorTest extends TestCase
{
    private string $dir;
    private SetupDatabaseConfigurator $configurator;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/sdc_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var', 0777, true);

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        $this->configurator = new SetupDatabaseConfigurator(
            new DatabaseTestService($this->dir),
            new EnvironmentWriter($this->dir),
            new DatabaseProvisioner(
                $this->createStub(EntityManagerInterface::class),
                $this->dir,
                new InstallationDefaults($this->createStub(Connection::class), $this->dir),
            ),
            $translator,
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/{,.}*', GLOB_BRACE) ?: [] as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        foreach (glob($this->dir . '/var/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir . '/var');
        @rmdir($this->dir);
    }

    #[Test]
    public function validSqliteConfigIsWrittenAndSessionValuesAreReturned(): void
    {
        $config = ['type' => 'sqlite', 'host' => 'localhost', 'port' => 0, 'name' => 'wizard', 'user' => 'u', 'password' => 'p', 'unixSocket' => null];

        $result = $this->configurator->configure($config, false);

        self::assertTrue($result['success']);
        self::assertSame([['success', 'setup.database.config_saved']], $result['flashes']);
        self::assertNull($result['testResult']);
        self::assertTrue($result['session']['setup_database_configured']);
        self::assertSame('sqlite', $result['session']['setup_db_type']);
        self::assertSame('wizard', $result['session']['setup_db_name']);
        self::assertNull($result['session']['setup_db_socket']);
        self::assertFileExists($this->dir . '/.env.local');
        self::assertStringContainsString('sqlite', (string) file_get_contents($this->dir . '/.env.local'));
    }

    #[Test]
    public function failedConnectionTestWritesNothingAndKeepsTheTestResult(): void
    {
        $result = $this->configurator->configure(['type' => 'oracle', 'name' => 'x'], false);

        self::assertFalse($result['success']);
        self::assertSame('error', $result['flashes'][0][0]);
        self::assertStringContainsString('Unsupported database type', $result['flashes'][0][1]);
        self::assertFalse($result['testResult']['success']);
        self::assertSame([], $result['session']);
        self::assertFileDoesNotExist($this->dir . '/.env.local');
    }
}
