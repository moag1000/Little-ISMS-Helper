<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S46 / AL-18: the audit log never carries a secret value — not at the top level and not inside a nested
 * structure (a JSON setting block, an encrypted client secret), whatever the field is called.
 */
final class AuditLoggerSecretMaskingTest extends KernelTestCase
{
    #[Test]
    public function secretsAreMaskedAtEveryDepthAndByTheirNames(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $marker = 'mask-probe-' . bin2hex(random_bytes(4));
        $container->get(AuditLogger::class)->logCustom(
            action: 'update',
            entityType: 'MaskProbe',
            entityId: 1,
            newValues: [
                'name' => 'visible',
                'clientSecretEncrypted' => 'CIPHER-1',
                'apiKey' => 'KEY-2',
                'settings' => ['ai' => ['api_key' => 'KEY-3', 'model' => 'm'], 'webhookUrl' => 'https://x.example/h?t=4'],
                'author' => 'Jane',
            ],
            description: $marker,
        );

        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        $stored = (string) $connection->fetchOne('SELECT new_values FROM audit_log WHERE description = ?', [$marker]);
        $connection->executeStatement('DELETE FROM audit_log WHERE description = ?', [$marker]);

        foreach (['CIPHER-1', 'KEY-2', 'KEY-3', 'x.example'] as $secret) {
            self::assertStringNotContainsString($secret, $stored);
        }
        self::assertStringContainsString('visible', $stored);
        self::assertStringContainsString('Jane', $stored, 'an author is not a secret');
        self::assertStringContainsString('model', $stored, 'the rest of the nested block stays readable');
    }

    /** S46 / AL-19: contact fields of a record marked #[PersonalDataResource(fields: …)] stay out of the log. */
    #[Test]
    public function markedPersonalFieldsOfAnAutoAuditedRecordAreRedacted(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        $marker = 'pii-probe-' . bin2hex(random_bytes(4));
        $container->get(AuditLogger::class)->logCustom(
            action: 'update',
            entityType: 'Supplier',
            entityId: 1,
            newValues: ['name' => 'Acme', 'email' => 'jane@acme.example', 'phone' => '+49 123', 'status' => 'active'],
            description: $marker,
        );
        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        $stored = (string) $connection->fetchOne('SELECT new_values FROM audit_log WHERE description = ?', [$marker]);
        $connection->executeStatement('DELETE FROM audit_log WHERE description = ?', [$marker]);

        self::assertStringNotContainsString('jane@acme.example', $stored);
        self::assertStringNotContainsString('+49 123', $stored);
        self::assertStringContainsString('Acme', $stored, 'the business name stays readable');
    }
}
