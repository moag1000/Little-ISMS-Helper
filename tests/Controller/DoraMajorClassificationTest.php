<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Incident;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Service\Incident\ReportingPlanner;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;

/**
 * S44 / RTS 2025/301 Art. 5: the save that classifies an incident as major
 * stamps the time (start of the DORA initial notification); taking "major"
 * away clears it; other saves leave it alone. A correction to an earlier time
 * needs a manager or the responsible, a reason, and stays between detection
 * and the recorded stamp.
 */
final class DoraMajorClassificationTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private Incident $incident;
    /** @var list<User|Incident> */
    private array $users = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = uniqid('', true);
        $this->tenant = (new Tenant())->setName('Tenant ' . $uid)->setCode('dmc_' . substr(md5($uid), 0, 10));
        $this->em->persist($this->tenant);
        $this->incident = (new Incident())->setTitle('Störung ' . $uid)->setIncidentNumber('INC-' . $uid)
            ->setDescription('Ausfall des Portals')->setCategory('security')
            ->setSeverity(IncidentSeverity::High)->setStatus(IncidentStatus::Reported)->setTenant($this->tenant);
        $this->incident->setDetectedAt(new DateTimeImmutable('-2 days'));
        $this->incident->setNotificationRequired(true);
        $this->em->persist($this->incident);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        foreach ([$this->incident, ...$this->users, $this->tenant] as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                }
            } catch (\Throwable) {
            }
        }
        try {
            $this->em->flush();
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    #[Test]
    public function theSaveThatClassifiesAsMajorStampsTheTimeAndOnlyThatSave(): void
    {
        self::assertNull($this->incident->getDoraMajorClassifiedAt());

        $this->incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        $this->em->flush();
        $stamped = $this->reload()->getDoraMajorClassifiedAt();
        self::assertNotNull($stamped);
        self::assertLessThan(120, abs((new DateTimeImmutable())->getTimestamp() - $stamped->getTimestamp()));

        $incident = $this->reload();
        $incident->setDescription('Ausfall des Portals, Ursache bekannt');
        $this->em->flush();
        self::assertSame($stamped->format('c'), $this->reload()->getDoraMajorClassifiedAt()?->format('c'), 'a save that leaves the classification alone keeps the stamp');

        $incident = $this->reload();
        $incident->setIctIncidentClassification('significant_cyber_threat');
        $this->em->flush();
        self::assertNull($this->reload()->getDoraMajorClassifiedAt(), 'no longer major: no clock');
    }

    #[Test]
    public function theMajorIncidentSuggestionShowsOnlyForDoraOrganisationsAndOnlyToThoseWhoClassify(): void
    {
        $url = static::getContainer()->get('router')->generate('app_incident_show', ['id' => $this->incident->getId()]);

        $this->em->find(Tenant::class, $this->tenant->getId())->setDoraEntityCategory('financial_entity');
        $this->em->flush();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('[data-testid="dora-assessment"]');
        self::assertSelectorExists('[data-testid="dora-assessment-costs"]');
        self::assertStringContainsString('nicht bewertbar', (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($this->user(['ROLE_USER']));
        $this->client->request('GET', $url);
        self::assertSelectorNotExists('[data-testid="dora-assessment"]');

        $this->em->find(Tenant::class, $this->tenant->getId())->setDoraEntityCategory(Tenant::DORA_NONE);
        $this->em->flush();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->client->request('GET', $url);
        self::assertSelectorNotExists('[data-testid="dora-assessment"]');
    }

    #[Test]
    public function theFactsForTheSuggestionAreOnTheFormOnlyForDoraOrganisations(): void
    {
        $url = static::getContainer()->get('router')->generate('app_incident_edit', ['id' => $this->incident->getId()]);
        $field = 'select[name="incident[unauthorisedAccessSucceeded]"]';

        $this->em->find(Tenant::class, $this->tenant->getId())->setDoraEntityCategory('financial_entity');
        $this->em->flush();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorExists($field);
        self::assertSelectorExists('input[name="incident[serviceDowntimeMinutes]"]');

        $this->em->find(Tenant::class, $this->tenant->getId())->setDoraEntityCategory(Tenant::DORA_NONE);
        $this->em->flush();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists($field);
    }

    #[Test]
    public function anIncidentCreatedAsMajorIsStampedOnCreation(): void
    {
        $incident = (new Incident())->setTitle('Neu ' . uniqid())->setIncidentNumber('INC-N-' . uniqid())
            ->setDescription('Zahlungsverkehr gestört')->setCategory('security')
            ->setSeverity(IncidentSeverity::Critical)->setStatus(IncidentStatus::Reported)
            ->setTenant($this->em->find(Tenant::class, $this->tenant->getId()));
        $incident->setDetectedAt(new DateTimeImmutable('-1 hour'));
        $incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        $this->em->persist($incident);
        $this->em->flush();
        $this->users[] = $incident; // cleaned up with the others

        self::assertNotNull($incident->getDoraMajorClassifiedAt());
    }

    #[Test]
    public function aPlainUserMayNotEnterTheClassificationTime(): void
    {
        $this->classifyAsMajor();
        $this->client->loginUser($this->user(['ROLE_USER']));

        $this->post((new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i'), 'Protokoll Krisenstab');

        self::assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function aManagerEntersAnEarlierClassificationTimeWithAReason(): void
    {
        $this->classifyAsMajor();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $at = (new DateTimeImmutable('-1 day'))->setTime(9, 30);

        $this->post($at->format('Y-m-d\TH:i'), '');
        self::assertNotSame($at->format('Y-m-d H:i'), $this->reload()->getDoraMajorClassifiedAt()?->format('Y-m-d H:i'), 'no reason, no change');

        $this->post($at->format('Y-m-d\TH:i'), 'Protokoll Krisenstab');
        self::assertResponseRedirects();
        self::assertSame($at->format('Y-m-d H:i'), $this->reload()->getDoraMajorClassifiedAt()?->format('Y-m-d H:i'));
    }

    #[Test]
    public function aLaterTimeOrOneBeforeDetectionIsRefused(): void
    {
        $this->classifyAsMajor();
        $stamped = $this->reload()->getDoraMajorClassifiedAt();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));

        $this->post((new DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'), 'Protokoll');
        $this->post((new DateTimeImmutable('-5 days'))->format('Y-m-d\TH:i'), 'Protokoll');

        self::assertSame($stamped?->format('c'), $this->reload()->getDoraMajorClassifiedAt()?->format('c'));
    }

    #[Test]
    public function withoutAMajorClassificationThereIsNothingToEnter(): void
    {
        $this->client->loginUser($this->user(['ROLE_MANAGER']));

        $this->post((new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i'), 'Protokoll');

        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
    }

    #[Test]
    public function anUpdatedIntermediateReportIsRecordedOnlyAfterTheIntermediateReport(): void
    {
        $this->tenant->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $this->classifyAsMajor();
        $this->client->loginUser($this->user(['ROLE_MANAGER']));

        $this->mark('doraIntermediateUpdatedAt', '');
        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode(), 'no intermediate report yet');

        $this->mark('intermediateReportSubmittedAt', '');
        $this->mark('doraIntermediateUpdatedAt', (new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i'), 'Portal 4711');
        self::assertNull($this->reload()->getDoraIntermediateUpdatedAt(), 'not before the intermediate report');

        $this->mark('doraIntermediateUpdatedAt', '');
        $first = $this->reload()->getDoraIntermediateUpdatedAt();
        self::assertNotNull($first);
        sleep(1);
        $this->mark('doraIntermediateUpdatedAt', '');
        self::assertGreaterThanOrEqual($first, $this->reload()->getDoraIntermediateUpdatedAt(), 'repeatable, the latest counts');
    }

    private function mark(string $field, string $reportedAt, string $reason = ''): void
    {
        $this->client->request('GET', '/');
        $session = $this->client->getRequest()->getSession();
        $token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/incident_reporting_' . $this->incident->getId(), $token);
        $session->save();
        $this->client->request('POST', '/en/incident/' . $this->incident->getId() . '/reporting/' . $field . '/mark', [
            '_token' => $token,
            'reported_at' => $reportedAt,
            'backdate_reason' => $reason,
        ]);
    }

    private function classifyAsMajor(): void
    {
        $this->incident->setIctIncidentClassification(ReportingPlanner::DORA_MAJOR);
        $this->em->flush();
    }

    private function post(string $classifiedAt, string $reason): void
    {
        $this->client->request('GET', '/');
        $session = $this->client->getRequest()->getSession();
        $token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/incident_reporting_' . $this->incident->getId(), $token);
        $session->save();
        $this->client->request('POST', '/en/incident/' . $this->incident->getId() . '/reporting/dora-classified-at', [
            '_token' => $token,
            'classified_at' => $classifiedAt,
            'reason' => $reason,
        ]);
    }

    private function reload(): Incident
    {
        $this->em->clear();

        return $this->em->find(Incident::class, $this->incident->getId());
    }

    /** @param list<string> $roles */
    private function user(array $roles): User
    {
        $user = new User();
        $user->setEmail(uniqid('irm_', true) . '@example.test')->setFirstName('Mia')->setLastName('Meldung')
            ->setRoles($roles)->setPassword('hashed')->setTenant($this->em->find(Tenant::class, $this->tenant->getId()))->setIsActive(true);
        $this->em->persist($user);
        $this->em->flush();
        $this->users[] = $user;

        return $user;
    }
}
