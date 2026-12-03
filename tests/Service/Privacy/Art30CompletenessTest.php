<?php

declare(strict_types=1);

namespace App\Tests\Service\Privacy;

use App\Entity\Control;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Repository\ProcessingActivityRepository;
use App\Service\Authority\VvtBfdiExporter;
use App\Service\PdfExportService;
use App\Service\Privacy\Art30Register;
use App\Service\ProcessingActivityService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Durable test for W13: every export of the Art. 30 GDPR register carries every mandatory item.
 *
 * MANDATORY lists the items per paragraph of Art. 30 (a marker value planted in the fixture, and the
 * export variants that must print it). A variant is rendered for real (Twig template, XLSX cells, CSV),
 * so a hollow column — the TOM column printing "—" because a method was never called — turns this red.
 * Variants are discovered from the router and from the exporter's public methods: a new export route
 * or method that is not in VARIANTS fails here until someone says which items it carries.
 */
final class Art30CompletenessTest extends KernelTestCase
{
    private const DRAFT_NAME = 'DRAFT-ACTIVITY-MARKER';

    /** Variant => route names / exporter methods that produce it. */
    private const VARIANTS = [
        'main_pdf' => ['routes' => ['app_processing_activity_export_pdf'], 'methods' => []],
        'plain_csv' => ['routes' => [
            'app_processing_activity_export_csv',
            'app_processing_activity_export_csv_dispatch',
            'app_processing_activity_export_csv_download',
        ], 'methods' => []],
        'bfdi_xlsx' => ['routes' => ['app_vvt_export_xlsx'], 'methods' => ['exportXlsx']],
        'bfdi_csv' => ['routes' => ['app_vvt_export_csv'], 'methods' => ['exportCsv']],
        'bfdi_pdf' => ['routes' => ['app_vvt_export_pdf'], 'methods' => ['exportPdf']],
    ];

    private const FULL = ['main_pdf', 'bfdi_xlsx', 'bfdi_pdf'];
    private const ROWS = ['main_pdf', 'plain_csv', 'bfdi_xlsx', 'bfdi_csv', 'bfdi_pdf'];

    /**
     * item => [paragraph, marker, variants that must print it].
     * The controller block (Abs. 1 lit. a) sits in the header of PDF and XLSX; the BfDI CSV repeats it in column 1.
     *
     * @var array<string, array{0: string, 1: string, 2: list<string>}>
     */
    private const MANDATORY = [
        'a_controller_name' => ['Art. 30(1)(a)', 'Muster Verantwortlicher GmbH', [...self::FULL, 'bfdi_csv']],
        'a_controller_address' => ['Art. 30(1)(a)', 'Musterstraße 12', [...self::FULL, 'bfdi_csv']],
        'a_controller_city' => ['Art. 30(1)(a)', '10115 Berlin', [...self::FULL, 'bfdi_csv']],
        'a_controller_email' => ['Art. 30(1)(a)', 'verantwortlicher@muster.example', [...self::FULL, 'bfdi_csv']],
        'a_controller_phone' => ['Art. 30(1)(a)', '+49 30 1234567', [...self::FULL, 'bfdi_csv']],
        'a_legal_representative' => ['Art. 30(1)(a)', 'Geschäftsführerin Erika Muster', [...self::FULL, 'bfdi_csv']],
        'a_eu_representative' => ['Art. 30(1)(a)', 'EU-Vertreter Beispiel SARL', [...self::FULL, 'bfdi_csv']],
        'a_dpo' => ['Art. 30(1)(a)', 'Dr. Datenschutz Beauftragt', [...self::FULL, 'bfdi_csv']],
        'a_dpo_email' => ['Art. 30(1)(a)', 'dsb@muster.example', [...self::FULL, 'bfdi_csv']],
        'a_joint_controller' => ['Art. 30(1)(a)', 'Gemeinsam Verantwortlicher AG', self::ROWS],
        'b_purpose' => ['Art. 30(1)(b)', 'Zweck Vertragsabwicklung', self::ROWS],
        'c_data_subjects' => ['Art. 30(1)(c)', 'Kundschaft Marker', self::ROWS],
        'c_data_categories' => ['Art. 30(1)(c)', 'Kontaktdaten Marker', self::ROWS],
        'd_recipients' => ['Art. 30(1)(d)', 'Empfänger Steuerberatung', self::ROWS],
        'e_third_country' => ['Art. 30(1)(e)', 'Vereinigte Staaten Marker', self::ROWS],
        'e_safeguards' => ['Art. 30(1)(e)', 'Standardvertragsklauseln Marker', self::ROWS],
        'f_retention_period' => ['Art. 30(1)(f)', '10 Jahre Marker', self::ROWS],
        'f_retention_basis' => ['Art. 30(1)(f)', '§ 257 HGB Marker', self::ROWS],
        'f_retention_category' => ['Art. 30(1)(f)', 'Bewerberdaten', self::ROWS],
        'f_retention_category_period' => ['Art. 30(1)(f)', '6 Monate', self::ROWS],
        'g_tom_text' => ['Art. 30(1)(g)', 'Verschlüsselung ruhender Daten Marker', self::ROWS],
        'g_tom_control_id' => ['Art. 30(1)(g)', 'A.8.24', ['main_pdf', 'bfdi_xlsx', 'bfdi_csv', 'bfdi_pdf']],
        'g_tom_control_name' => ['Art. 30(1)(g)', 'Einsatz von Kryptographie', ['main_pdf', 'bfdi_xlsx', 'bfdi_csv', 'bfdi_pdf']],
        'x_legal_basis' => ['Art. 6(1)', 'Vertragserfüllung', ['main_pdf', 'plain_csv', 'bfdi_xlsx', 'bfdi_csv', 'bfdi_pdf']],
        // Art. 30(2): processor register — own table in PDF and XLSX
        'p_client_controller' => ['Art. 30(2)(a)', 'Auftraggeber Beispiel KG', self::FULL],
        'p_processor' => ['Art. 30(2)(a)', 'Muster Verantwortlicher GmbH', self::FULL],
        'p_categories' => ['Art. 30(2)(b)', 'Lohnabrechnung im Auftrag', self::FULL],
        'p_third_country' => ['Art. 30(2)(c)', 'Indien Marker', self::FULL],
        'p_tom' => ['Art. 30(2)(d)', 'Zutrittskontrolle Marker', self::FULL],
    ];

    private Art30Register $register;
    private VvtBfdiExporter $exporter;
    private ProcessingActivityService $service;
    private Tenant $tenant;
    /** @var list<ProcessingActivity> */
    private array $activities;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $container->get('translator')->setLocale('de');

        $this->tenant = $this->buildTenant();
        $this->activities = $this->buildActivities($this->tenant);
        $this->wire();
    }

    private function wire(): void
    {
        $container = self::getContainer();
        $activities = $this->activities;
        $repository = $this->createStub(ProcessingActivityRepository::class);
        // the repository's own rule: only published activities
        $repository->method('findActiveByTenant')->willReturnCallback(
            static fn (): array => array_values(array_filter($activities, static fn (ProcessingActivity $a): bool => $a->getStatus() === 'published')),
        );

        $this->register = new Art30Register($repository, $container->get('translator'));
        $this->exporter = new VvtBfdiExporter($this->register, $container->get(PdfExportService::class));
        $this->service = new ProcessingActivityService(
            $repository,
            $this->createStub(\Doctrine\ORM\EntityManagerInterface::class),
            $this->createStub(\App\Service\TenantContext::class),
            $this->createStub(\Symfony\Bundle\SecurityBundle\Security::class),
            $this->createStub(\App\Service\AuditLogger::class),
            $this->register,
        );
    }

    private function buildTenant(): Tenant
    {
        $tenant = new Tenant();
        $tenant->setName('muster-ag');
        $tenant->setCode('muster');
        $tenant->setLegalName('Muster Verantwortlicher GmbH');
        $tenant->setAddressStreet('Musterstraße 12');
        $tenant->setAddressPostalCode('10115');
        $tenant->setAddressCity('Berlin');
        $tenant->setAddressCountry('DE');
        $tenant->setControllerEmail('verantwortlicher@muster.example');
        $tenant->setControllerPhone('+49 30 1234567');
        $tenant->setLegalRepresentative('Geschäftsführerin Erika Muster');
        $tenant->setRepresentativeName('EU-Vertreter Beispiel SARL');
        $tenant->setRepresentativeContact('Rue Exemple 1, Paris');
        $tenant->setDpoContactName('Dr. Datenschutz Beauftragt');
        $tenant->setDpoContactEmail('dsb@muster.example');
        $tenant->setDpoDeputyName('Stellvertretung Marker');

        return $tenant;
    }

    /** @return list<ProcessingActivity> a full controller activity, a processor activity and a draft */
    private function buildActivities(Tenant $tenant, bool $withMeasures = true): array
    {
        $control = (new Control())->setControlId('A.8.24')->setName('Einsatz von Kryptographie');

        $controller = (new ProcessingActivity())->setName('Kundenverwaltung');
        $controller->setTenant($tenant);
        $controller->setStatus('published');
        $controller->setPurposes(['Zweck Vertragsabwicklung']);
        $controller->setDataSubjectCategories(['Kundschaft Marker']);
        $controller->setPersonalDataCategories(['Kontaktdaten Marker']);
        $controller->setRecipientCategories(['Empfänger Steuerberatung']);
        $controller->setHasThirdCountryTransfer(true);
        $controller->setThirdCountries(['Vereinigte Staaten Marker']);
        $controller->setTransferSafeguards('Standardvertragsklauseln Marker');
        $controller->setRetentionPeriod('10 Jahre Marker');
        $controller->setRetentionLegalBasis('§ 257 HGB Marker');
        $controller->setRetentionPerCategory(['Bewerberdaten' => '6 Monate']);
        $controller->setLegalBasis('contract');
        $controller->setIsJointController(true);
        $controller->setJointControllerDetails([['name' => 'Gemeinsam Verantwortlicher AG', 'contact' => 'gv@example.test']]);
        if ($withMeasures) {
            $controller->setTechnicalOrganizationalMeasures('Verschlüsselung ruhender Daten Marker');
            $controller->addImplementedControl($control);
        }

        $processor = (new ProcessingActivity())->setName('Lohnabrechnung im Auftrag');
        $processor->setTenant($tenant);
        $processor->setStatus('published');
        $processor->setPurposes(['Lohnabrechnung im Auftrag']);
        $processor->setDataSubjectCategories(['Beschäftigte']);
        $processor->setPersonalDataCategories(['Gehaltsdaten']);
        $processor->setIsProcessor(true);
        $processor->setProcessorClientController('Auftraggeber Beispiel KG, DSB: dsb@auftraggeber.example');
        $processor->setHasThirdCountryTransfer(true);
        $processor->setThirdCountries(['Indien Marker']);
        $processor->setTransferSafeguards('Standardvertragsklauseln Indien');
        $processor->setTechnicalOrganizationalMeasures('Zutrittskontrolle Marker');

        $draft = (new ProcessingActivity())->setName(self::DRAFT_NAME);
        $draft->setTenant($tenant);
        $draft->setStatus('draft');
        $draft->setPurposes([self::DRAFT_NAME]);

        return [$controller, $processor, $draft];
    }

    // ─── Rendering of every variant ──────────────────────────────────────────

    private function render(string $variant): string
    {
        $twig = self::getContainer()->get('twig');

        return match ($variant) {
            'main_pdf' => $this->text($twig->render('processing_activity/vvt_pdf.html.twig', [
                'export' => $this->service->generateVVTExport($this->tenant),
                'version' => 'test',
            ])),
            'plain_csv' => $this->plainCsv(),
            'bfdi_xlsx' => $this->cells($this->exporter->exportXlsx($this->tenant)),
            'bfdi_csv' => $this->exporter->exportCsv($this->tenant),
            'bfdi_pdf' => $this->text($twig->render('processing_activity/vvt_bfdi_export.html.twig', $this->exporter->pdfContext($this->tenant))),
        };
    }

    private function plainCsv(): string
    {
        $lines = [implode(';', $this->register->csvHeader())];
        foreach ($this->service->generateVVTExport($this->tenant)['processing_activities'] as $pa) {
            $lines[] = implode(';', $this->register->csvRow($pa));
        }

        return implode("\n", $lines);
    }

    private function cells(Spreadsheet $spreadsheet): string
    {
        $out = [];
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            $out[] = $sheet->getTitle();
            foreach ($sheet->toArray(null, false, false) as $row) {
                $out[] = implode(' | ', array_map(static fn (mixed $c): string => (string) $c, $row));
            }
        }

        return implode("\n", $out);
    }

    private function text(string $html): string
    {
        return html_entity_decode(strip_tags(str_replace(['<br>', '<br />'], "\n", $html)), ENT_QUOTES | ENT_HTML5);
    }

    /** @return list<string> items a variant should print but does not */
    private function missing(string $variant): array
    {
        $text = $this->render($variant);
        $missing = [];
        foreach (self::MANDATORY as $item => [$paragraph, $marker, $variants]) {
            if (in_array($variant, $variants, true) && !str_contains($text, $marker)) {
                $missing[] = sprintf('%s (%s: "%s")', $item, $paragraph, $marker);
            }
        }

        return $missing;
    }

    // ─── Tests ───────────────────────────────────────────────────────────────

    /** @return iterable<string, array{string}> */
    public static function variants(): iterable
    {
        foreach (array_keys(self::VARIANTS) as $variant) {
            yield $variant => [$variant];
        }
    }

    #[Test]
    #[DataProvider('variants')]
    public function everyExportPrintsAllMandatoryItems(string $variant): void
    {
        self::assertSame([], $this->missing($variant), sprintf('Export variant "%s" misses mandatory Art. 30 items.', $variant));
    }

    #[Test]
    #[DataProvider('variants')]
    public function onlyPublishedActivitiesAreExported(string $variant): void
    {
        self::assertStringNotContainsString(self::DRAFT_NAME, $this->render($variant));
    }

    #[Test]
    public function exportVariantsAreDiscoveredNotListedByHand(): void
    {
        $known = [];
        foreach (self::VARIANTS as $definition) {
            $known = [...$known, ...$definition['routes']];
        }

        $routes = [];
        foreach (self::getContainer()->get(RouterInterface::class)->getRouteCollection() as $name => $route) {
            if (str_starts_with($name, 'app_vvt_export_') || str_starts_with($name, 'app_processing_activity_export_')) {
                $routes[] = $name;
            }
        }
        self::assertNotSame([], $routes, 'No VVT export route found — the discovery pattern is stale.');
        self::assertSame([], array_values(array_diff($routes, $known)), 'New VVT export route: add it to Art30CompletenessTest::VARIANTS (and say which Art. 30 items it carries).');
        self::assertSame([], array_values(array_diff($known, $routes)), 'VARIANTS names a route that no longer exists.');

        $methods = [];
        foreach ((new \ReflectionClass(VvtBfdiExporter::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
            if (str_starts_with($method->getName(), 'export')) {
                $methods[] = $method->getName();
            }
        }
        $covered = [];
        foreach (self::VARIANTS as $definition) {
            $covered = [...$covered, ...$definition['methods']];
        }
        sort($methods);
        sort($covered);
        self::assertSame($covered, $methods, 'VvtBfdiExporter has an export method no variant covers.');
    }

    /** Mutation: a hollow TOM column ("—" because nothing is read) must turn the test red. */
    #[Test]
    #[DataProvider('variants')]
    public function mutationEmptyTomColumnIsDetected(string $variant): void
    {
        $this->activities = $this->buildActivities($this->tenant, withMeasures: false);
        $this->wire();

        $missing = implode("\n", $this->missing($variant));
        self::assertStringContainsString('g_tom_text', $missing);
    }

    /** Mutation: an empty controller block (no address, DPO, representative) is detected in the formats that carry it. */
    #[Test]
    public function mutationEmptyControllerBlockIsDetected(): void
    {
        $this->tenant = new Tenant();
        $this->tenant->setName('leer');
        $this->activities = $this->buildActivities($this->tenant);
        $this->wire();

        $missing = implode("\n", $this->missing('bfdi_pdf'));
        foreach (['a_controller_address', 'a_legal_representative', 'a_dpo', 'a_eu_representative'] as $item) {
            self::assertStringContainsString($item, $missing);
        }
    }

    #[Test]
    public function englishRequesterGetsEnglish(): void
    {
        self::getContainer()->get('translator')->setLocale('en');
        try {
            foreach (['bfdi_xlsx', 'bfdi_csv', 'bfdi_pdf', 'main_pdf'] as $variant) {
                $text = $this->render($variant);
                self::assertStringNotContainsString('Löschfristen', $text, $variant . ' still has German column titles');
                self::assertStringNotContainsString('Verantwortlicher:', $text, $variant . ' still has German labels');
            }
            self::assertStringContainsString('Erasure periods', $this->render('bfdi_csv'));
            self::assertStringContainsString('Controller', $this->render('bfdi_pdf'));
        } finally {
            self::getContainer()->get('translator')->setLocale('de');
        }
    }
}
