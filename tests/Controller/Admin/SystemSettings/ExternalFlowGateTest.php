<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\SystemSettings;

use App\Entity\Tenant;
use App\Entity\User;
use App\Mcp\McpSettings;
use App\Service\Location\OnlineGeocoder;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;

/**
 * S47 (F-02, F-11): switching on the assistant connection (MCP) or online geocoding sends
 * organisation data to somebody outside it — like the external AI endpoint that is the decision
 * of the assigned DPO or the super admin, never of an org admin alone. Narrowing stays free.
 */
final class ExternalFlowGateTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $id = uniqid('efg_', true);
        $this->tenant = (new Tenant())->setName('Flow ' . $id)->setCode('efg_' . str_replace('.', '', $id));
        $this->em->persist($this->tenant);
        $this->em->flush();
    }

    #[Test]
    public function anOrgAdminAloneCannotSwitchOnMcpWriteOrOauth(): void
    {
        $this->client->loginUser($this->user(['ROLE_ADMIN']));
        $this->postMcp(['mcp_enabled' => '1', 'mcp_write' => '1', 'mcp_oauth' => '1']);

        $mcp = static::getContainer()->get(McpSettings::class);
        self::assertFalse($mcp->isEnabled($this->freshTenant()), 'nothing saved');
        self::assertFalse($mcp->isWriteEnabled($this->freshTenant()));
    }

    #[Test]
    public function theAssignedDpoSwitchesItOnAndWriteStaysOffUnlessAsked(): void
    {
        $this->client->loginUser($this->user(['ROLE_ADMIN', 'ROLE_DPO']));
        $this->postMcp(['mcp_enabled' => '1']);

        $mcp = static::getContainer()->get(McpSettings::class);
        self::assertTrue($mcp->isEnabled($this->freshTenant()));
        self::assertFalse($mcp->isWriteEnabled($this->freshTenant()), 'writing is opt-in');
    }

    #[Test]
    public function anOrgAdminMayNarrowWhatTheDpoSwitchedOn(): void
    {
        $mcp = static::getContainer()->get(McpSettings::class);
        $admin = $this->user(['ROLE_ADMIN']);
        $mcp->save($this->tenant, true, true, false);
        $this->client->loginUser($admin);
        $this->postMcp(['mcp_enabled' => '1']); // write switched off, still enabled

        self::assertTrue($mcp->isEnabled($this->freshTenant()));
        self::assertFalse($mcp->isWriteEnabled($this->freshTenant()));
    }

    #[Test]
    public function anOrgAdminAloneCannotSwitchOnOnlineGeocoding(): void
    {
        $this->client->loginUser($this->user(['ROLE_ADMIN']));
        $this->postGeocoding(['online_geocoding' => '1']);

        self::assertFalse(OnlineGeocoder::settings($this->freshTenant())['enabled']);
    }

    /** The app clears the entity manager after a request: read the stored organisation again. */
    private function freshTenant(): Tenant
    {
        $em = static::getContainer()->get(EntityManagerInterface::class);
        $em->clear();
        $tenant = $em->find(Tenant::class, $this->tenant->getId());
        self::assertInstanceOf(Tenant::class, $tenant);

        return $tenant;
    }

    /** @param list<string> $roles */
    private function user(array $roles): User
    {
        $user = (new User())->setEmail(uniqid('efg', true) . '@example.test')->setFirstName('Ela')->setLastName('Flow')
            ->setRoles($roles)->setPassword('hashed')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    /** @param array<string, string> $fields */
    private function postMcp(array $fields): void
    {
        $this->client->request('POST', static::getContainer()->get('router')->generate('admin_settings_ai_mcp'), $fields + ['_token' => $this->token('admin_settings_ai_mcp')]);
    }

    /** @param array<string, string> $fields */
    private function postGeocoding(array $fields): void
    {
        $this->client->request('POST', static::getContainer()->get('router')->generate('admin_settings_location_map'), $fields + ['_token' => $this->token('admin_settings_location_map')]);
    }

    private function token(string $id): string
    {
        $this->client->request('GET', '/');
        $session = $this->client->getRequest()->getSession();
        $token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/' . $id, $token);
        $session->save();

        return $token;
    }
}
