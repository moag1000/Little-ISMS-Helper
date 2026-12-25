<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The delta export compares against a chosen base, preset to ISO 27001 (the help text's example) — not to the
 * first active framework in alphabetical order, which made NIS2 run against the GDPR.
 */
final class DeltaBaselineChoiceTest extends WebTestCase
{
    #[Test]
    public function isoTwentySevenThousandOneIsPresetAndTheBaseCanBeChosen(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('dbc', true));
        $tenant = (new Tenant())->setName('DBC ' . $uid)->setCode('dbc_' . $uid);
        $em->persist($tenant);
        $frameworks = [];
        $created = [];
        foreach ([['AAA' . $uid, 'Aaa Gdpr'], ['ISO27001', 'ISO 27001'], ['ZZZ' . $uid, 'Zzz Target']] as [$code, $name]) {
            $existing = $em->getRepository(ComplianceFramework::class)->findOneBy(['code' => $code]);
            if ($existing === null) {
                $created[] = $code;
            }
            $frameworks[$code] = $existing ?? (new ComplianceFramework())->setCode($code)->setName($name)->setVersion('1.0')
                ->setApplicableIndustry('all')->setRegulatoryBody('Body')->setMandatory(false)->setActive(true);
            $frameworks[$code]->setActive(true);
            $em->persist($frameworks[$code]);
        }
        $user = (new User())->setEmail('dbc_' . $uid . '@example.com')->setFirstName('D')->setLastName('C')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
        $em->persist($user);
        $em->flush();

        try {
            // The navigation list of active frameworks is cached for minutes; this test changes it.
            static::getContainer()->get('cache.app')->clear();
            $client->loginUser($user);
            $page = $client->request('GET', '/de/compliance/framework/' . $frameworks['ZZZ' . $uid]->getId());
            self::assertResponseIsSuccessful();
            $selected = $page->filter('select[name="baseline"] option[selected]');
            self::assertCount(1, $selected);
            self::assertSame('ISO27001', $selected->attr('value'));
            self::assertGreaterThan(1, $page->filter('select[name="baseline"] option')->count(), 'the base can be chosen');
        } finally {
            // Do not leave the navigation list cached with this test's frameworks for later tests.
            static::getContainer()->get('cache.app')->clear();
            $conn = $em->getConnection();
            $conn->delete('users', ['id' => $user->getId()]);
            $conn->delete('tenant', ['id' => $tenant->getId()]);
            foreach ($created as $code) {
                $conn->delete('compliance_framework', ['id' => $frameworks[$code]->getId()]);
            }
        }
    }

    #[Test]
    public function withoutIsoTheFurthestImplementedFrameworkIsPreset(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('dbf', true));
        $tenant = (new Tenant())->setName('DBF ' . $uid)->setCode('dbf_' . $uid);
        $em->persist($tenant);
        // An ISO 27001 of the database must not decide this case.
        $iso = $em->getRepository(ComplianceFramework::class)->findOneBy(['code' => 'ISO27001']);
        $isoWasActive = $iso?->isActive();
        $iso?->setActive(false);
        $codes = ['AAA' . $uid, 'BBB' . $uid, 'ZZZ' . $uid];
        $frameworks = [];
        foreach ($codes as $code) {
            $frameworks[$code] = (new ComplianceFramework())->setCode($code)->setName('Fw ' . $code)->setVersion('1.0')
                ->setApplicableIndustry('all')->setRegulatoryBody('Body')->setMandatory(false)->setActive(true);
            $em->persist($frameworks[$code]);
        }
        $em->flush();
        $requirements = [];
        foreach (['AAA' . $uid, 'BBB' . $uid] as $code) {
            $requirements[$code] = (new ComplianceRequirement())->setFramework($frameworks[$code])->setRequirementId('R-' . $code)
                ->setTitle('Req')->setDescription('d')->setCategory('test')->setPriority('medium')->setRequirementType('core');
            $em->persist($requirements[$code]);
        }
        $user = (new User())->setEmail('dbf_' . $uid . '@example.com')->setFirstName('D')->setLastName('F')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
        $em->persist($user);
        // Only BBB is implemented: the alphabetical first (AAA) must not be the preset.
        $em->persist((new ComplianceRequirementFulfillment())->setTenant($tenant)->setRequirement($requirements['BBB' . $uid])
            ->setApplicable(true)->setFulfillmentPercentage(100));
        $em->flush();

        try {
            // The navigation list of active frameworks is cached for minutes; this test changes it.
            static::getContainer()->get('cache.app')->clear();
            $client->loginUser($user);
            $page = $client->request('GET', '/de/compliance/framework/' . $frameworks['ZZZ' . $uid]->getId());
            self::assertResponseIsSuccessful();
            self::assertSame('BBB' . $uid, $page->filter('select[name="baseline"] option[selected]')->attr('value'));
        } finally {
            // Do not leave the navigation list cached with this test's frameworks for later tests.
            static::getContainer()->get('cache.app')->clear();
            $conn = $em->getConnection();
            $conn->executeStatement('DELETE FROM compliance_requirement_fulfillment WHERE tenant_id = ?', [$tenant->getId()]);
            foreach (['AAA' . $uid, 'BBB' . $uid] as $code) {
                $conn->delete('compliance_requirement', ['id' => $requirements[$code]->getId()]);
            }
            $conn->delete('users', ['id' => $user->getId()]);
            $conn->delete('tenant', ['id' => $tenant->getId()]);
            foreach ($codes as $code) {
                $conn->delete('compliance_framework', ['id' => $frameworks[$code]->getId()]);
            }
            if ($iso !== null) {
                $conn->update('compliance_framework', ['active' => $isoWasActive ? 1 : 0], ['id' => $iso->getId()]);
            }
        }
    }
}
