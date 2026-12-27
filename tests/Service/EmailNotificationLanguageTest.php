<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Incident;
use App\Entity\User;
use App\Service\EmailNotificationService;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Mails are written in the language of the person who receives them (#1668): the subject of the 72-hour breach
 * mail and of the generic notifications came out English for a German account.
 */
final class EmailNotificationLanguageTest extends KernelTestCase
{
    /** @var list<Email> */
    private array $sent = [];

    private function service(): EmailNotificationService
    {
        self::bootKernel();
        $mailer = $this->createStub(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $email): void {
            $this->sent[] = $email;
        });

        return new EmailNotificationService($mailer, null, 'a@example.test', 'ISMS', static::getContainer()->get(TranslatorInterface::class), 'de');
    }

    private function user(?string $language): User
    {
        return (new User())->setEmail('u_' . uniqid() . '@example.test')->setFirstName('U')->setLastName('L')->setLanguage($language);
    }

    #[Test]
    public function theSubjectFollowsTheLanguageOfTheRecipient(): void
    {
        $service = $this->service();
        $incident = $this->createStub(Incident::class);
        $incident->method('getTitle')->willReturn('Ransomware');

        $service->sendIncidentNotification($incident, [$this->user('de'), $this->user('en'), $this->user(null)]);

        self::assertSame('[ISMS Warnung] Neuer Vorfall: Ransomware', $this->sent[0]->getSubject());
        self::assertSame('[ISMS Alert] New Incident: Ransomware', $this->sent[1]->getSubject());
        self::assertSame('[ISMS Warnung] Neuer Vorfall: Ransomware', $this->sent[2]->getSubject(), 'no account language: the instance default');
    }

    #[Test]
    public function aTranslatableSubjectOfTheGenericMailIsWrittenPerRecipient(): void
    {
        $service = $this->service();

        $service->sendGenericNotification(
            new TranslatableMessage('emails.subject.training_assigned', ['%title%' => 'Phishing'], 'emails'),
            'emails/auto_reaction_training_assigned.html.twig',
            [],
            [$this->user('en'), $this->user('de')],
        );

        self::assertSame('Mandatory training assigned: Phishing', $this->sent[0]->getSubject());
        self::assertSame('Pflichtschulung zugewiesen: Phishing', $this->sent[1]->getSubject());
    }
}
