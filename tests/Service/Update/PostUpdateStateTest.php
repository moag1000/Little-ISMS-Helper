<?php

declare(strict_types=1);

namespace App\Tests\Service\Update;

use App\Service\Update\PostUpdateState;
use PHPUnit\Framework\TestCase;

final class PostUpdateStateTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/post-update-state-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var', 0775, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/var/post-update-state.json');
        @rmdir($this->dir . '/var');
        @rmdir($this->dir);
    }

    public function testReadWithoutFileIsNull(): void
    {
        self::assertNull((new PostUpdateState($this->dir))->read());
    }

    public function testReadRejectsUnknownStatus(): void
    {
        file_put_contents($this->dir . '/var/post-update-state.json', '{"fingerprint":"a","status":"weird"}');

        self::assertNull((new PostUpdateState($this->dir))->read());
    }

    public function testReadBuildsDeclaredShapeAndDropsBrokenSteps(): void
    {
        file_put_contents($this->dir . '/var/post-update-state.json', json_encode([
            'fingerprint' => 'abc',
            'status' => 'failed',
            'steps' => [['name' => 'x', 'status' => 'ok', 'message' => 'm'], ['name' => 'y', 'status' => 'bogus'], 'junk'],
        ]));

        $state = (new PostUpdateState($this->dir))->read();

        self::assertNotNull($state);
        self::assertSame('abc', $state['fingerprint']);
        self::assertSame('', $state['version']);
        self::assertNull($state['finished_at']);
        self::assertSame([['name' => 'x', 'status' => 'ok', 'message' => 'm']], $state['steps']);
    }
}
