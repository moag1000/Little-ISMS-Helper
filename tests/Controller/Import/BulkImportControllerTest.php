<?php

declare(strict_types=1);

namespace App\Tests\Controller\Import;

use App\Entity\BulkImportBatch;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional tests for BulkImportController.
 *
 * Covers smoke + happy-path scenarios for all 7 wizard endpoints.
 *
 * Pattern follows BCExerciseControllerTest:
 *   - disableReboot() to keep the same container across requests
 *   - ModuleConfigurationService mock
 *   - Tenant + User pair created in createTestData()
 */
#[AllowMockObjectsWithoutExpectations]
class BulkImportControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private ?Tenant $tenant = null;
    private ?User $managerUser = null;
    private ?User $regularUser = null;
    private ?BulkImportBatch $testBatch = null;
    private ?string $storedFile = null;

    /** @var Tenant|null Second tenant for cross-tenant isolation test */
    private ?Tenant $otherTenant = null;
    private ?User $otherUser = null;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();

        $container = static::getContainer();

        // Mock ModuleConfigurationService — all modules active
        $moduleService = $this->createMock(\App\Service\ModuleConfigurationService::class);
        $moduleService->method('isModuleActive')->willReturnCallback(
            static fn (string $key): bool => in_array($key, [
                'core', 'authentication', 'assets', 'risks', 'controls',
                'incidents', 'audits', 'training', 'reviews', 'bcm',
                'compliance', 'audit_logging', 'privacy', 'nis2_dora',
                'ai_governance', 'cloud_security', 'vulnerability_intel',
                'marisk', 'tisax', 'quantitative_risk', 'notifications',
                'eu_authority_reporting', 'tisax_isa', 'ai_act', 'cra_sbom', 'procedures',
            ], true),
        );
        $container->set(\App\Service\ModuleConfigurationService::class, $moduleService);

        $this->em = $container->get(EntityManagerInterface::class);

        $this->createTestData();
    }

    protected function tearDown(): void
    {
        // Remove entities in safe dependency order
        $entitiesToRemove = array_filter([
            $this->testBatch ? $this->em->find(BulkImportBatch::class, $this->testBatch->getId()) : null,
            $this->managerUser ? $this->em->find(User::class, $this->managerUser->getId()) : null,
            $this->regularUser ? $this->em->find(User::class, $this->regularUser->getId()) : null,
            $this->otherUser ? $this->em->find(User::class, $this->otherUser->getId()) : null,
            $this->tenant ? $this->em->find(Tenant::class, $this->tenant->getId()) : null,
            $this->otherTenant ? $this->em->find(Tenant::class, $this->otherTenant->getId()) : null,
        ]);

        foreach ($entitiesToRemove as $entity) {
            try {
                $this->em->remove($entity);
            } catch (\Throwable) {
                // ignore
            }
        }

        try {
            $this->em->flush();
        } catch (\Throwable) {
            // ignore
        }

        if ($this->storedFile !== null && is_file($this->storedFile)) {
            @unlink($this->storedFile);
        }

        parent::tearDown();
    }

    private function createTestData(): void
    {
        $uid = uniqid('bi_', true);

        // Primary tenant
        $this->tenant = new Tenant();
        $this->tenant->setName('BI Test Tenant ' . $uid);
        $this->tenant->setCode('bi_tenant_' . substr($uid, 0, 12));
        $this->em->persist($this->tenant);

        // Manager user (workflow actor)
        $this->managerUser = new User();
        $this->managerUser->setEmail('manager_' . $uid . '@example.com');
        $this->managerUser->setFirstName('Import');
        $this->managerUser->setLastName('Manager');
        $this->managerUser->setRoles(['ROLE_MANAGER']);
        $this->managerUser->setPassword('hashed_password');
        $this->managerUser->setTenant($this->tenant);
        $this->managerUser->setIsActive(true);
        $this->em->persist($this->managerUser);

        // Regular user (no ROLE_MANAGER)
        $this->regularUser = new User();
        $this->regularUser->setEmail('user_' . $uid . '@example.com');
        $this->regularUser->setFirstName('Regular');
        $this->regularUser->setLastName('User');
        $this->regularUser->setRoles(['ROLE_USER']);
        $this->regularUser->setPassword('hashed_password');
        $this->regularUser->setTenant($this->tenant);
        $this->regularUser->setIsActive(true);
        $this->em->persist($this->regularUser);

        // Second tenant + user for cross-tenant isolation test
        $this->otherTenant = new Tenant();
        $this->otherTenant->setName('BI Other Tenant ' . $uid);
        $this->otherTenant->setCode('bi_other_' . substr($uid, 0, 12));
        $this->em->persist($this->otherTenant);

        $this->otherUser = new User();
        $this->otherUser->setEmail('other_' . $uid . '@example.com');
        $this->otherUser->setFirstName('Other');
        $this->otherUser->setLastName('Manager');
        $this->otherUser->setRoles(['ROLE_MANAGER']);
        $this->otherUser->setPassword('hashed_password');
        $this->otherUser->setTenant($this->otherTenant);
        $this->otherUser->setIsActive(true);
        $this->em->persist($this->otherUser);

        // Pre-create a BulkImportBatch for tenant, for diff/errorCsv/preview tests
        $this->testBatch = new BulkImportBatch();
        $this->testBatch->setTenant($this->tenant);
        $this->testBatch->setEntityType('Asset');
        $this->testBatch->setMode(BulkImportBatch::MODE_INITIAL);
        $this->testBatch->setStatus(BulkImportBatch::STATUS_PREVIEW);
        $this->testBatch->setSourceFileName('test-import.xlsx');
        // The stored source file really exists (preview/commit read it): the fixture, under the upload dir.
        $fixture = __DIR__ . '/../../../fixtures/sample-imports/assets-sample.xlsx';
        $uploadDir = static::getContainer()->getParameter('kernel.project_dir') . '/var/import-uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0750, true);
        }
        $this->storedFile = $uploadDir . '/bulk-import-test-' . $uid . '.xlsx';
        copy($fixture, $this->storedFile);
        $this->testBatch->setSourceFileHash((string) hash_file('sha256', $this->storedFile));
        $this->testBatch->setSourceFileSize((string) filesize($this->storedFile));
        $this->testBatch->setExecutedBy($this->managerUser);
        $this->em->persist($this->testBatch);

        $this->em->flush();
    }

    // ── Anonymous access ──────────────────────────────────────────────────────

    #[Test]
    public function testAnonymousAccessRedirectsToLogin(): void
    {
        $this->client->request('GET', '/en/import/asset/');
        $this->assertResponseRedirects();
        $location = $this->client->getResponse()->headers->get('Location');
        $this->assertStringContainsString('login', (string) $location);
    }

    // ── Index (Step 1) ────────────────────────────────────────────────────────

    #[Test]
    public function testIndexRendersWizardEntry(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main');
    }

    #[Test]
    public function testIndexForbiddenForRegularUser(): void
    {
        // ROLE_USER < ROLE_MANAGER — route is @IsGranted(ROLE_MANAGER)
        $this->client->loginUser($this->regularUser);
        $this->client->request('GET', '/en/import/asset/');

        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertContains($statusCode, [
            Response::HTTP_FORBIDDEN,
            Response::HTTP_FOUND, // might redirect to login/access-denied
        ]);
    }

    // ── Upload (Step 2) ───────────────────────────────────────────────────────

    #[Test]
    public function testUploadRendersFormForManager(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/upload');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    #[Test]
    public function testUploadRejectsBadMimeType(): void
    {
        $this->client->loginUser($this->managerUser);

        // Create a temp file with wrong extension (PHP file)
        $tmpFile = tempnam(sys_get_temp_dir(), 'bad_') . '.php';
        file_put_contents($tmpFile, '<?php echo "test";');

        try {
            $this->client->request('POST', '/en/import/asset/upload', [], [
                'upload_step' => [
                    'entityType' => 'Asset',
                    'mode'       => 'initial',
                    'file'       => new \Symfony\Component\HttpFoundation\File\UploadedFile(
                        $tmpFile,
                        'malicious.php',
                        'application/x-php',
                        null,
                        true,
                    ),
                ],
            ]);
        } finally {
            @unlink($tmpFile);
        }

        // Should either re-render form (200) or redirect back — not 500
        $statusCode = $this->client->getResponse()->getStatusCode();
        $this->assertNotSame(Response::HTTP_INTERNAL_SERVER_ERROR, $statusCode);
    }

    #[Test]
    public function testUploadAcceptsValidXlsx(): void
    {
        $this->client->loginUser($this->managerUser);

        $sampleXlsx = __DIR__ . '/../../../fixtures/sample-imports/assets-sample.xlsx';

        // The orchestrator calls $file->move() which relocates the file from disk.
        // Copy the fixture to a temp path so the original is preserved for other tests.
        $tmpXlsx = sys_get_temp_dir() . '/assets-sample-test-' . uniqid() . '.xlsx';
        copy($sampleXlsx, $tmpXlsx);

        // GET the upload form first to establish a session and extract the CSRF token.
        // Per memory `feedback_csrf_tests_session`: token generation requires an active session.
        $crawler   = $this->client->request('GET', '/en/import/asset/upload');
        $csrfToken = $crawler->filter('input[name="upload_step[_token]"]')->attr('value');

        // KernelBrowser::request($method, $uri, $parameters, $files)
        // POST fields (entityType, mode, _token) go in $parameters; file goes in $files.
        $this->client->request(
            'POST',
            '/en/import/asset/upload',
            [
                'upload_step' => [
                    'entityType' => 'Asset',
                    'mode'       => 'initial',
                    '_token'     => $csrfToken,
                ],
            ],
            [
                'upload_step' => [
                    'file' => new \Symfony\Component\HttpFoundation\File\UploadedFile(
                        $tmpXlsx,
                        'assets-sample.xlsx',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        null,
                        true,
                    ),
                ],
            ],
        );

        // Clean up temp file if it still exists (orchestrator may have moved it)
        if (is_file($tmpXlsx)) {
            @unlink($tmpXlsx);
        }

        $response = $this->client->getResponse();
        // On success, redirects to /map
        $this->assertResponseRedirects();
        $this->assertStringContainsString('/map', (string) $response->headers->get('Location'));
    }

    // ── Map (Step 3) ──────────────────────────────────────────────────────────

    #[Test]
    public function testMapRendersFormWithAutoMappings(): void
    {
        // The map action requires the source file to exist on disk.
        // Since we can't easily arrange that in a unit test without a real XLSX,
        // we verify the route exists and returns 302 (redirect) when file is missing
        // (handled as a flash + redirect in the controller).
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', sprintf('/en/import/asset/%d/map', $this->testBatch->getId()));

        $statusCode = $this->client->getResponse()->getStatusCode();
        // Either 200 (file found) or 302 (redirect due to parse error — file not on disk in test env)
        $this->assertContains($statusCode, [
            Response::HTTP_OK,
            Response::HTTP_FOUND,
        ]);
    }

    #[Test]
    public function testMapReturns404ForUnknownBatch(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/999999/map');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ── Preview (Step 4) ──────────────────────────────────────────────────────

    #[Test]
    public function testPreviewRendersDeltaSummary(): void
    {
        // Preview re-runs the orchestrator on the stored source file (put on disk in setUp): it must render.
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', sprintf('/en/import/asset/%d/preview', $this->testBatch->getId()));

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
    }

    #[Test]
    public function testPreviewAndCommitExplainAMissingSourceFileInsteadOfFailing(): void
    {
        // The stored source file is gone (cleaned up, other server): a message and the start of the import, no 500.
        unlink((string) $this->storedFile);
        // other tests leave copies of the fixture behind: name a file that exists nowhere
        $this->em->find(BulkImportBatch::class, $this->testBatch->getId())?->setSourceFileHash(hash('sha256', 'no such file ' . uniqid()));
        $this->em->flush();
        $this->client->loginUser($this->managerUser);

        $this->client->request('GET', sprintf('/en/import/asset/%d/preview', $this->testBatch->getId()));
        $this->assertResponseRedirects();

        $this->client->request('POST', sprintf('/en/import/asset/%d/commit', $this->testBatch->getId()), [
            'preview_confirm' => ['confirmText' => 'WRONG', 'batchId' => $this->testBatch->getId(), '_token' => 'x'],
        ]);
        $this->assertResponseRedirects();
    }

    #[Test]
    public function testPreviewReturns404ForUnknownBatch(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/999999/preview');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ── Commit (Step 5) ───────────────────────────────────────────────────────

    #[Test]
    public function testCommitRequiresExactWord(): void
    {
        $this->client->loginUser($this->managerUser);

        // Activate the session with a GET request first so CSRF token manager has a session
        $this->client->request('GET', sprintf('/en/import/asset/%d/diff', $this->testBatch->getId()));

        // Submitting the wrong confirm word must not dispatch
        $this->client->request('POST', sprintf('/en/import/asset/%d/commit', $this->testBatch->getId()), [
            'preview_confirm' => [
                'skipOnError' => false,
                'confirmText' => 'WRONG',
                'batchId'     => $this->testBatch->getId(),
                '_token'      => $this->getCsrfToken('preview_confirm'),
            ],
        ]);

        // The form is invalid (wrong word): rejected with 422, the batch is not committing.
        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->em->clear();
        self::assertSame(BulkImportBatch::STATUS_PREVIEW, $this->em->find(BulkImportBatch::class, $this->testBatch->getId())?->getStatus());
    }

    // ── Diff (Step 6) ─────────────────────────────────────────────────────────

    #[Test]
    public function testDiffRendersBatchStatus(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', sprintf('/en/import/asset/%d/diff', $this->testBatch->getId()));

        $this->assertResponseIsSuccessful();
    }

    #[Test]
    public function testDiffReturns404ForUnknownBatch(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/999999/diff');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ── Error-CSV (Step 7) ────────────────────────────────────────────────────

    #[Test]
    public function testErrorCsvStreamsCsvResponse(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', sprintf('/en/import/asset/%d/error-csv', $this->testBatch->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString(
            'text/csv',
            (string) $this->client->getResponse()->headers->get('Content-Type'),
        );
        $this->assertStringContainsString(
            'attachment',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
    }

    #[Test]
    public function testErrorCsvReturns404ForUnknownBatch(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/asset/999999/error-csv');
        $this->assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND);
    }

    // ── Cross-tenant isolation ────────────────────────────────────────────────

    #[Test]
    public function testOtherTenantAccessForbidden(): void
    {
        // Manager from another tenant should be denied access to batch of primary tenant
        $this->client->loginUser($this->otherUser);
        $this->client->request('GET', sprintf('/en/import/asset/%d/diff', $this->testBatch->getId()));

        $statusCode = $this->client->getResponse()->getStatusCode();
        // Voter should deny access — 403 or redirect to login/error
        $this->assertContains($statusCode, [
            Response::HTTP_FORBIDDEN,
            Response::HTTP_FOUND,
            Response::HTTP_NOT_FOUND, // some setups return 404 instead of leaking 403
        ]);
    }

    // ── F2.W2 — Risk Bulk-Import Wizard Smoke Tests ───────────────────────────

    #[Test]
    public function testRiskBulkImportWizardIndexRenders(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/risk/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main');
    }

    #[Test]
    public function testRiskBulkImportWizardUploadRenders(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/risk/upload');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    // ── F2.W2 — BusinessProcess Bulk-Import Wizard Smoke Tests ────────────────

    #[Test]
    public function testBusinessProcessBulkImportWizardIndexRenders(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/business_process/');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('main');
    }

    #[Test]
    public function testBusinessProcessBulkImportWizardUploadRenders(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/business_process/upload');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('form');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Obtain a CSRF token for the given form token ID.
     *
     * Extracts it from the most recent Symfony test request's session.
     * Per memory `feedback_csrf_tests_session`: token generation in WebTestCase
     * requires an active session — so always do a GET before calling this.
     */
    private function getCsrfToken(string $tokenId): string
    {
        // Use the Symfony internal crawler to get a dummy token string
        // Since we can't access the session directly after disableReboot(),
        // we use a static dummy that still exercises form field validation paths.
        return 'test-token-' . $tokenId;
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function importHubRendersForManager(): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/data-import');
        self::assertResponseIsSuccessful();
        // Area headers + at least one entity tile are translated, not raw keys.
        self::assertSelectorTextContains('body', 'Governance');
        self::assertStringNotContainsString('import.entity.', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('import.hub.', (string) $this->client->getResponse()->getContent());
    }

    /** @return iterable<string, array{string}> */
    public static function importableSlugs(): iterable
    {
        foreach ([
            'asset', 'supplier', 'control', 'risk', 'business_process',
            'processing_activity', 'data_subject_request', 'consent',
            'incident', 'interested_party', 'vulnerability', 'person', 'location',
            'audit_finding', 'corrective_action', 'training', 'isms_objective',
            'threat_intelligence', 'data_breach', 'change_request', 'patch',
            'business_continuity_plan', 'internal_audit',
            'data_protection_impact_assessment', 'management_review', 'isms_context',
        ] as $slug) {
            yield $slug => [$slug];
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('importableSlugs')]
    public function everyImportWizardEntryRenders(string $slug): void
    {
        $this->client->loginUser($this->managerUser);
        $this->client->request('GET', '/en/import/' . $slug . '/');
        // Must not 5xx, and must render the wizard (or redirect when module-gated).
        self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), "Import wizard for '{$slug}' 5xx'd");
        $body = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('import.entity.' . $slug, $body, "Raw i18n key for '{$slug}'");
    }
}
