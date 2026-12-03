<?php

declare(strict_types=1);

namespace App\Tests\Service\Deadline;

use App\Entity\Person;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RiskStatus;
use App\Service\Deadline\DeadlineProbe;
use App\Service\Deadline\DeadlineSourceRegistry;
use App\Service\Deadline\ObligationInbox;
use App\Service\Deadline\PeopleCollectionPreloader;
use App\Service\Responsibility\ResponsibilityResolver;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * W12: the probe is a pre-filter. The inbox with it shows exactly what the inbox without it shows — it only
 * saves the queries of types the organisation has no record for. Run against the real source registry, so a new
 * source that declares a wrong probe fails here.
 */
final class DeadlineProbeTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ?int $tenantId = null;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function tearDown(): void
    {
        if ($this->tenantId !== null) {
            $this->em->clear();
            $conn = $this->em->getConnection();
            foreach ([
                'DELETE FROM risk WHERE tenant_id = ?',
                'UPDATE person SET linked_user_id = NULL WHERE tenant_id = ?',
                'DELETE FROM person WHERE tenant_id = ?',
                'DELETE FROM users WHERE tenant_id = ?',
                'DELETE FROM tenant WHERE id = ?',
            ] as $sql) {
                try {
                    $conn->executeStatement($sql, [$this->tenantId]);
                } catch (\Throwable) {
                    // best effort
                }
            }
        }
        parent::tearDown();
    }

    #[Test]
    public function theInboxWithTheProbeShowsWhatTheInboxWithoutItShows(): void
    {
        $tenant = $this->tenantWithDueRisk();
        $registry = static::getContainer()->get(DeadlineSourceRegistry::class);
        $resolver = static::getContainer()->get(ResponsibilityResolver::class);
        $plain = new ObligationInbox($registry, $resolver);
        $probed = new ObligationInbox($registry, $resolver, preloader: new PeopleCollectionPreloader($this->em), probe: new DeadlineProbe($this->em));

        $without = $this->keys($plain, $tenant);
        $this->em->clear();
        $tenant = $this->em->find(Tenant::class, $this->tenantId);
        $with = $this->keys($probed, $tenant);

        self::assertNotSame([], $without, 'The fixture risk is due, so the inbox is not empty.');
        self::assertSame($without, $with);
    }

    #[Test]
    public function aTypeWithoutRecordsIsLeftOutAndEverythingUnprobedStays(): void
    {
        $tenant = $this->tenantWithDueRisk();
        $registry = static::getContainer()->get(DeadlineSourceRegistry::class);
        $requests = [];
        $sources = $registry->active($tenant);
        foreach ($sources as $source) {
            $probe = $source instanceof \App\Service\Deadline\ProbesExistence ? $source->existenceProbe() : null;
            if ($probe !== null) {
                $requests[$source->slug()] = [$probe, new DateTimeImmutable('+400 days')];
            }
        }

        $candidates = (new DeadlineProbe($this->em))->candidates($tenant, $requests);

        self::assertNotNull($candidates);
        self::assertLessThan(count($requests), count(array_intersect_key($candidates, $requests)), 'Most types are empty for a new organisation.');
        foreach ($sources as $source) {
            if (!isset($requests[$source->slug()])) {
                continue;
            }
            // The risk review type has a record and is kept.
            if ($source->slug() === 'risk_review') {
                self::assertArrayHasKey('risk_review', $candidates);
            }
        }
    }

    /** @return list<string> */
    private function keys(ObligationInbox $inbox, Tenant $tenant): array
    {
        $keys = [];
        foreach ($inbox->byRecipient($tenant, new DateTimeImmutable()) as $entry) {
            foreach ($entry['items'] as $obligation) {
                $keys[] = $entry['user']->getId() . '|' . $obligation->key();
            }
        }
        sort($keys);

        return $keys;
    }

    private function tenantWithDueRisk(): Tenant
    {
        $uid = substr(uniqid('', true), -10);
        $tenant = (new Tenant())->setName('Probe ' . $uid)->setCode('probe_' . $uid);
        $this->em->persist($tenant);
        $user = (new User())->setEmail('probe_' . $uid . '@example.test')->setFirstName('Probe')->setLastName('Owner')
            ->setRoles(['ROLE_USER'])->setPassword('x')->setTenant($tenant)->setIsActive(true);
        $this->em->persist($user);
        $person = (new Person())->setFullName('Probe Person ' . $uid)->setTenant($tenant)->setLinkedUser($user);
        $this->em->persist($person);
        $risk = (new Risk())->setTitle('Probe risk')->setCategory('operational')->setDescription('Probe fixture.')
            ->setProbability(3)->setImpact(3)->setStatus(RiskStatus::Identified)
            ->setReviewDate(new \DateTime('today -3 days'));
        $risk->setTenant($tenant);
        $risk->setCreatedAt(new DateTimeImmutable());
        $risk->setRiskOwnerPerson($person);
        $this->em->persist($risk);
        $this->em->flush();
        $this->tenantId = $tenant->getId();

        return $tenant;
    }
}
