<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\ComplianceWizardService;
use App\Service\ModuleConfigurationService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Tests for ComplianceWizardService
 *
 * Phase 7E: Compliance Wizards & Module-Aware KPIs
 */
class ComplianceWizardServiceTest extends KernelTestCase
{
    private ?ComplianceWizardService $wizardService = null;
    private ?ModuleConfigurationService $moduleService = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = static::getContainer();

        $this->wizardService = $container->get(ComplianceWizardService::class);
        $this->moduleService = $container->get(ModuleConfigurationService::class);
    }

    /**
     * Helper to skip tests that require database when DB is unavailable
     */
    private function requireDatabase(): void
    {
        try {
            // Test actual database connectivity with a simple query
            $container = static::getContainer();
            $em = $container->get('doctrine.orm.entity_manager');
            $em->getConnection()->executeQuery('SELECT 1');
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'Access denied') ||
                str_contains($e->getMessage(), 'Connection refused') ||
                str_contains($e->getMessage(), 'SQLSTATE')) {
                $this->markTestSkipped('Database not available: ' . $e->getMessage());
            }
            throw $e;
        }
    }

    #[Test]
    public function testGetAvailableWizardsReturnsArray(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();
        $this->assertIsArray($wizards);
    }

    #[Test]
    public function testAvailableWizardsHaveRequiredKeys(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if ($wizards === []) {
            $this->markTestSkipped('No wizards available — required modules may not be active in this environment');
        }

        foreach ($wizards as $key => $wizard) {
            $this->assertArrayHasKey('code', $wizard, "Wizard '$key' missing 'code'");
            $this->assertArrayHasKey('name', $wizard, "Wizard '$key' missing 'name'");
            $this->assertArrayHasKey('description', $wizard, "Wizard '$key' missing 'description'");
            $this->assertArrayHasKey('icon', $wizard, "Wizard '$key' missing 'icon'");
            $this->assertArrayHasKey('color', $wizard, "Wizard '$key' missing 'color'");
            $this->assertArrayHasKey('required_modules', $wizard, "Wizard '$key' missing 'required_modules'");
            $this->assertArrayHasKey('categories', $wizard, "Wizard '$key' missing 'categories'");
        }
    }

    #[Test]
    public function testIsWizardAvailableReturnsBool(): void
    {
        $this->requireDatabase();
        $result = $this->wizardService->isWizardAvailable('iso27001');
        $this->assertIsBool($result);

        $result = $this->wizardService->isWizardAvailable('nonexistent');
        $this->assertFalse($result);
    }

    #[Test]
    public function testGetWizardConfigReturnsNullForInvalidWizard(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('nonexistent');
        $this->assertNull($config);
    }

    #[Test]
    public function testGetWizardConfigReturnsArrayForValidWizard(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if ($wizards === []) {
            $this->markTestSkipped('No wizards available — required modules may not be active in this environment');
        }

        foreach (array_keys($wizards) as $wizardKey) {
            $config = $this->wizardService->getWizardConfig($wizardKey);
            $this->assertIsArray($config, "Config for '$wizardKey' should be array");
        }
    }

    #[Test]
    public function testWizardKeyIsDerivedFromTheWizardConfigCode(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if ($wizards === []) {
            $this->markTestSkipped('No wizards available — required modules may not be active in this environment');
        }

        // Every wizard is reachable from its own framework code (no hyphen/underscore munging).
        foreach ($wizards as $key => $config) {
            $this->assertSame($key, $this->wizardService->getWizardKeyForFrameworkCode($config['code']), "Wizard '$key'");
        }
        // Alias spellings of a wizard framework resolve as well.
        if (isset($wizards['iso22301'])) {
            $this->assertSame('iso22301', $this->wizardService->getWizardKeyForFrameworkCode('ISO22301'));
        }
        if (isset($wizards['nist_csf'])) {
            $this->assertSame('nist_csf', $this->wizardService->getWizardKeyForFrameworkCode('NIST-CSF'));
        }
        $this->assertNull($this->wizardService->getWizardKeyForFrameworkCode('BAIT'));
    }

    #[Test]
    public function testRecommendedModulesExistInModuleConfiguration(): void
    {
        $this->requireDatabase();
        $known = array_keys($this->moduleService->getAllModules());

        foreach ($this->wizardService->getAvailableWizards() as $key => $config) {
            foreach ($config['recommended_modules'] as $module) {
                $this->assertContains($module, $known, "Wizard '$key' recommends unknown module '$module'");
            }
        }
    }

    #[Test]
    public function testRunAssessmentReturnsSuccessArray(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available - required modules may not be active');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertTrue($result['success']);
    }

    #[Test]
    public function testRunAssessmentReturnsExpectedKeys(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $expectedKeys = [
            'success',
            'wizard',
            'framework',
            'framework_name',
            'overall_score',
            'status',
            'categories',
            'critical_gaps',
            'critical_gap_count',
            'active_modules',
            'missing_modules',
            'assessed_at',
        ];

        foreach ($expectedKeys as $key) {
            $this->assertArrayHasKey($key, $result, "Result missing key '$key'");
        }
    }

    #[Test]
    public function testRunAssessmentFailsForUnavailableWizard(): void
    {
        $this->requireDatabase();
        $result = $this->wizardService->runAssessment('nonexistent');

        $this->assertIsArray($result);
        $this->assertArrayHasKey('success', $result);
        $this->assertFalse($result['success']);
        $this->assertArrayHasKey('error', $result);
    }

    #[Test]
    public function testOverallScoreIsWithinRange(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $this->assertGreaterThanOrEqual(0, $result['overall_score']);
        $this->assertLessThanOrEqual(100, $result['overall_score']);
    }

    #[Test]
    public function testStatusIsValidValue(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $validStatuses = ['compliant', 'partial', 'in_progress', 'non_compliant'];
        $this->assertContains($result['status'], $validStatuses);
    }

    #[Test]
    public function testCategoriesHaveExpectedStructure(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $this->assertIsArray($result['categories']);

        foreach ($result['categories'] as $categoryKey => $category) {
            $this->assertArrayHasKey('name', $category, "Category '$categoryKey' missing 'name'");
            $this->assertArrayHasKey('score', $category, "Category '$categoryKey' missing 'score'");
            $this->assertArrayHasKey('gaps', $category, "Category '$categoryKey' missing 'gaps'");
            $this->assertIsArray($category['gaps']);
        }
    }

    #[Test]
    public function testAssessedAtIsDateTimeInterface(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $this->assertInstanceOf(\DateTimeInterface::class, $result['assessed_at']);
    }

    #[Test]
    public function testCriticalGapCountMatchesArray(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if (empty($wizards)) {
            $this->markTestSkipped('No wizards available');
        }

        $wizardKey = array_key_first($wizards);
        $result = $this->wizardService->runAssessment($wizardKey);

        $this->assertCount($result['critical_gap_count'], $result['critical_gaps']);
    }

    /**
     * Test all available wizards can run without errors
     */
    #[Test]
    public function testAllAvailableWizardsCanRun(): void
    {
        $this->requireDatabase();
        $wizards = $this->wizardService->getAvailableWizards();

        if ($wizards === []) {
            $this->markTestSkipped('No wizards available — required modules may not be active in this environment');
        }

        foreach (array_keys($wizards) as $wizardKey) {
            $result = $this->wizardService->runAssessment($wizardKey);

            $this->assertTrue(
                $result['success'],
                "Wizard '$wizardKey' failed: " . ($result['error'] ?? 'unknown error')
            );
        }
    }

    #[Test]
    public function testIso22301WizardIsAvailableWhenBcmModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('iso22301');

        // Wizard only registers when 'bcm' module is active. If inactive in
        // this env we skip — the smoke test still proves no fatal error.
        if ($config === null) {
            $this->markTestSkipped('iso22301 wizard requires the "bcm" module');
        }

        $this->assertSame('ISO-22301', $config['code']);
        $this->assertArrayHasKey('categories', $config);
        $this->assertGreaterThanOrEqual(
            7,
            count($config['categories']),
            'ISO 22301 should expose at least 7 clauses (4-10)'
        );
        foreach (['context', 'leadership', 'planning', 'support', 'operation', 'evaluation', 'improvement'] as $key) {
            $this->assertArrayHasKey(
                $key,
                $config['categories'],
                "ISO 22301 missing category '$key'"
            );
        }
    }

    #[Test]
    public function testConsentCoverageCheckReturnsZeroWhenNoConsents(): void
    {
        $this->requireDatabase();

        $reflect = new \ReflectionClass($this->wizardService);
        if (!$reflect->hasMethod('checkConsentCoverage')) {
            $this->fail('ComplianceWizardService::checkConsentCoverage() not implemented');
        }

        $method = $reflect->getMethod('checkConsentCoverage');
        $result = $method->invoke($this->wizardService, ['type' => 'consent_coverage'], null);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('score', $result);
        $this->assertArrayHasKey('details', $result);
        // No tenant + likely no consents → score is 0 and a gap is reported.
        $this->assertSame(0.0, (float) $result['score']);
        $this->assertArrayHasKey('gap', $result);
    }

    #[Test]
    public function testDsrCoverageCheckReturnsScoreShape(): void
    {
        $this->requireDatabase();

        $reflect = new \ReflectionClass($this->wizardService);
        if (!$reflect->hasMethod('checkDsrCoverage')) {
            $this->fail('ComplianceWizardService::checkDsrCoverage() not implemented');
        }

        $method = $reflect->getMethod('checkDsrCoverage');
        $result = $method->invoke($this->wizardService, ['type' => 'dsr_coverage'], null);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('score', $result);
        $this->assertArrayHasKey('details', $result);
        $this->assertGreaterThanOrEqual(0, $result['score']);
        $this->assertLessThanOrEqual(100, $result['score']);
    }

    #[Test]
    public function testDpiaCoverageCheckReturnsScoreShape(): void
    {
        $this->requireDatabase();

        $reflect = new \ReflectionClass($this->wizardService);
        if (!$reflect->hasMethod('checkDpiaCoverage')) {
            $this->fail('ComplianceWizardService::checkDpiaCoverage() not implemented');
        }

        $method = $reflect->getMethod('checkDpiaCoverage');
        $result = $method->invoke($this->wizardService, ['type' => 'dpia_coverage'], null);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('score', $result);
        $this->assertGreaterThanOrEqual(0, $result['score']);
        $this->assertLessThanOrEqual(100, $result['score']);
    }

    #[Test]
    public function testIso27701WizardIsAvailableWhenPrivacyModulesActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('iso27701');

        if ($config === null) {
            $this->markTestSkipped('iso27701 wizard requires the "controls" module');
        }

        $this->assertSame('ISO27701', $config['code']);
        $this->assertArrayHasKey('categories', $config);
        $this->assertGreaterThanOrEqual(
            8,
            count($config['categories']),
            'ISO 27701 should expose at least 8 PIMS-Annex blocks'
        );

        foreach (['pims_context', 'privacy_policy', 'data_subject_rights',
                  'privacy_risk', 'records_of_processing', 'breach_notification',
                  'privacy_by_design', 'third_party_processors'] as $key) {
            $this->assertArrayHasKey(
                $key,
                $config['categories'],
                "ISO 27701 missing category '$key'"
            );
        }
    }

    #[Test]
    public function testIso27017WizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('iso27017');
        if ($config === null) {
            $this->markTestSkipped('iso27017 wizard requires the "controls" module');
        }
        $this->assertSame('ISO27017', $config['code']);
        $this->assertGreaterThanOrEqual(7, count($config['categories']));
    }

    #[Test]
    public function testIso27018WizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('iso27018');
        if ($config === null) {
            $this->markTestSkipped('iso27018 wizard requires the "controls" module');
        }
        $this->assertSame('ISO27018', $config['code']);
        $this->assertGreaterThanOrEqual(6, count($config['categories']));
    }

    #[Test]
    public function testIso42001WizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('iso42001');
        if ($config === null) {
            $this->markTestSkipped('iso42001 wizard requires the "controls" module');
        }
        $this->assertSame('ISO42001', $config['code']);
        $this->assertGreaterThanOrEqual(8, count($config['categories']));
    }

    #[Test]
    public function testBsiGrundschutzWizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('bsi_grundschutz');
        if ($config === null) {
            $this->markTestSkipped('bsi_grundschutz wizard requires the "controls" module');
        }
        $this->assertSame('BSI_GRUNDSCHUTZ', $config['code']);
        $this->assertGreaterThanOrEqual(10, count($config['categories']));
    }

    #[Test]
    public function testBsiC5WizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('bsi_c5');
        if ($config === null) {
            $this->markTestSkipped('bsi_c5 wizard requires the "controls" module');
        }
        $this->assertSame('BSI-C5', $config['code']);
        $this->assertGreaterThanOrEqual(17, count($config['categories']));
    }

    #[Test]
    public function testBsiGrundschutzStandardWizardIsAvailableWhenControlsModuleActive(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('bsi_grundschutz_standard');
        if ($config === null) {
            $this->markTestSkipped('bsi_grundschutz_standard wizard requires the "controls" module');
        }
        $this->assertSame('BSI-GRUNDSCHUTZ-STANDARD', $config['code']);
        $this->assertGreaterThanOrEqual(8, count($config['categories']));
    }

    #[Test]
    public function testBsiGrundschutzKernWizardIsAvailable(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('bsi_grundschutz_kern');
        if ($config === null) {
            $this->markTestSkipped('bsi_grundschutz_kern wizard requires the "controls" module');
        }
        $this->assertSame('BSI-GRUNDSCHUTZ-KERN', $config['code']);
        $this->assertGreaterThanOrEqual(5, count($config['categories']));
    }

    #[Test]
    public function testBsiGsppWizardScoresKernelPracticesFromMappedIsoControls(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('bsi_gspp');
        if ($config === null) {
            $this->markTestSkipped('bsi_gspp wizard requires the "controls" module');
        }
        $this->assertSame('BSI-GSPP', $config['code']);
        $this->assertCount(14, $config['categories']);
        $technology = $config['categories']['technology']['checks']['bsi_gspp_technology_soa'];
        $this->assertSame('control_coverage', $technology['type']);
        $this->assertContains('8.20', $technology['control_ids'], 'A.8.20 maps to ARCH (network design)');
    }

    #[Test]
    public function testNistCsfWizardIsAvailable(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('nist_csf');
        if ($config === null) {
            $this->markTestSkipped('nist_csf wizard requires the "controls" module');
        }
        $this->assertSame('NIST-CSF-2.0', $config['code']);
        $this->assertGreaterThanOrEqual(6, count($config['categories']));
    }

    #[Test]
    public function testKritisWizardIsAvailable(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('kritis');
        if ($config === null) {
            $this->markTestSkipped('kritis wizard requires the "controls" module');
        }
        $this->assertSame('KRITIS', $config['code']);
        $this->assertGreaterThanOrEqual(7, count($config['categories']));
    }

    #[Test]
    public function testPciDssWizardIsAvailable(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('pci_dss');
        if ($config === null) {
            $this->markTestSkipped('pci_dss wizard requires the "controls" module');
        }
        $this->assertSame('PCI-DSS-4.0.1', $config['code']);
        $this->assertGreaterThanOrEqual(12, count($config['categories']));
    }

    #[Test]
    public function testSoc2WizardIsAvailable(): void
    {
        $this->requireDatabase();
        $config = $this->wizardService->getWizardConfig('soc2');
        if ($config === null) {
            $this->markTestSkipped('soc2 wizard requires the "controls" module');
        }
        $this->assertSame('SOC2', $config['code']);
        $this->assertGreaterThanOrEqual(5, count($config['categories']));
    }
}
