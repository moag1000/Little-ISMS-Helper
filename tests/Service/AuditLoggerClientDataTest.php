<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\AuditLog;
use App\Entity\Tenant;
use App\Service\AuditLogger;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * IP address and user agent stay in full by default; an organisation can opt in to a shortened IP and no user agent
 * for new entries (Tenant::settings['audit']['minimize_client_data']).
 */
#[AllowMockObjectsWithoutExpectations]
final class AuditLoggerClientDataTest extends TestCase
{
    /** @var list<AuditLog> */
    private array $persisted = [];

    private function write(Tenant $tenant, string $ip): AuditLog
    {
        $this->persisted = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('isOpen')->willReturn(true);
        $em->method('persist')->willReturnCallback(function (object $o): void {
            if ($o instanceof AuditLog) {
                $this->persisted[] = $o;
            }
        });
        $context = $this->createMock(TenantContext::class);
        $context->method('getCurrentTenant')->willReturn($tenant);

        $request = Request::create('/x', 'GET', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => 'Mozilla/5.0 Test']);
        $stack = new RequestStack();
        $stack->push($request);

        $logger = new AuditLogger($em, $stack, $this->createMock(Security::class), null, $context);
        $logger->logCustom('x.test', 'Asset', null, null, null, 'x', 'system');

        self::assertCount(1, $this->persisted);

        return $this->persisted[0];
    }

    #[Test]
    public function defaultKeepsIpAndUserAgentInFull(): void
    {
        $entry = $this->write(new Tenant(), '203.0.113.77');

        self::assertSame('203.0.113.77', $entry->getIpAddress());
        self::assertSame('Mozilla/5.0 Test', $entry->getUserAgent());
    }

    #[Test]
    #[DataProvider('shortened')]
    public function optInShortensIpAndDropsUserAgent(string $ip, string $expected): void
    {
        $tenant = (new Tenant())->setAuditMinimizeClientData(true);
        $entry = $this->write($tenant, $ip);

        self::assertSame($expected, $entry->getIpAddress());
        self::assertNull($entry->getUserAgent());
    }

    /** @return iterable<string, array{string, string}> */
    public static function shortened(): iterable
    {
        yield 'ipv4' => ['203.0.113.77', '203.0.113.0'];
        yield 'ipv6' => ['2001:db8:1234:5678::1', '2001:db8:1234::'];
    }

    #[Test]
    public function switchingBackRestoresFullCapture(): void
    {
        $tenant = (new Tenant())->setAuditMinimizeClientData(true)->setAuditMinimizeClientData(false);

        self::assertSame('203.0.113.77', $this->write($tenant, '203.0.113.77')->getIpAddress());
    }
}
