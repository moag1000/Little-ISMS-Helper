<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Asset;
use App\Entity\Consent;
use App\Entity\Incident;
use App\Entity\ProcessingActivity;
use App\Entity\RecurringDuty;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\ConsentStatus;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Pages whose failure depends on the data: a page that is fine with an empty list breaks as soon as the
 * list has a row with an enum, a user or a location (an empty test database hides all three). Each page here
 * is opened with exactly that row.
 */
final class PagesWithDataTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private string $uid;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $modules = static::getContainer()->get(ModuleConfigurationService::class);
        $this->uid = str_replace('.', '', uniqid('pwd', true));
        $this->tenant = (new Tenant())->setName('PWD ' . $this->uid)->setCode('pwd_' . $this->uid);
        $this->tenant->setActiveModules(array_values(array_unique([
            ...$modules->getInstanceDefaultModules(), 'assets', 'privacy', 'controls', 'incidents', 'eu_authority_reporting',
        ])));
        $this->em->persist($this->tenant);
        $this->user = (new User())->setEmail('pwd_' . $this->uid . '@example.com')->setFirstName('Pia')->setLastName('Daten')
            ->setRoles(['ROLE_ADMIN'])->setPassword('hashed_password')->setTenant($this->tenant)->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($this->user);
        $this->em->flush();
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        foreach (['recurring_duty', 'consent', 'processing_activity', 'incident', 'asset'] as $table) {
            try {
                $conn->executeStatement("DELETE FROM $table WHERE tenant_id = ?", [$this->tenant->getId()]);
            } catch (\Throwable) {
            }
        }
        try {
            $conn->executeStatement('DELETE FROM users WHERE tenant_id = ?', [$this->tenant->getId()]);
            $conn->delete('tenant', ['id' => $this->tenant->getId()]);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    #[Test]
    public function theAuthorityNotificationListShowsAnIncidentWithItsSeverity(): void
    {
        $incident = (new Incident())->setTenant($this->tenant)->setTitle('BSI-Fall ' . $this->uid)->setIncidentNumber('INC-' . $this->uid)
            ->setDescription('d')->setCategory('security_incident')->setSeverity(IncidentSeverity::Critical)->setStatus(IncidentStatus::Reported);
        $incident->setDetectedAt(new \DateTimeImmutable('-1 day'));
        $this->em->persist($incident);
        $this->em->flush();

        $page = $this->client->request('GET', '/de/authority/notification');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('BSI-Fall ' . $this->uid, $page->text());
        self::assertStringNotContainsString('incident.severity.', $page->html());
    }

    #[Test]
    public function aVerifiedConsentOpensAndNamesTheVerifier(): void
    {
        $activity = (new ProcessingActivity())->setTenant($this->tenant)->setName('Newsletter ' . $this->uid)
            ->setDescription('d')->setPurposes(['newsletter'])->setLegalBasis('consent');
        $this->em->persist($activity);
        $consent = (new Consent())->setProcessingActivity($activity)->setTenant($this->tenant)->setDataSubjectIdentifier('person-' . $this->uid)
            ->setIdentifierType('email')->setConsentMethod('web_form')->setConsentText('Ich willige ein.')
            ->setPurposes(['newsletter'])->setGrantedAt(new \DateTimeImmutable('-3 days'))->setStatus(ConsentStatus::Active)
            ->setVerifiedBy($this->user);
        $this->em->persist($consent);
        $this->em->flush();

        $page = $this->client->request('GET', '/de/consent/' . $consent->getId());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Pia Daten', $page->text());
    }

    #[Test]
    public function theAssetExcelExportHandlesAnAssetWithALocation(): void
    {
        $asset = (new Asset())->setTenant($this->tenant)->setName('Server ' . $this->uid)->setAssetType('hardware')
            ->setOwnerUser($this->user)->setConfidentialityValue(2)->setIntegrityValue(2)->setAvailabilityValue(2)
            ->setDataClassification('internal')->setLocation('Rechenzentrum 1')->setStatus('active');
        $this->em->persist($asset);
        $this->em->flush();

        $this->client->request('GET', '/de/reports/management/assets/excel');

        self::assertResponseIsSuccessful();
    }

    #[Test]
    public function theRecurringDutySettingsFormListsTheUsersByName(): void
    {
        $duty = new RecurringDuty($this->tenant, 'soa_review', 12, new \DateTimeImmutable('+30 days'));
        $this->em->persist($duty);
        $this->em->flush();

        $page = $this->client->request('GET', '/de/recurring-duties/' . $duty->getId() . '/edit');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Pia Daten', $page->html());
    }

    #[Test]
    public function theCorporateStructurePagesGiveTheScriptsAddressesWithTheLanguage(): void
    {
        $parent = (new Tenant())->setName('Mutter ' . $this->uid)->setCode('pm_' . $this->uid);
        $this->em->persist($parent);
        $this->tenant->setParent($parent);
        $this->em->flush();

        $structure = $this->client->request('GET', '/de/admin/tenants/corporate-structure');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/de/admin/tenants/__ID__/set-parent', $structure->html());

        $show = $this->client->request('GET', '/de/admin/tenants/' . $this->tenant->getId());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('/de/api/corporate-structure/' . $this->tenant->getId() . '/governance', $show->html());
        self::assertStringContainsString('Ebene 1', $show->text());
        self::assertStringNotContainsString('Add Rule', $show->html());

        $this->em->getConnection()->executeStatement('UPDATE tenant SET parent_id = NULL WHERE id = ?', [$this->tenant->getId()]);
        $this->em->getConnection()->delete('tenant', ['id' => $parent->getId()]);
    }
}
