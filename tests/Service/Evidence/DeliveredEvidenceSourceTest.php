<?php

declare(strict_types=1);

namespace App\Tests\Service\Evidence;

use App\Entity\Control;
use App\Entity\Document;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\SuggestionOrigin;
use App\Enum\SuggestionStatus;
use App\Service\Deadline\ObligationInbox;
use App\Service\Evidence\DeliveredEvidenceSource;
use App\Service\Suggestion\Kind\EvidenceOfferKind;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/** An accepted delivery grows old: it comes back to My Day, and a newer delivery of the same system ends it (roadmap 1). */
final class DeliveredEvidenceSourceTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $isb;
    private Control $control;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $id = uniqid('de_', true);
        $this->tenant = (new Tenant())->setName('DE ' . $id)->setCode('de_' . str_replace('.', '', $id));
        $this->em->persist($this->tenant);
        $this->isb = (new User())->setEmail($id . '@example.test')->setFirstName('Ina')->setLastName('Isb')
            ->setRoles(['ROLE_ISB'])->setPassword('hashed')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($this->isb);
        $this->control = (new Control())->setTenant($this->tenant)->setControlId('DE-1')->setName('Anmeldung')
            ->setDescription('t')->setCategory('organizational')->setApplicable(true)->setImplementationStatus('implemented');
        $this->em->persist($this->control);
        $this->em->flush();
    }

    #[Test]
    public function anAcceptedDeliveryReturnsAfterItsValidityAndFreshDeliveriesOfOtherSystemsDoNot(): void
    {
        $observed = new \DateTimeImmutable('-12 months -20 days');
        $old = $this->accepted('Identity provider', $observed->format('Y-m-d'));
        $this->accepted('Device management', (new \DateTimeImmutable('-1 month'))->format('Y-m-d'));

        $due = static::getContainer()->get(DeliveredEvidenceSource::class)->dueDateOf($old);
        self::assertSame($observed->modify('+' . EvidenceOfferKind::VALIDITY_MONTHS . ' months')->format('Y-m-d'), $due->format('Y-m-d'));

        $titles = $this->inboxTitles();
        self::assertCount(1, array_filter($titles, static fn (string $t): bool => str_contains($t, 'Identity provider')), 'due within 30 days: it shows up for the ISB');
        self::assertEmpty(array_filter($titles, static fn (string $t): bool => str_contains($t, 'Device management')), 'a fresh delivery of another system is not due yet');
    }

    #[Test]
    public function aNewerDeliveryOfTheSameSystemEndsTheItem(): void
    {
        $this->accepted('Identity provider', (new \DateTimeImmutable('-13 months'))->format('Y-m-d'));
        $this->accepted('Identity provider', (new \DateTimeImmutable('-2 days'))->format('Y-m-d'));

        self::assertEmpty(array_filter($this->inboxTitles(), static fn (string $t): bool => str_contains($t, 'Identity provider')));
    }

    #[Test]
    public function archivingTheEvidenceDocumentClosesTheItem(): void
    {
        $s = $this->accepted('Old system', (new \DateTimeImmutable('-13 months'))->format('Y-m-d'));
        $this->em->find(Document::class, $s->getResultId())->setIsArchived(true);
        $this->em->flush();

        self::assertEmpty(array_filter($this->inboxTitles(), static fn (string $t): bool => str_contains($t, 'Old system')));
    }

    /** @return list<string> */
    private function inboxTitles(): array
    {
        return array_map(
            static fn ($o): string => $o->title,
            static::getContainer()->get(ObligationInbox::class)->forUser($this->isb, $this->tenant),
        );
    }

    private function accepted(string $source, string $observedAt): Suggestion
    {
        $document = (new Document())->setTenant($this->tenant)->setFilename('x' . uniqid('', true) . '.json')->setOriginalFilename('x.json')
            ->setMimeType('application/json')->setFileSize(2)->setFilePath('/uploads/documents/x.json')->setCategory('evidence');
        $this->em->persist($document);
        $this->em->flush();
        $suggestion = (new Suggestion($this->tenant, EvidenceOfferKind::KEY, SuggestionOrigin::Delivery, 'T', 'R', uniqid('k', true)))
            ->setSubject(Control::class, (int) $this->control->getId())
            ->setPayload(['source' => $source, 'summary' => 's', 'observed_at' => $observedAt, 'result' => 'ok', 'reference' => null]);
        $suggestion->decide(SuggestionStatus::Accepted, $this->isb, null, $document);
        $this->em->persist($suggestion);
        $this->em->flush();

        return $suggestion;
    }
}
