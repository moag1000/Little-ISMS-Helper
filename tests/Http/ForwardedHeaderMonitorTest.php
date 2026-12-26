<?php

declare(strict_types=1);

namespace App\Tests\Http;

use App\Http\ForwardedHeaderMonitor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\ItemInterface;

final class ForwardedHeaderMonitorTest extends TestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], -1);
    }

    #[Test]
    public function forwardedHeaderFromUntrustedPrivateSenderIsReportedWithItsAddress(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR);
        $monitor = new ForwardedHeaderMonitor(new ArrayAdapter());

        $monitor->observe($this->request('10.0.0.5', ['HTTP_X_FORWARDED_FOR' => '203.0.113.9']));

        self::assertSame(
            [['key' => 'monitoring.proxy_trust.private_sender', 'params' => ['%peer%' => '10.0.0.5']]],
            $monitor->issues(),
        );
    }

    #[Test]
    public function publicSenderIsReportedWithoutItsAddress(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR);
        $monitor = new ForwardedHeaderMonitor(new ArrayAdapter());

        $monitor->observe($this->request('198.51.100.7', ['HTTP_X_FORWARDED_PROTO' => 'https']));

        self::assertSame([['key' => 'monitoring.proxy_trust.public_sender', 'params' => []]], $monitor->issues());
        self::assertStringNotContainsString('198.51.100.7', serialize($monitor->issues()));
    }

    #[Test]
    public function nothingIsReportedForTrustedSenderOrRequestWithoutForwardedHeaders(): void
    {
        Request::setTrustedProxies(['127.0.0.1'], Request::HEADER_X_FORWARDED_FOR);
        $monitor = new ForwardedHeaderMonitor(new ArrayAdapter());

        $monitor->observe($this->request('127.0.0.1', ['HTTP_X_FORWARDED_FOR' => '203.0.113.9']));
        $monitor->observe($this->request('10.0.0.5', []));

        self::assertSame([], $monitor->issues());
    }

    #[Test]
    public function sameSenderIsWrittenOnceAndTheListIsBounded(): void
    {
        Request::setTrustedProxies([], -1);
        $cache = new ArrayAdapter();
        $monitor = new ForwardedHeaderMonitor($cache);

        foreach (range(1, 20) as $i) {
            $monitor->observe($this->request('10.0.0.' . $i, ['HTTP_X_FORWARDED_FOR' => '1.1.1.1']));
            $monitor->observe($this->request('10.0.0.' . $i, ['HTTP_X_FORWARDED_FOR' => '1.1.1.1']));
        }

        self::assertCount(5, $monitor->issues());
    }

    #[Test]
    public function noteFadesAfterAWeekSoAFixedSettingClearsItself(): void
    {
        Request::setTrustedProxies([], -1);
        $cache = new ArrayAdapter();
        $monitor = new ForwardedHeaderMonitor($cache);
        $monitor->observe($this->request('10.0.0.5', ['HTTP_X_FORWARDED_FOR' => '1.1.1.1']));

        $expiry = $cache->getItem('proxy_trust.untrusted_forwarded')->getMetadata()[ItemInterface::METADATA_EXPIRY];

        self::assertEqualsWithDelta(time() + 7 * 86400, $expiry, 5);
    }

    /** @param array<string, string> $headers */
    private function request(string $peer, array $headers): Request
    {
        return Request::create('http://isms.example.org/', 'GET', server: ['REMOTE_ADDR' => $peer] + $headers);
    }
}
