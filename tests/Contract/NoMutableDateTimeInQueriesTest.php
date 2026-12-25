<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Doctrine infers the mutable `datetime` type for a `\DateTime` query parameter, and DBAL 4.6
 * deprecates that type (every request logs it). Repositories and list queries bind
 * `\DateTimeImmutable` only; the columns are `*_immutable` anyway.
 */
final class NoMutableDateTimeInQueriesTest extends TestCase
{
    #[Test]
    public function repositoriesNeverCreateAMutableDateTime(): void
    {
        $offenders = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../src/Repository')->name('*.php') as $file) {
            if (preg_match('/new \\\\?DateTime\(|\\\\DateTime::|[^\w\\\\]DateTime::create/', $file->getContents()) === 1) {
                $offenders[] = $file->getFilename();
            }
        }

        self::assertSame([], $offenders, 'Use DateTimeImmutable in repositories (mutable DateTime is a deprecated DBAL query type).');
    }

    #[Test]
    public function queryParametersAreNotBoundAsMutableDateTime(): void
    {
        $offenders = [];
        foreach ((new Finder())->files()->in(__DIR__ . '/../../src')->name('*.php') as $file) {
            if (preg_match('/setParameter\([^;]*new \\\\?DateTime\(/', $file->getContents()) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        self::assertSame([], $offenders);
    }
}
