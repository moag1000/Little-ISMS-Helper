<?php

declare(strict_types=1);

namespace App\Tests\Controller\Authority;

use App\Entity\Authority\DoraRegisterOfInformation;
use App\Entity\RecurringDuty;
use App\Entity\Tenant;
use App\Entity\User;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * "Als eingereicht markieren" is the proof of the yearly duty: it completes the duty in the duty calendar and
 * puts the next one on the next March window. Read back from the database after a real form submit.
 */
final class DoraRoiSubmissionDutyTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    /** @var list<object> */
    private array $created = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->created) as $entity) {
            try {
                $found = $this->em->find($entity::class, $entity->getId());
                if ($found !== null) {
                    $this->em->remove($found);
                }
                $this->em->flush();
            } catch (\Throwable) {
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function markingTheRegisterSubmittedCompletesTheDutyAndMovesItToNextMarch(): void
    {
        $uid = substr(md5(uniqid('', true)), 0, 10);
        $tenant = (new Tenant())->setName('Bank ' . $uid)->setCode('roi_' . $uid);
        $tenant->setDoraEntityCategory(Tenant::DORA_FINANCIAL_ENTITY);
        $this->persist($tenant);
        $user = new User();
        $user->setEmail(uniqid('roi_', true) . '@example.test')->setFirstName('Max')->setLastName('Muster')
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed')->setTenant($tenant)->setIsActive(true);
        $this->persist($user);
        $stand = new DateTimeImmutable((date('Y') - 1) . '-12-31');
        $record = (new DoraRegisterOfInformation())->setTenant($tenant)->setReportingDate($stand);
        $this->persist($record);
        $duty = new RecurringDuty($tenant, 'dora_register_of_information', 12, new DateTimeImmutable('today'));
        $this->persist($duty);
        $dutyId = $duty->getId();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/en/authority/dora-roi');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[action$="/mark-submitted"]')->form(['confirmation_number' => 'BAFIN-' . $uid]);
        $this->client->submit($form);

        $this->em->clear();
        $duty = $this->em->find(RecurringDuty::class, $dutyId);
        self::assertNotNull($duty->getLastDoneAt(), 'the filing completes the duty');
        self::assertSame('BAFIN-' . $uid, $duty->getLastNote());
        self::assertSame((int) date('Y') + 1 . '-03-30', $duty->getNextDueAt()->format('Y-m-d'));
    }

    private function persist(object $entity): void
    {
        $this->em->persist($entity);
        $this->em->flush();
        $this->created[] = $entity;
    }
}
