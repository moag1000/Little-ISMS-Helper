<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Incident;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;

/**
 * CRA Art. 14: only a manufacturer's manager assesses an incident as a CRA case; the report times get onto the
 * incident only through "Als gemeldet markieren" (shared with NIS-2/DORA), the measure time only through its own
 * action, never in the future and never moved out.
 */
final class IncidentCraReportingTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private Incident $incident;
    /** @var list<User> */
    private array $users = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $uid = uniqid('', true);
        $this->tenant = (new Tenant())->setName('Tenant ' . $uid)->setCode('irm_' . substr(md5($uid), 0, 10));
        $this->tenant->setCraManufacturer(true);
        $this->em->persist($this->tenant);
        $this->incident = (new Incident())->setTitle('Ausfall ' . $uid)->setIncidentNumber('INC-' . $uid)
            ->setDescription('Ausfall des Portals')->setCategory('security')
            ->setSeverity(IncidentSeverity::High)->setStatus(IncidentStatus::Reported)->setTenant($this->tenant);
        $this->incident->setDetectedAt(new DateTimeImmutable('-2 days'));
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
    public function aPlainUserMayNotAssess(): void
    {
        $this->client->loginUser($this->user(['ROLE_USER']));

        $this->kind(Incident::CRA_SEVERE_INCIDENT);

        self::assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->reload()->getCraKind());
    }

    #[Test]
    public function aManagerAssessesAndTheDutiesAppearOnTheIncidentPage(): void
    {
        $this->client->loginUser($this->user(['ROLE_MANAGER']));

        $this->kind(Incident::CRA_SEVERE_INCIDENT);
        self::assertResponseRedirects();
        self::assertSame(Incident::CRA_SEVERE_INCIDENT, $this->reload()->getCraKind());

        $this->client->request('GET', '/en/incident/' . $this->incident->getId());
        self::assertSelectorExists('[data-testid="cra-reporting"]');
        self::assertSelectorExists('[data-testid="mark-reported-craEarlyWarningReportedAt"]');
    }

    #[Test]
    public function anOrganisationThatIsNoManufacturerCannotAssessOrMark(): void
    {
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->em->find(Tenant::class, $this->tenant->getId())->setCraManufacturer(false);
        $this->em->flush();

        $this->kind(Incident::CRA_SEVERE_INCIDENT);
        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());

        $this->mark('craEarlyWarningReportedAt');
        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
        self::assertNull($this->reload()->getCraEarlyWarningReportedAt());
    }

    #[Test]
    public function aReportNeedsTheAssessmentAndOnceMadeLocksIt(): void
    {
        $this->client->loginUser($this->user(['ROLE_MANAGER']));

        $this->mark('craEarlyWarningReportedAt');
        self::assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode(), 'no duty without the assessment');

        $this->kind(Incident::CRA_SEVERE_INCIDENT);
        $this->mark('craEarlyWarningReportedAt');
        self::assertNotNull($this->reload()->getCraEarlyWarningReportedAt());

        $this->kind(Incident::CRA_ACTIVELY_EXPLOITED_VULNERABILITY);
        self::assertSame(Incident::CRA_SEVERE_INCIDENT, $this->reload()->getCraKind(), 'the reports belong to the kind they were made for');
    }

    #[Test]
    public function theMeasureTimeIsNotInTheFutureAndNeverMovedOut(): void
    {
        $this->client->loginUser($this->user(['ROLE_MANAGER']));
        $this->kind(Incident::CRA_ACTIVELY_EXPLOITED_VULNERABILITY);

        $this->measure((new DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i'));
        self::assertNull($this->reload()->getCraMeasureAvailableAt());

        $early = (new DateTimeImmutable('-1 day'))->format('Y-m-d\TH:i');
        $this->measure($early);
        self::assertSame($early, $this->reload()->getCraMeasureAvailableAt()?->format('Y-m-d\TH:i'));

        $this->measure((new DateTimeImmutable('-1 hour'))->format('Y-m-d\TH:i'));
        self::assertSame($early, $this->reload()->getCraMeasureAvailableAt()?->format('Y-m-d\TH:i'), 'a later time would move the 14-day deadline out');
    }

    private function kind(string $kind): void
    {
        $this->csrf();
        $this->client->request('POST', '/en/incident/' . $this->incident->getId() . '/reporting/cra-kind', ['_token' => $this->token, 'kind' => $kind]);
    }

    private function measure(string $at): void
    {
        $this->csrf();
        $this->client->request('POST', '/en/incident/' . $this->incident->getId() . '/reporting/cra-measure', ['_token' => $this->token, 'measure_at' => $at]);
    }

    private function mark(string $field): void
    {
        $this->csrf();
        $this->client->request('POST', '/en/incident/' . $this->incident->getId() . '/reporting/' . $field . '/mark', ['_token' => $this->token, 'reported_at' => '']);
    }

    private string $token = '';

    private function csrf(): void
    {
        $this->client->request('GET', '/');
        $session = $this->client->getRequest()->getSession();
        $this->token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/incident_reporting_' . $this->incident->getId(), $this->token);
        $session->save();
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
