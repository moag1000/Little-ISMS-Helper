<?php

declare(strict_types=1);

namespace App\Tests\EventSubscriber;

use App\Entity\Asset;
use App\EventSubscriber\AuditLogSubscriber;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The values captured in preUpdate reach the entry written in postUpdate — and only for the
 * same object. Keyed by object id or hash, an update whose postUpdate never came (failed flush)
 * would hand its values to a later object that gets the freed id.
 */
final class AuditLogSubscriberTest extends TestCase
{
    #[Test]
    public function updateEntryCarriesTheValuesCapturedBeforeTheUpdate(): void
    {
        $logger = self::logger();
        $subscriber = new AuditLogSubscriber($logger);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('isOpen')->willReturn(true);
        $asset = new Asset();
        $changeSet = ['name' => ['alt', 'neu']];

        $subscriber->preUpdate(new PreUpdateEventArgs($asset, $em, $changeSet));
        $subscriber->postUpdate(new PostUpdateEventArgs($asset, $em));
        $subscriber->postUpdate(new PostUpdateEventArgs($asset, $em)); // consumed: no second entry
        self::assertSame([], $logger->updates, 'written after the flush, not inside it (S50)');
        $subscriber->postFlush(new PostFlushEventArgs($em));

        self::assertSame([['Asset', null, ['name' => 'alt'], ['name' => 'neu'], 'Asset updated']], $logger->updates);
    }

    #[Test]
    public function capturedValuesDoNotPassToALaterObject(): void
    {
        $logger = self::logger();
        $subscriber = new AuditLogSubscriber($logger);
        $em = $this->createStub(EntityManagerInterface::class);

        // preUpdate without postUpdate (the flush failed), then the entity is gone.
        $changeSet = ['name' => ['alt', 'neu']];
        $record = new \stdClass(); // no children: the next object takes its freed id
        $freedId = spl_object_id($record);
        $subscriber->preUpdate(new PreUpdateEventArgs($record, $em, $changeSet));
        unset($record);

        $later = new \stdClass();
        self::assertSame($freedId, spl_object_id($later), 'precondition: the object id is reused');
        $subscriber->postUpdate(new PostUpdateEventArgs($later, $em));
        $subscriber->postFlush(new PostFlushEventArgs($em));

        self::assertSame([], $logger->updates);
    }

    private static function logger(): RecordingAuditLogger
    {
        return new RecordingAuditLogger();
    }
}

/**
 * A hand-written fake: a PHPUnit mock records its call arguments and would keep the
 * record alive, so its object id would never be freed.
 */
final class RecordingAuditLogger extends AuditLogger
{
    /** @var list<array{string, ?int, array<string, mixed>, array<string, mixed>, ?string}> */
    public array $updates = [];

    public function __construct()
    {
    }

    public function batched(callable $work): void
    {
        $work();
    }

    public function getEntityTypeName(object $entity): string
    {
        return 'Asset';
    }

    public function aboutRecord(object $record, callable $callback): mixed
    {
        return $callback();
    }

    public function logUpdate(
        string $entityType,
        ?int $entityId,
        array $oldValues,
        array $newValues,
        ?string $description = null,
    ): void {
        $this->updates[] = [$entityType, $entityId, $oldValues, $newValues, $description];
    }
}
