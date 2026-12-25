<?php

declare(strict_types=1);

namespace App\Tests\AlvaHint\Rule\Global;

use App\AlvaHint\Rule\Global\VvtExportOverdueRule;
use App\Entity\AuditLog;
use App\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-01: an export counts for the organisation the audit row was written for — also when a job or the console
 * ('system') ran it or the person's e-mail changed since; the old join over the actor's e-mail lost such rows.
 */
final class VvtExportCountsByOrganisationTest extends KernelTestCase
{
    #[Test]
    public function anExportBySystemCountsForItsOrganisation(): void
    {
        self::bootKernel();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $tenant = (new Tenant())->setName('Vvt')->setCode('vvt-' . bin2hex(random_bytes(4)));
        $other = (new Tenant())->setName('VvtOther')->setCode('vvto-' . bin2hex(random_bytes(4)));
        $em->persist($tenant);
        $em->persist($other);
        $log = (new AuditLog())->setTenant($tenant)->setEntityType('VVT-BfDI')->setAction('export')->setUserName('system');
        $em->persist($log);
        $em->flush();

        try {
            $rule = static::getContainer()->get(VvtExportOverdueRule::class);
            $find = new \ReflectionMethod($rule, 'findLastExportDate');
            self::assertNotNull($find->invoke($rule, $tenant), 'the row of the organisation counts');
            self::assertNull($find->invoke($rule, $other), 'another organisation sees none');
        } finally {
            $em->getConnection()->executeStatement('DELETE FROM audit_log WHERE tenant_id IN (?, ?)', [$tenant->getId(), $other->getId()]);
            $em->getConnection()->executeStatement('DELETE FROM tenant WHERE id IN (?, ?)', [$tenant->getId(), $other->getId()]);
        }
    }
}
