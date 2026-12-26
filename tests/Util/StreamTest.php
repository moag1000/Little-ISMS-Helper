<?php

declare(strict_types=1);

namespace App\Tests\Util;

use App\Exception\Io\IoException;
use App\Util\Stream;
use PHPUnit\Framework\TestCase;

final class StreamTest extends TestCase
{
    public function testOpensAWritableTempStream(): void
    {
        $handle = Stream::open('php://temp', 'r+');
        fwrite($handle, 'x');
        rewind($handle);
        self::assertSame('x', stream_get_contents($handle));
        fclose($handle);
    }

    public function testAnUnopenableTargetFailsLoudlyInsteadOfReturningFalse(): void
    {
        $this->expectException(IoException::class);
        Stream::open('/nonexistent-dir-for-test/file', 'r');
    }

    public function testReadReturnsTheContentAndFailsLoudlyWhenMissing(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'stream_read_');
        file_put_contents($path, 'abc');
        self::assertSame('abc', Stream::read($path));
        unlink($path);

        $this->expectException(IoException::class);
        Stream::read($path);
    }
}
