<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\EnvironmentWriter;
use App\Service\Setup\DatabaseProvisioner;
use App\Service\Setup\InstallationDefaults;
use App\Service\Setup\SetupDatabaseDefaultsResolver;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The step 2 pre-fill priority: session form data > resolved DATABASE_URL > .env.local > Docker defaults.
 */
final class SetupDatabaseDefaultsResolverTest extends TestCase
{
    private string $dir;
    private SetupDatabaseDefaultsResolver $resolver;
    /** @var array<string, string|null> */
    private array $savedEnv = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ddr_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var', 0777, true);
        foreach (['DATABASE_URL', 'MYSQL_PASSWORD', 'MYSQL_DATABASE', 'MYSQL_USER'] as $key) {
            $this->savedEnv[$key] = $_ENV[$key] ?? null;
            unset($_ENV[$key]);
            putenv($key);
        }
        $this->resolver = new SetupDatabaseDefaultsResolver(
            new EnvironmentWriter($this->dir),
            new DatabaseProvisioner(
                $this->createStub(EntityManagerInterface::class),
                $this->dir,
                new InstallationDefaults($this->createStub(Connection::class), $this->dir),
            ),
        );
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key]);
                putenv($key);
            } else {
                $_ENV[$key] = $value;
            }
        }
        foreach ([$this->dir . '/.env.local', $this->dir . '/var/mysql_credentials.txt'] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir . '/var');
        @rmdir($this->dir);
    }

    #[Test]
    public function sessionFormDataWinsOverEverythingElse(): void
    {
        $_ENV['DATABASE_URL'] = 'mysql://u:p@db.example:3307/app';
        $session = ['type' => 'mysql', 'host' => 'kept', 'name' => 'n'];

        $result = $this->resolver->resolve($session, true);

        self::assertSame($session, $result['data']);
        self::assertNull($result['notice']);
    }

    #[Test]
    public function resolvedDatabaseUrlIsParsed(): void
    {
        $_ENV['DATABASE_URL'] = 'postgresql://us%40er:pa%3Ass@pg.example:6543/mydb?serverVersion=16';

        $result = $this->resolver->resolve(null, false);

        self::assertSame([
            'type' => 'postgresql',
            'host' => 'pg.example',
            'port' => 6543,
            'name' => 'mydb',
            'user' => 'us@er',
            'password' => 'pa:ss',
            'serverVersion' => '16',
            'unixSocket' => null,
        ], $result['data']);
        self::assertSame('setup.database.config_loaded', $result['notice']);
    }

    #[Test]
    public function databaseUrlWithoutHostFallsThroughToEnvLocal(): void
    {
        $_ENV['DATABASE_URL'] = 'sqlite:///%kernel.project_dir%/var/data.db';
        file_put_contents($this->dir . '/.env.local', "DB_TYPE=mysql\nDB_HOST=fromfile\nDB_PORT=3310\nDB_NAME=x\nDB_USER=y\nDB_PASS=z\n");

        $result = $this->resolver->resolve(null, false);

        self::assertSame('fromfile', $result['data']['host']);
        self::assertSame(3310, $result['data']['port']);
        self::assertSame('z', $result['data']['password']);
        self::assertSame('setup.database.config_loaded', $result['notice']);
    }

    #[Test]
    public function dockerFillsEmptyPasswordAndSocketFromEnvLocal(): void
    {
        file_put_contents($this->dir . '/.env.local', "DB_TYPE=mysql\nDB_HOST=localhost\n");
        file_put_contents($this->dir . '/var/mysql_credentials.txt', "password: generated\n");

        $docker = $this->resolver->resolve(null, true)['data'];
        $plain = $this->resolver->resolve(null, false)['data'];

        self::assertSame('generated', $docker['password']);
        self::assertSame(SetupDatabaseDefaultsResolver::DOCKER_SOCKET, $docker['unixSocket']);
        self::assertSame('', $plain['password']);
        self::assertNull($plain['unixSocket']);
    }

    #[Test]
    public function dockerDefaultsWhenNothingElseIsConfigured(): void
    {
        $result = $this->resolver->resolve(null, true);

        self::assertSame('isms', $result['data']['name']);
        self::assertSame('isms', $result['data']['password']);
        self::assertSame(SetupDatabaseDefaultsResolver::DOCKER_SOCKET, $result['data']['unixSocket']);
        self::assertSame('setup.database.docker_detected', $result['notice']);
    }

    #[Test]
    public function nothingConfiguredGivesEmptyFormWithoutNotice(): void
    {
        self::assertSame(['data' => [], 'notice' => null], $this->resolver->resolve(null, false));
    }
}
