<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ComplianceFramework;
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
            $client->loginUser($user);
            $page = $client->request('GET', '/de/compliance/framework/' . $frameworks['ZZZ' . $uid]->getId());
            self::assertResponseIsSuccessful();
            $selected = $page->filter('select[name="baseline"] option[selected]');
            self::assertCount(1, $selected);
            self::assertSame('ISO27001', $selected->attr('value'));
            self::assertGreaterThan(1, $page->filter('select[name="baseline"] option')->count(), 'the base can be chosen');
        } finally {
            $conn = $em->getConnection();
            $conn->delete('users', ['id' => $user->getId()]);
            $conn->delete('tenant', ['id' => $tenant->getId()]);
            foreach ($created as $code) {
                $conn->delete('compliance_framework', ['id' => $frameworks[$code]->getId()]);
            }
        }
    }
}
