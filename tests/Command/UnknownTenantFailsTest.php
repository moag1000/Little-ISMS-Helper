<?php

declare(strict_types=1);

namespace App\Tests\Command;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * A command told to work on one organisation that does not exist must fail: "exit 0, nothing to do" looked like
 * success in the cron log, and the scoped check without an organisation said "complete" over nothing.
 */
final class UnknownTenantFailsTest extends KernelTestCase
{
    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function commands(): iterable
    {
        yield 'refresh fulfilments' => ['app:compliance:refresh-fulfillments', ['--tenant' => '999999999']];
        yield 'planning seed' => ['app:planning:seed-defaults', ['--tenant' => '999999999']];
        yield 'planning convert' => ['app:planning:convert-sources', ['--tenant' => '999999999']];
        yield 'reuse snapshot' => ['app:reuse:capture-snapshot', ['--tenant' => '999999999']];
        yield 'soa validation without organisation' => ['app:soa:validate', []];
    }

    /** @param array<string, mixed> $input */
    #[Test]
    #[DataProvider('commands')]
    public function failsInsteadOfReportingSuccess(string $name, array $input): void
    {
        $application = new Application(self::bootKernel());
        $tester = new CommandTester($application->find($name));

        $tester->execute($input);

        self::assertSame(Command::FAILURE, $tester->getStatusCode(), $name . ': ' . $tester->getDisplay());
    }
}
