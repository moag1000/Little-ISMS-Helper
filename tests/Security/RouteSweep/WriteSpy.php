<?php

declare(strict_types=1);

namespace App\Tests\Security\RouteSweep;

use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\EventListener\IsCsrfTokenValidAttributeListener;

/**
 * What a call to a route wrote, seen two ways: the ORM's onFlush (inserts, updates, deletes by class) and the SQL
 * statements the connection ran (DQL UPDATE/DELETE, DBAL, `INSERT IGNORE`, `REPLACE`, `TRUNCATE`, a CTE that
 * writes — the ORM never sees these). Shared by the T4/R1 router sweeps.
 *
 * R1 (T5 of the ninth assessment): the audit log is no blanket exception any more. A call that *refuses* (a write
 * verb without or with a wrong right) may leave its audit entry; a GET never writes one — a page view that writes
 * an audit row of a *data change* (create/update/delete/…) is a write on a GET. What stays allowed on a GET is the
 * read trail the audit log exists for: `view` and `export` entries (ISO 27001 A.8.15, an export or the view of a
 * sensitive record is logged by design). The statement of such an entry is not counted either; the classification
 * is by the entity's action, so an audit write by DBAL only would be missed (the audit logger persists through the ORM).
 */
final class WriteSpy
{
    /**
     * Tables a call may write by design, with the reason: nothing in them comes from the request.
     *
     * @var array<string, string>
     */
    public const array ALLOWED_TABLES = [
        'sessions' => 'the session the call runs in',
        'messenger_messages' => 'queued mail of the call',
        'recurring_duty' => 'RecurringDutyCatalog seeds the next due date of each norm duty once per organisation',
        'alva_hint_render_count' => 'counts how often a hint was shown, so it fades after a few views',
    ];

    /**
     * Audit actions a GET may write: the read trail (`view`, `export*`, `*.export`), security events of the call itself
     * (`field.access.denied`, `login_*`) and the Alva hint counter (an allowed GET write).
     */
    private const string READ_AUDIT_ACTION = '/^(view|export|login_|field\.access\.|alva_hint_|[\w.]*\.export$)/';

    /** A statement that changes rows (leading comments and a `WITH` prefix allowed). */
    private const string WRITING_SQL = '/^(?:\/\*.*?\*\/\s*)*(?:WITH\b.*?\)\s*)?(?:INSERT\s+(?:IGNORE\s+)?INTO|REPLACE\s+INTO|UPDATE(?:\s+ONLY)?|DELETE\s+FROM|TRUNCATE(?:\s+TABLE)?|MERGE\s+INTO)\s+[`"\[]?(?:\w+[`"\]]?\.[`"\[]?)?(\w+)/is';

    /** @var list<string> */
    private array $written = [];

    /** @var array<string, true> tables whose only UPDATEs were type-only changes / tables with a real change */
    private array $noOpTables = [];
    private array $changedTables = [];

    /** @var array<string, int> statements per connection that belong to earlier calls */
    private array $skip = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly object $queries,
    ) {
    }

    public function attach(): void
    {
        $this->em->getEventManager()->addEventListener([Events::onFlush], $this);
    }

    public function detach(): void
    {
        $this->em->getEventManager()->removeEventListener([Events::onFlush], $this);
    }

    public function clear(): void
    {
        $this->written = [];
        $this->noOpTables = [];
        $this->changedTables = [];
        $this->skip = [];
        foreach ($this->queries->getData() as $name => $connectionQueries) {
            $this->skip[$name] = \count($connectionQueries);
        }
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $uow = $args->getObjectManager()->getUnitOfWork();
        foreach ([
            'insert' => $uow->getScheduledEntityInsertions(),
            'update' => $uow->getScheduledEntityUpdates(),
            'delete' => $uow->getScheduledEntityDeletions(),
        ] as $kind => $entities) {
            foreach ($entities as $entity) {
                $table = $args->getObjectManager()->getClassMetadata($entity::class)->getTableName();
                if ($kind === 'update' && self::isNoOpUpdate($uow->getEntityChangeSet($entity))) {
                    $this->noOpTables[$table] = true;
                    continue;
                }
                $this->changedTables[$table] = true;
                if ($entity instanceof AuditLog) {
                    $this->written[] = $kind . ' AuditLog [audit_log:' . $entity->getAction() . ']';
                    continue;
                }
                $this->written[] = $kind . ' ' . (new \ReflectionClass($entity))->getShortName();
            }
        }
    }

    /**
     * A change set whose values only differ in type (`int 0` read from a PostgreSQL bigint, `'0'` in the entity): the
     * UPDATE it causes writes the same value. MySQL (CI) returns strings, so this only matters where PDO returns ints.
     *
     * @param array<string, array{mixed, mixed}> $changes
     */
    private static function isNoOpUpdate(array $changes): bool
    {
        foreach ($changes as [$old, $new]) {
            if (!is_scalar($old) || !is_scalar($new) || (string) $old !== (string) $new) {
                return false;
            }
        }

        return $changes !== [];
    }

    /**
     * What the call wrote beyond the allowed tables.
     *
     * @return list<string>
     */
    public function writes(string $verb): array
    {
        $writes = $this->written;
        foreach ($this->queries->getData() as $name => $connectionQueries) {
            foreach (\array_slice($connectionQueries, $this->skip[$name] ?? 0) as $query) {
                $sql = trim((string) ($query['sql'] ?? ''));
                if (self::statementTable($sql) !== null) {
                    $writes[] = 'sql ' . strtok($sql, "\n");
                }
            }
        }

        $kept = [];
        foreach ($writes as $write) {
            $table = str_starts_with($write, 'sql ') ? self::statementTable(substr($write, 4)) : null;
            if ($table !== null && isset(self::ALLOWED_TABLES[$table])) {
                continue;
            }
            if ($table !== null && isset($this->noOpTables[$table]) && !isset($this->changedTables[$table]) && str_starts_with(strtoupper(substr($write, 4)), 'UPDATE')) {
                continue;
            }
            if ($table === 'system_settings' && str_contains($write, "category = 'audit_log'")) {
                continue; // the chain's head mark, written with every audit entry (S46)
            }
            if ($table === 'audit_log') {
                continue; // judged by the entity's action below (a write verb may leave the audit entry of a refused call)
            }
            if (preg_match('/\[audit_log:(.*)\]$/', $write, $m) === 1 && ($verb !== 'GET' || preg_match(self::READ_AUDIT_ACTION, $m[1]) === 1)) {
                continue;
            }
            $kept[] = substr($write, 0, 140);
        }

        return array_values(array_unique($kept));
    }

    /** The table a writing statement changes, or null when it only reads. */
    public static function statementTable(string $sql): ?string
    {
        return preg_match(self::WRITING_SQL, ltrim($sql), $m) === 1 ? strtolower($m[1]) : null;
    }

    /**
     * Takes the CSRF attribute check out of the request cycle: a write route then reaches its role check and its
     * action, which is what the role and foreign-record sweeps ask. Only for routes that are *expected to refuse*;
     * a route that is allowed to run is never called with the check off.
     */
    public static function disableCsrfAttribute(ContainerInterface $container): void
    {
        $dispatcher = $container->get('event_dispatcher');
        foreach ($dispatcher->getListeners(KernelEvents::CONTROLLER_ARGUMENTS) as $listener) {
            if (is_array($listener) && $listener[0] instanceof IsCsrfTokenValidAttributeListener) {
                $dispatcher->removeListener(KernelEvents::CONTROLLER_ARGUMENTS, $listener);
            }
        }
    }
}
