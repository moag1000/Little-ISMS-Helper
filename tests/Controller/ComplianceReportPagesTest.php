<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceMapping;
use App\Entity\ComplianceRequirement;
use App\Entity\ComplianceRequirementFulfillment;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The compliance report pages render with real rows (frameworks, requirements, mappings incl. heuristic ones,
 * fulfilments) and stay inside a query budget that does not grow with the number of frameworks/rows: an empty
 * test database hides both a template error on a data path and an N+1.
 */
final class ComplianceReportPagesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private string $uid = '';
    private int $queriesBefore = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $modules = static::getContainer()->get(ModuleConfigurationService::class);
        $active = array_values(array_unique([...$modules->getInstanceDefaultModules(), 'compliance']));

        $uid = $this->uid = substr(str_replace('.', '', uniqid('', true)), -10);
        $this->tenant = (new Tenant())->setName('Report ' . $uid)->setCode('rep_' . $uid);
        $this->tenant->setActiveModules($active);
        $this->em->persist($this->tenant);

        $user = (new User())->setEmail('rep_' . $uid . '@example.com')->setFirstName('Rita')->setLastName('Report')
            ->setRoles(['ROLE_ADMIN'])->setPassword('x')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($user);

        $frameworks = [];
        for ($f = 0; $f < 4; ++$f) {
            $framework = (new ComplianceFramework())->setCode('RP' . $f . $uid)->setName('Report framework ' . $f)
                ->setVersion('1')->setDescription('fixture')->setApplicableIndustry('all')->setRegulatoryBody('Test')->setActive(true);
            $this->em->persist($framework);
            $reqs = [];
            for ($r = 0; $r < 3; ++$r) {
                $req = (new ComplianceRequirement())->setFramework($framework)->setRequirementId('R' . $f . '.' . $r)
                    ->setTitle('Requirement ' . $f . '.' . $r)->setDescription('fixture')->setCategory('c')->setPriority('high');
                $this->em->persist($req);
                $reqs[] = $req;

                $fulfillment = (new ComplianceRequirementFulfillment())->setTenant($this->tenant)->setRequirement($req);
                $fulfillment->setDerivation($r === 0 ? 80 : null, $r === 0 ? 'controls' : null, [], new \DateTimeImmutable());
                $this->em->persist($fulfillment);
            }
            $frameworks[] = $reqs;
        }
        foreach ($frameworks as $i => $reqs) {
            $next = $frameworks[($i + 1) % 4];
            foreach ($reqs as $j => $req) {
                $mapping = (new ComplianceMapping())->setSourceRequirement($req)->setTargetRequirement($next[$j])
                    ->setMappingPercentage(80)->setMappingType('partial');
                if ($j === 1) {
                    $mapping->setProvenanceSource(ComplianceMapping::PROVENANCE_DERIVED_PIVOT);
                }
                $this->em->persist($mapping);
            }
        }
        $this->em->flush();
        $this->client->loginUser($user);
    }

    protected function tearDown(): void
    {
        // The test database is shared: remove the catalogue rows and the organisation this test created.
        if ($this->em->isOpen()) {
            $connection = $this->em->getConnection();
            $code = 'RP%' . $this->uid;
            foreach ([
                ['DELETE FROM compliance_mapping WHERE source_requirement_id IN (SELECT r.id FROM compliance_requirement r JOIN compliance_framework f ON f.id = r.framework_id WHERE f.code LIKE ?)', [$code]],
                ['DELETE FROM compliance_requirement_fulfillment WHERE tenant_id = ?', [$this->tenant->getId()]],
                ['DELETE FROM compliance_requirement WHERE framework_id IN (SELECT id FROM compliance_framework WHERE code LIKE ?)', [$code]],
                ['DELETE FROM compliance_framework WHERE code LIKE ?', [$code]],
                ['DELETE FROM users WHERE tenant_id = ?', [$this->tenant->getId()]],
                ['DELETE FROM tenant WHERE id = ?', [$this->tenant->getId()]],
            ] as [$sql, $params]) {
                try {
                    $connection->executeStatement($sql, $params);
                } catch (\Throwable) {
                    // best effort: audit rows written during the request may block
                }
            }
        }

        parent::tearDown();
    }

    #[Test]
    public function crossFrameworkPageRendersWithMappings(): void
    {
        $this->client->request('GET', '/de/compliance/cross-framework');

        self::assertResponseIsSuccessful();
        // The matrix scrolls sideways: its wrapper must be reachable by keyboard and named (WCAG 2.1.1, axe scrollable-region-focusable).
        self::assertSelectorExists('.coverage-matrix .fa-table-wrap[role="region"][tabindex="0"][aria-label]');
    }

    #[Test]
    public function portfolioReportRendersWithFulfilmentsInAFlatQueryBudget(): void
    {
        $this->profiledGet('/de/reports/management/portfolio');

        self::assertResponseIsSuccessful();
        self::assertLessThan(30, $this->reads(), 'portfolio report reads must not grow per framework and category');
    }

    #[Test]
    public function crossFrameworkPageReadsAllPairsInOneBulkQuery(): void
    {
        $this->profiledGet('/de/compliance/cross-framework');

        self::assertResponseIsSuccessful();
        self::assertLessThan(18, $this->reads(), 'cross-framework page reads must not grow per framework pair');
    }

    private function profiledGet(string $url): void
    {
        // Warm up first: the navigation list of active frameworks is cached for minutes (cache.app), so a request
        // later in a long shard run would otherwise count its refill and miss the budget by a few reads.
        $this->client->request('GET', $url);
        $this->client->enableProfiler();
        // the debug stack outlives requests inside one test process: remember where this request starts
        $this->queriesBefore = count(static::getContainer()->get('doctrine.debug_data_holder')->getData()['default'] ?? []);
        $this->client->request('GET', $url);
    }

    /** Reads of the request (everything before the request is skipped; lock_version selects belong to the fixture). */
    private function reads(): int
    {
        $profile = $this->client->getProfile();
        self::assertNotFalse($profile, 'profiler not available in test env');
        $reads = 0;
        foreach (array_slice($profile->getCollector('db')->getQueries()['default'] ?? [], $this->queriesBefore) as $query) {
            if (str_starts_with($query['sql'], 'SELECT') && !str_contains($query['sql'], 'lock_version')) {
                ++$reads;
            }
        }

        return $reads;
    }
}
