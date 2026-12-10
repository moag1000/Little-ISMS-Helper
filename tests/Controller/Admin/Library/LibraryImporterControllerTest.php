<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin\Library;

use App\Tests\Support\EnsureUser;
use App\Entity\ComplianceFramework;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Smoke tests for LibraryImporterController.
 *
 * Tests: index GET returns 200, import POST redirects/renders,
 * export endpoints return appropriate response codes.
 * Admin access required.
 */
final class LibraryImporterControllerTest extends WebTestCase
{
    #[Test]
    public function indexRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('GET', '/de/admin/library');

        // Without auth → redirect to login
        self::assertResponseRedirects();
    }

    #[Test]
    public function indexIsAccessibleAsAdmin(): void
    {
        $client = static::createClient();

        // Get admin user from the database
        $adminUser = EnsureUser::with(static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class), ['ROLE_ADMIN']);

        $client->loginUser($adminUser);
        $client->request('GET', '/de/admin/library');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Library');
    }

    #[Test]
    public function importPostRequiresAuthentication(): void
    {
        $client = static::createClient();
        $client->request('POST', '/de/admin/library/import');

        self::assertResponseRedirects();
    }

    #[Test]
    public function importPostWithBsiTypeCallsImporter(): void
    {
        $client = static::createClient();

        // Library import is `W global` per Role-Scope spec §3.1 (ROLE_SUPER_ADMIN via
        // TenantScopedAdminVoter::ADMIN_GLOBAL_OP since Phase 4b): the test brings its own super admin.
        $superUser = EnsureUser::with(static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class), ['ROLE_SUPER_ADMIN']);

        $client->loginUser($superUser);
        $client->request('GET', '/de/admin/library');
        $session = $client->getRequest()->getSession();
        $token = bin2hex(random_bytes(16));
        $session->set('_csrf/admin_library_import_bsi', $token);
        $session->save();
        $client->request('POST', '/de/admin/library/import?type=bsi', ['_token' => $token]);

        // Import may succeed or show partial result — both are 200
        self::assertTrue(
            $client->getResponse()->isSuccessful() || $client->getResponse()->isRedirection(),
            sprintf('Expected 2xx or 3xx, got %d', $client->getResponse()->getStatusCode()),
        );
    }

    #[Test]
    public function exportYamlReturns404ForUnknownFramework(): void
    {
        $client = static::createClient();

        $adminUser = EnsureUser::with(static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class), ['ROLE_ADMIN']);

        $client->loginUser($adminUser);
        $client->request('GET', '/de/admin/library/export/999999/yaml');

        self::assertResponseStatusCodeSame(404);
    }

    #[Test]
    public function exportCsvReturns404ForUnknownFramework(): void
    {
        $client = static::createClient();

        $adminUser = EnsureUser::with(static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class), ['ROLE_ADMIN']);

        $client->loginUser($adminUser);
        $client->request('GET', '/de/admin/library/export/999999/csv');

        self::assertResponseStatusCodeSame(404);
    }
}
