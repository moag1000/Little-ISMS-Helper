<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\MfaToken;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\SystemSettingsRepository;
use App\Service\MfaPolicyImpactService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "MFA-Pflicht je Rolle" can be set where the page says it is: the roles are chosen on the security
 * settings page and land in the one key MfaEnrollmentEnforcerSubscriber reads.
 */
final class MfaRequiredRolesSettingTest extends WebTestCase
{
    #[Test]
    public function aSuperAdminChoosesTheRolesAndTheEnforcerKeyHoldsThem(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = str_replace('.', '', uniqid('mfa', true));
        $tenant = (new Tenant())->setName('MFA ' . $uid)->setCode('mfa_' . $uid);
        $em->persist($tenant);
        $user = (new User())->setEmail('mfa_' . $uid . '@example.com')->setFirstName('M')->setLastName('F')
            ->setRoles(['ROLE_SUPER_ADMIN'])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
        $em->persist($user);
        $em->flush();
        $repo = static::getContainer()->get(SystemSettingsRepository::class);
        $before = $repo->getSetting('security', 'mfa_required_roles', null);

        try {
            $client->loginUser($user);
            $page = $client->request('GET', '/de/admin/settings/security');
            self::assertResponseIsSuccessful();
            $form = $page->filter('form[name="security_settings"]')->form();
            $field = $form['security_settings[mfa_required_roles]'];
            foreach ($field as $box) {
                $box->untick();
            }
            foreach ($field as $box) {
                if (in_array($box->availableOptionValues()[0], ['ROLE_ISB', 'ROLE_TOP_MGMT'], true)) {
                    $box->tick();
                }
            }
            $client->submit($form);
            self::assertResponseRedirects();

            $stored = static::getContainer()->get(SystemSettingsRepository::class)->getSetting('security', 'mfa_required_roles', []);
            $roles = is_array($stored) ? $stored : json_decode((string) $stored, true);
            sort($roles);
            self::assertSame(['ROLE_ISB', 'ROLE_TOP_MGMT'], $roles);
        } finally {
            // Leave the table as found: an enforced role list would send every later test's admin to the enrolment page.
            if ($before === null) {
                $em->getConnection()->delete('system_settings', ['category' => 'security', 'setting_key' => 'mfa_required_roles']);
            } else {
                $repo->setSetting('security', 'mfa_required_roles', $before, false, null, null);
            }
            $conn = $em->getConnection();
            $conn->delete('users', ['id' => $user->getId()]);
            $conn->delete('tenant', ['id' => $tenant->getId()]);
        }
    }

    #[Test]
    public function thePageShowsWhomTheRequirementHitsBeforeItIsSaved(): void
    {
        $client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $impact = static::getContainer()->get(MfaPolicyImpactService::class);
        $uid = str_replace('.', '', uniqid('mfi', true));
        $tenant = (new Tenant())->setName('MFI ' . $uid)->setCode('mfi_' . $uid);
        $em->persist($tenant);
        $make = static function (string $tag, string $role) use ($em, $tenant, $uid): User {
            $user = (new User())->setEmail($tag . '_' . $uid . '@example.com')->setFirstName('M')->setLastName('I')
                ->setRoles([$role])->setPassword('hashed_password')->setTenant($tenant)->setAuthProvider('local')->setIsActive(true);
            $em->persist($user);

            return $user;
        };
        $admin = $make('adm', 'ROLE_SUPER_ADMIN');
        $em->flush();
        $before = $impact->withoutSecondFactor(['ROLE_ISB', 'ROLE_ADMIN']);
        $bare = $make('bare', 'ROLE_ISB');
        $enrolled = $make('enr', 'ROLE_ISB');
        $em->persist((new MfaToken())->setUser($enrolled)->setTokenType('totp')->setIsActive(true));
        $em->flush();

        try {
            // An ISB without a second factor counts, one with an active factor does not.
            $after = $impact->withoutSecondFactor(['ROLE_ISB', 'ROLE_ADMIN']);
            self::assertSame($before['ROLE_ISB'] + 1, $after['ROLE_ISB']);
            self::assertSame($before['ROLE_ADMIN'], $after['ROLE_ADMIN'], 'the hierarchy runs downwards: an ISB is no administrator');

            $client->loginUser($admin);
            $page = $client->request('GET', '/de/admin/settings/security');
            self::assertResponseIsSuccessful();
            $text = $page->filter('form[name="security_settings"]')->text();
            self::assertStringContainsString($after['ROLE_ISB'] . ' aktive Konten ohne zweiten Faktor', $text);
            self::assertStringContainsString('gilt sofort nach dem Speichern', $text);
            self::assertStringContainsString('Sie haben selbst noch keinen zweiten Faktor eingerichtet', $page->text(), 'the viewer without a factor is warned about their own account');
        } finally {
            $conn = $em->getConnection();
            $conn->executeStatement('DELETE FROM mfa_tokens WHERE user_id = ?', [$enrolled->getId()]);
            foreach ([$admin, $bare, $enrolled] as $user) {
                $conn->delete('users', ['id' => $user->getId()]);
            }
            $conn->delete('tenant', ['id' => $tenant->getId()]);
        }
    }
}
