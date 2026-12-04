<?php

declare(strict_types=1);

namespace App\Service\Job;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\Messenger\SendEmailMessage;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Transport\Receiver\ListableReceiverInterface;
use Symfony\Component\Mime\Email;

/**
 * The mails the worker gave up on after the last retry (Messenger failure transport `failed`):
 * recipient and reason, so an instance admin sees them on Admin > Queue-Status instead of
 * only in the worker's journal. The count in the traffic light comes from WorkerHealthService;
 * this reads the same rows through the transport, so the stamps (error text) are intact.
 *
 * The queue holds the mails of every organisation: the callers allow only the instance operator.
 */
final class FailedMailReport
{
    /** More than this is a systemic problem; the page says "and more". */
    public const LIMIT = 100;

    public function __construct(
        #[Autowire(service: 'messenger.transport.failed')]
        private readonly ListableReceiverInterface $failed,
    ) {
    }

    /**
     * @return list<array{recipients: list<string>, subject: string, reason: string}>
     */
    public function list(): array
    {
        $rows = [];
        foreach ($this->mails() as $envelope) {
            $rows[] = $this->describe($envelope);
        }

        return $rows;
    }

    /**
     * Removes every failed mail from the failure transport (the admin has seen them and fixed the cause or accepts
     * the loss). Other failed messages (jobs) stay. Returns the number removed.
     */
    public function discardAll(): int
    {
        $removed = 0;
        foreach ($this->mails() as $envelope) {
            $this->failed->reject($envelope);
            ++$removed;
        }

        return $removed;
    }

    /** @return iterable<Envelope> */
    private function mails(): iterable
    {
        foreach ($this->failed->all(self::LIMIT) as $envelope) {
            if ($envelope->getMessage() instanceof SendEmailMessage) {
                yield $envelope;
            }
        }
    }

    /**
     * @return array{recipients: list<string>, subject: string, reason: string}
     */
    private function describe(Envelope $envelope): array
    {
        $message = $envelope->getMessage();
        \assert($message instanceof SendEmailMessage);

        $recipients = [];
        foreach ($message->getEnvelope()?->getRecipients() ?? [] as $address) {
            $recipients[] = $address->getAddress();
        }
        $mail = $message->getMessage();
        if ($recipients === [] && $mail instanceof Email) {
            foreach ($mail->getTo() as $address) {
                $recipients[] = $address->getAddress();
            }
        }

        $stamp = $envelope->last(ErrorDetailsStamp::class);
        $reason = $stamp instanceof ErrorDetailsStamp ? trim($stamp->getExceptionMessage()) : '';

        return [
            'recipients' => $recipients,
            'subject' => $mail instanceof Email ? (string) $mail->getSubject() : '',
            'reason' => mb_substr($reason, 0, 300),
        ];
    }
}
