<?php

declare(strict_types=1);

namespace App\Service\Notification\Channel;

use App\Entity\Notification\NotificationChannel;
use App\Entity\Notification\NotificationDelivery;
use App\Entity\Notification\NotificationRule;
use App\Service\Sso\SecretEncryptionInterface;
use App\Validator\Constraint\NoInternalIp;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\Validator\Validator\ValidatorInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use App\Http\UserUrlHttpClient;

/**
 * Delivers notifications via HTTP POST webhook.
 *
 * Channel config keys:
 *   url:        string — target webhook URL (REQUIRED)
 *   timeout:    int    — request timeout in seconds, 1–5 (default and ceiling: 5)
 *
 * HMAC-SHA256 signature is computed over the JSON payload using the channel
 * secret (stored encrypted in secretEncrypted). Sent as
 * X-Signature: sha256=<hex-digest>. A channel without secret delivers nothing
 * (notification.error.webhook_no_secret); the channel form requires one.
 *
 * Every delivery carries an event id (header `X-Event-Id` and `event_id` in the signed
 * body) so a receiver can drop a repeat (S37b, N5).
 *
 * SSRF-protection: target URL is validated against NoInternalIp constraint
 * before every request. Refuses to fire if URL resolves to private/reserved IP.
 */
class WebhookChannel
{
    public const int MAX_TIMEOUT_SECONDS = 5;

    /** 1…MAX_TIMEOUT_SECONDS, default the maximum: a slow receiver must not hold a worker. */
    public static function clampTimeout(mixed $configured): int
    {
        $seconds = is_numeric($configured) ? (int) $configured : self::MAX_TIMEOUT_SECONDS;

        return max(1, min(self::MAX_TIMEOUT_SECONDS, $seconds));
    }

    public function __construct(
        private readonly UserUrlHttpClient $httpClient,
        private readonly SecretEncryptionInterface $encryption,
        private readonly ValidatorInterface $validator,
    ) {
    }

    /**
     * @param array<string, mixed> $entityState
     */
    public function deliver(
        NotificationRule $rule,
        NotificationChannel $channel,
        NotificationDelivery $delivery,
        array $entityState,
    ): void {
        $config  = $channel->getConfig();
        $url     = (string) ($config['url'] ?? '');
        $timeout = self::clampTimeout($config['timeout'] ?? null);

        if ($url === '') {
            $delivery->markFailed('notification.error.webhook_internal_ip', []);
            return;
        }

        // SSRF guard — validate URL before resolving
        $violations = $this->validator->validate($url, [new NoInternalIp()]);
        if (count($violations) > 0) {
            $delivery->markFailed('notification.error.webhook_internal_ip', ['url' => $url]);
            return;
        }

        // A repeated delivery keeps its event id, so the receiver can recognise it as the same event.
        $previousId = $delivery->getResponsePayload()['event_id'] ?? null;
        $eventId = is_string($previousId) && $previousId !== '' ? $previousId : self::newEventId();
        $payload = json_encode([
            'event_id'     => $eventId,
            'event_type'   => $rule->getEventType(),
            'rule_name'    => $rule->getName(),
            'entity_state' => $entityState,
            'delivered_at' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
        ], JSON_THROW_ON_ERROR);

        // Unsigned deliveries are refused (S16): without the HMAC the receiver cannot
        // tell our notification from a forged one that triggers its automation.
        $encryptedSecret = $channel->getSecretEncrypted();
        $plainSecret = $encryptedSecret !== null ? $this->encryption->decrypt($encryptedSecret) : null;
        if ($plainSecret === null || $plainSecret === '') {
            $delivery->markFailed('notification.error.webhook_no_secret', ['url' => $url]);
            return;
        }
        $headers = [
            'Content-Type' => 'application/json',
            'X-Signature' => 'sha256=' . hash_hmac('sha256', $payload, $plainSecret),
            'X-Event-Id' => $eventId,
        ];

        try {
            $response = $this->httpClient->request('POST', $url, [
                'headers' => $headers,
                'body'    => $payload,
                'timeout' => $timeout,
                // NoInternalIp checked the configured URL only; a redirect
                // (302 → http://169.254.169.254/…) would carry the POST past it.
                'max_redirects' => 0,
            ]);

            $statusCode = $response->getStatusCode();

            if ($statusCode >= 200 && $statusCode < 300) {
                $delivery->markSent(['status_code' => $statusCode, 'url' => $url, 'event_id' => $eventId]);
            } elseif ($statusCode >= 500 || $statusCode === 408 || $statusCode === 429) {
                $delivery->markRetryable(
                    sprintf('Webhook returned HTTP %d', $statusCode),
                    ['status_code' => $statusCode, 'url' => $url, 'event_id' => $eventId],
                    $entityState,
                );
            } else {
                $delivery->markFailed(
                    sprintf('Webhook returned HTTP %d', $statusCode),
                    ['status_code' => $statusCode, 'url' => $url, 'event_id' => $eventId],
                );
            }
        } catch (ExceptionInterface | TransportException $e) {
            $delivery->markRetryable($e->getMessage(), ['url' => $url, 'event_id' => $eventId], $entityState);
        }
    }

    /** UUID v4 (random). */
    private static function newEventId(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
