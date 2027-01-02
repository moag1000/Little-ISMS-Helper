<?php

declare(strict_types=1);

namespace App\Tests\Service\Setup;

use App\Service\Setup\DatabaseProvisioner;
use App\Service\Setup\InstallationDefaults;
use App\Service\Setup\SetupFreshSchemaJob;
use App\Service\Setup\SetupJobStatusService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadataFactory;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The schema-create background job. DatabaseProvisioner is final and the success path needs
 * a live database (covered by the fresh-install CI job), so the failure path is pinned here:
 * the job reports it in the status file and does not throw.
 */
#[AllowMockObjectsWithoutExpectations]
final class SetupFreshSchemaJobTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/fsj_' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach ([$this->dir . '/var/cache/setup_jobs', $this->dir . '/var/cache', $this->dir . '/var', $this->dir] as $d) {
            foreach (glob($d . '/*.json') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($d);
        }
    }

    #[Test]
    public function failedSchemaInstallIsReportedInTheStatusAndNotThrown(): void
    {
        $metadataFactory = $this->createMock(ClassMetadataFactory::class);
        $metadataFactory->method('getAllMetadata')->willReturn([]);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getMetadataFactory')->willReturn($metadataFactory);

        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($this->dir);
        $status = new SetupJobStatusService($kernel);
        $status->start(SetupFreshSchemaJob::JOB);

        $job = new SetupFreshSchemaJob(
            new DatabaseProvisioner($em, $this->dir, new InstallationDefaults($this->createStub(Connection::class), $this->dir)),
            $status,
            $this->createStub(TranslatorInterface::class),
            new NullLogger(),
        );

        $job->run();

        $state = $status->read(SetupFreshSchemaJob::JOB);
        self::assertSame('failed', $state['status']);
        self::assertStringContainsString('No entity metadata', (string) $state['message']);
        self::assertArrayNotHasKey('setup_schema_created', $state['payload'] ?? []);
    }
}
