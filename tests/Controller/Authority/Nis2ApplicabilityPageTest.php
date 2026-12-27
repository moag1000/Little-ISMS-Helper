<?php

declare(strict_types=1);

namespace App\Tests\Controller\Authority;

use App\Entity\Authority\Nis2RegistrationProfile;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The applicability check on the real pages (BSIG § 28): the registration page names the missing
 * data, then the proposal that differs from the set category; the form saves the entity type and
 * the sector follows from it.
 */
final class Nis2ApplicabilityPageTest extends WebTestCase
{
    #[Test]
    public function indexNamesMissingDataThenTheDifferingProposal(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('n2a', true));
        $tenant = (new Tenant())->setName('N2A ' . $uid)->setCode('n2a_' . $uid);
        $em->persist($tenant);
        $user = (new User())->setEmail('n2a_' . $uid . '@example.com')->setFirstName('N')->setLastName('A')
            ->setRoles(['ROLE_MANAGER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $em->persist($user);
        $profile = Nis2RegistrationProfile::forTenant($tenant);
        $profile->setOrganizationLegalName('N2A GmbH')->setNis2EntityType('a1_6_1_4')->setAffectedHeadcount(30);
        $em->persist($profile);
        $em->flush();

        $client->loginUser($user);

        // 30 staff, money unknown: not decidable, the page says what is missing instead of "not regulated".
        $client->request('GET', '/en/authority/nis2-registration');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Applicability open');
        $this->assertSelectorTextContains('body', 'annual turnover');

        // 300 staff: essential under § 28 (1) no. 4; the profile still holds the default "important".
        $profile->setAffectedHeadcount(300)->setNis2EntityCategory('important');
        $em->flush();
        $client->request('GET', '/en/authority/nis2-registration');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('body', 'Set classification differs from the proposal');
        $this->assertSelectorTextContains('body', '§ 28 (1) Nr. 4 BSIG');

        // The edit form renders with the proposal in the help text and the grouped entity types.
        $crawler = $client->request('GET', '/en/authority/nis2-registration/edit');
        $this->assertResponseIsSuccessful();
        $this->assertCount(3, $crawler->filter('optgroup'), 'Annex 1, Annex 2 and "none"');
        $this->assertSelectorTextContains('body', '§ 28 (1) Nr. 4 BSIG');
    }

    #[Test]
    public function theEntityTypeFixesTheSector(): void
    {
        $profile = new Nis2RegistrationProfile();
        $profile->setNis2EntityType('a1_1_1_2');
        self::assertSame('energy', $profile->getNis2Sector());

        $profile->setNis2EntityType('none');
        self::assertSame('other', $profile->getNis2Sector());
    }
}
