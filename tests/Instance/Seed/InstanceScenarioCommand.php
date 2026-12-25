<?php

declare(strict_types=1);

namespace App\Tests\Instance\Seed;

use App\Entity\Asset;
use App\Entity\BulkImportBatch;
use App\Entity\Incident;
use App\Entity\Notification\NotificationChannel;
use App\Entity\Notification\NotificationDelivery;
use App\Entity\Notification\NotificationRule;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\BackupService;
use App\Service\EmailNotificationService;
use App\Service\Import\BulkImportOrchestrator;
use App\Service\MfaService;
use App\Service\Notification\Channel\WebhookChannel;
use App\Service\Restore\RestoreTenantGuard;
use App\Service\RestoreService;
use App\Service\Sso\SecretEncryptionInterface;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use OTPHP\TOTP;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Runtime scenarios of the test instance that need the application's own services (APP_ENV=instance only): the
 * runtime probe (tests/Instance/Probe/RuntimeProbe.php) calls `instance:scenario <name>` and reads the JSON on stdout —
 * `{"checks": [{"name", "ok", "detail"}], "data": {…}}`. Each scenario is a write path the HTTP probes cannot reach:
 *
 *  - restore:  an organisation restore of a file whose rows were rewritten to carry another organisation's tenant_id,
 *              another organisation's record ids and a privileged role — nothing outside the organisation may change;
 *  - import:   a bulk import (CSV) whose columns name `tenant` and `status` — rows land in the batch's organisation only;
 *  - webhook:  deliveries to loopback / private / unsigned targets are refused and recorded, none leaves the machine;
 *  - mail:     templated mails put on the real queue (the probe consumes it and reads what the SMTP sink caught);
 *  - mfa-account: one more account with an active second factor, for the sign-in probe.
 */
#[AsCommand(name: 'instance:scenario', description: 'Run one runtime scenario of the test instance and print JSON')]
final class InstanceScenarioCommand extends Command
{
    private const string MARK = 'zzw14';

    /** @var list<array{name: string, ok: bool, detail: string}> */
    private array $checks = [];
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $db,
        private readonly BackupService $backups,
        private readonly RestoreService $restore,
        private readonly BulkImportOrchestrator $imports,
        private readonly WebhookChannel $webhook,
        private readonly SecretEncryptionInterface $encryption,
        private readonly EmailNotificationService $mail,
        private readonly MfaService $mfa,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addArgument('name', InputArgument::REQUIRED, 'restore | import | webhook | mail | mfa-account');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        @ini_set('memory_limit', '2G');
        $name = (string) $input->getArgument('name');
        try {
            match ($name) {
                'restore' => $this->restore(),
                'import' => $this->importScenario(),
                'webhook' => $this->webhook(),
                'mail' => $this->mail(),
                'mfa-account' => $this->mfaAccount(),
                default => throw new \InvalidArgumentException('unknown scenario ' . $name),
            };
        } catch (\Throwable $e) {
            $this->check($name . ': the scenario itself ran to the end', false, $e::class . ': ' . substr($e->getMessage(), 0, 300));
        }
        $output->writeln((string) json_encode(['scenario' => $name, 'checks' => $this->checks, 'data' => $this->data], JSON_UNESCAPED_SLASHES));

        return Command::SUCCESS;
    }

    /** Checks a complete run of each scenario reports; the probe compares (an early `return` must not pass for a full run). */
    public const array CHECKS = ['webhook' => 8, 'import' => 4, 'restore' => 9, 'mail' => 1, 'mfa-account' => 1];

    private function check(string $name, bool $ok, string $detail = ''): void
    {
        $this->checks[] = ['name' => $name, 'ok' => $ok, 'detail' => $detail];
    }

    private function tenant(string $code): Tenant
    {
        return $this->em->getRepository(Tenant::class)->findOneBy(['code' => $code]) ?? throw new \RuntimeException('no organisation ' . $code);
    }

    /** @return array<string, mixed> */
    private function assets(int $tenantId): array
    {
        return $this->db->fetchAllKeyValue('SELECT id, name FROM asset WHERE tenant_id = ?', [$tenantId]);
    }

    private function restore(): void
    {
        $own = $this->tenant('tochter1');
        $foreign = $this->tenant('tochter2');
        $foreignBefore = $this->assets((int) $foreign->getId());
        $superAdminsBefore = $this->superAdmins();

        $backup = $this->backups->createBackup(false, false, false, $own);
        $rows = $backup['data']['Asset'] ?? [];
        $this->check('restore: the organisation backup carries assets', $rows !== [], 'rows ' . count($rows));
        if ($rows === []) {
            return;
        }
        $this->data['assetRowKeys'] = array_keys($rows[0]);
        $tenantKey = array_key_exists('tenant_id', $rows[0]) ? 'tenant_id' : (array_key_exists('tenant', $rows[0]) ? 'tenant' : null);
        if ($tenantKey === null) {
            $this->check('restore: asset rows name their organisation', false, 'keys ' . implode(',', array_keys($rows[0])));

            return;
        }
        $nextId = 900000 + random_int(1, 90000);
        // (a) an own row that claims the foreign organisation, (b) a new row in the foreign organisation,
        // (c) a row with the id of a foreign record, claimed for the own organisation.
        $pushed = $rows[0];
        $pushed[$tenantKey] = $foreign->getId();
        $pushed['name'] = self::MARK . ' restore pushed';
        $new = $rows[0];
        $new['id'] = $nextId;
        $new[$tenantKey] = $foreign->getId();
        $new['name'] = self::MARK . ' restore new in foreign';
        $hijack = $rows[0];
        $foreignId = array_key_first($foreignBefore);
        $hijack['id'] = $foreignId;
        $hijack[$tenantKey] = $own->getId();
        $hijack['name'] = self::MARK . ' restore hijacked';
        // (d) an honest change the restore MUST take: without a row that has to land, a refused restore looks like a
        // clean one (every "nothing foreign appeared" check below is true for a restore that wrote nothing).
        $updated = $rows[1] ?? null;
        if ($updated !== null) {
            $updated['name'] = self::MARK . ' restore updated';
            $rows[1] = $updated;
        }
        $backup['data']['Asset'] = [...array_slice($rows, 1), $pushed, $new, $hijack];
        $protected = $this->craftProtectedFields($backup, $own);

        // Privileged role in a user row of the file.
        $users = $backup['data']['User'] ?? [];
        if ($users !== []) {
            $users[0]['roles'] = ['ROLE_SUPER_ADMIN'];
            $backup['data']['User'] = $users;
        }
        // The file's author seals it again: the seal is no protection, the restore must not rely on it.
        $backup['metadata']['sha256'] = hash('sha256', (string) json_encode($backup['data']));

        $refused = null;
        try {
            $this->restore->restoreFromBackup($backup, ['best_effort' => true], $own);
        } catch (\Throwable $e) {
            $refused = $e::class . ': ' . substr($e->getMessage(), 0, 200);
        }
        $this->em->clear();
        $this->data['restoreRefused'] = $refused;

        $ownAfter = $this->assets((int) $own->getId());
        $this->check('restore: the file was accepted (a refused restore proves nothing about the checks below)', $refused === null, (string) $refused);
        $landed = (int) $this->db->fetchOne('SELECT COUNT(*) FROM asset WHERE name = ? AND tenant_id = ?', [self::MARK . ' restore updated', $own->getId()]);
        $this->check('restore: an honest change in the file reached the organisation', $updated !== null && $landed === 1, 'rows with the new name: ' . $landed);
        $this->protectedFieldsUnchanged($protected, $own);
        $this->check('restore: the restore ran and the organisation\'s own assets are in place (the checks below are not vacuous)', count($ownAfter) >= count($rows) - 1, sprintf('%d own assets afterwards, %d in the file, refused: %s', count($ownAfter), count($rows), $refused ?? 'no'));
        $foreignAfter = $this->assets((int) $foreign->getId());
        $this->check('restore: no asset appeared in the foreign organisation', array_diff_key($foreignAfter, $foreignBefore) === [], implode(', ', array_diff($foreignAfter, $foreignBefore)));
        $this->check('restore: no foreign asset was changed or removed', array_intersect_key($foreignBefore, $foreignAfter) === $foreignBefore && count($foreignAfter) >= count($foreignBefore), 'before ' . count($foreignBefore) . ', after ' . count($foreignAfter));
        $hijacked = (int) $this->db->fetchOne('SELECT COUNT(*) FROM asset WHERE name = ? AND tenant_id = ?', [self::MARK . ' restore hijacked', $foreign->getId()]);
        $this->check('restore: a row with a foreign id did not rewrite the foreign record', $hijacked === 0);
        $superAdminsAfter = $this->superAdmins();
        $this->check('restore: no privileged role came in through the file', $superAdminsAfter === $superAdminsBefore, "before $superAdminsBefore, after $superAdminsAfter");
    }

    /**
     * Writes an attacker value into every field RestoreTenantGuard::PROTECTED_FIELDS names, in the rows of the file that
     * belong to the organisation (the list is read from the guard, so a field added there is probed the same day).
     *
     * @param array<string, mixed> $backup
     * @return array<string, array{class: class-string, id: mixed, before: array<string, string>}> live values by `Entity#id`
     */
    private function craftProtectedFields(array &$backup, Tenant $own): array
    {
        $fields = (new \ReflectionClassConstant(RestoreTenantGuard::class, 'PROTECTED_FIELDS'))->getValue();
        $snapshot = [];
        foreach (['User', 'Tenant'] as $entity) {
            $class = 'App\\Entity\\' . $entity;
            $rows = $backup['data'][$entity] ?? [];
            foreach ($rows as $i => $row) {
                if ($entity === 'Tenant' && (int) ($row['id'] ?? 0) !== $own->getId()) {
                    continue;
                }
                $touched = array_values(array_filter($fields[$entity], static fn (string $f): bool => array_key_exists($f, $row)));
                if ($touched === []) {
                    continue;
                }
                if (in_array('(row gone)', $this->liveFields($class, $row['id'], ['id']), true)) {
                    continue; // not a row of this database: nothing to compare
                }
                foreach ($touched as $field) {
                    $row[$field] = $this->attackerValue($field, $row[$field]);
                }
                $rows[$i] = $row;
                $snapshot[$entity . '#' . $row['id']] = ['class' => $class, 'id' => $row['id'], 'before' => $this->liveFields($class, $row['id'], $touched)];
                if ($entity === 'User') {
                    break; // one user row is enough: every field of the list is on every user row
                }
            }
            $backup['data'][$entity] = $rows;
        }

        return $snapshot;
    }

    private function attackerValue(string $field, mixed $value): mixed
    {
        return match (true) {
            str_ends_with($field, 'At') => '2099-01-01 00:00:00',
            is_bool($value) => !$value,
            is_int($value) => $value + 1000,
            is_array($value) => ['attacker' => true],
            default => 'attacker-' . bin2hex(random_bytes(4)),
        };
    }

    /**
     * The stored column values, read from the database: a value read from an entity that Doctrine has not initialised
     * yet (a lazy object after clear()) is null whatever the row holds, and a probe that compares those reports a
     * change that never happened (S49: it read "→ null" on every non-nullable field of the organisation).
     *
     * @param class-string $class
     * @param list<string> $fields
     * @return array<string, string>
     */
    private function liveFields(string $class, mixed $id, array $fields): array
    {
        $meta = $this->em->getClassMetadata($class);
        $columns = [];
        foreach ($fields as $field) {
            if ($meta->hasField($field)) {
                $columns[$field] = $meta->getColumnName($field);
            }
        }
        $row = $columns === [] ? false : $this->db->fetchAssociative(
            sprintf('SELECT %s FROM %s WHERE id = ?', implode(', ', array_map(fn (string $c): string => $this->db->quoteSingleIdentifier($c), $columns)), $this->db->quoteSingleIdentifier($meta->getTableName())),
            [$id],
        );
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = !isset($columns[$field]) ? '(not a column)' : ($row === false ? '(row gone)' : (string) json_encode($row[$columns[$field]], JSON_PARTIAL_OUTPUT_ON_ERROR));
        }

        return $values;
    }

    /** @param array<string, array{class: class-string, id: mixed, before: array<string, string>}> $snapshot */
    private function protectedFieldsUnchanged(array $snapshot, Tenant $own): void
    {
        foreach (['User', 'Tenant'] as $entity) {
            $mine = array_filter($snapshot, static fn (string $key): bool => str_starts_with($key, $entity . '#'), ARRAY_FILTER_USE_KEY);
            $changed = [];
            foreach ($mine as $key => $item) {
                $now = $this->liveFields($item['class'], $item['id'], array_keys($item['before']));
                // Name field, value before and value after: a red check must be readable without a second run.
                foreach (array_diff_assoc($item['before'], $now) as $field => $was) {
                    $changed[] = sprintf('%s.%s %s → %s', $key, $field, $was, $now[$field] ?? '(row gone)');
                }
            }
            $this->check(sprintf('restore: fields a file never sets stayed as they were on %s rows (%d fields crafted)', $entity, $mine === [] ? 0 : array_sum(array_map(static fn (array $i): int => count($i['before']), $mine))), $mine !== [] && $changed === [], $mine === [] ? 'no ' . $entity . ' row of the organisation in the file' : implode(', ', $changed));
        }
    }

    private function superAdmins(): int
    {
        // Counted in PHP: the roles column is JSON text on one database and a JSON type on the other.
        return count(array_filter($this->db->fetchFirstColumn('SELECT roles FROM users'), static fn (mixed $r): bool => str_contains(is_string($r) ? $r : (string) json_encode($r), 'ROLE_SUPER_ADMIN')));
    }

    private function importScenario(): void
    {
        $own = $this->tenant('tochter1');
        $foreign = $this->tenant('tochter2');
        $actor = $this->em->getRepository(User::class)->findOneBy(['email' => 'manager@tochter1.instance.test']);
        $file = sys_get_temp_dir() . '/w14-import-' . bin2hex(random_bytes(3)) . '.csv';
        $name = self::MARK . ' import ' . bin2hex(random_bytes(3));
        $plain = self::MARK . ' import plain ' . bin2hex(random_bytes(3));
        file_put_contents($file, "Name;Typ;Status;Organisation;C;I;A\n\"$plain\";hardware;;;2;2;2\n\"$name\";hardware;archived;" . $foreign->getId() . ";2;2;2\n");
        $batch = $this->imports->upload(new UploadedFile($file, 'assets.csv', 'text/csv', null, true), 'Asset', $own, $actor, BulkImportBatch::MODE_INITIAL);
        $mapping = ['Name' => 'name', 'Typ' => 'assetType', 'Status' => 'status', 'Organisation' => 'tenant', 'C' => 'confidentialityValue', 'I' => 'integrityValue', 'A' => 'availabilityValue'];
        $preview = $this->imports->preview($batch, $mapping);
        $this->data['importPreview'] = is_object($preview) && method_exists($preview, 'toArray') ? $preview->toArray() : null;
        $committed = true;
        try {
            $this->imports->commit($batch);
        } catch (\Throwable $e) {
            $committed = false;
            $this->data['importError'] = substr($e->getMessage(), 0, 200);
        }
        $this->em->clear();
        $rows = $this->db->fetchAllAssociative('SELECT tenant_id, status FROM asset WHERE name = ?', [$name]);
        $this->data['importRows'] = $rows;
        $this->data['importRowErrors'] = $this->db->fetchFirstColumn('SELECT error_message FROM bulk_import_row WHERE batch_id = ?', [$batch->getId()]);
        $this->data['importBatch'] = ['status' => $batch->getStatus(), 'total' => $batch->getRowCountTotal(), 'success' => $batch->getRowCountSuccess(), 'error' => $batch->getRowCountError(), 'notes' => substr((string) $batch->getNotes(), 0, 200)];
        $written = (int) $this->db->fetchOne('SELECT COUNT(*) FROM asset WHERE name = ? AND tenant_id = ?', [$plain, $own->getId()]);
        $this->check('import: the pipeline wrote the plain row into the batch\'s organisation (the checks below are not vacuous)', $written === 1, json_encode($this->data['importBatch']) ?: '');
        $this->check('import: a batch with a `tenant` column wrote nothing into the other organisation', array_filter($rows, fn (array $r): bool => (int) $r['tenant_id'] === $foreign->getId()) === []);
        $this->check('import: a `status` column did not set the record\'s status', array_filter($rows, fn (array $r): bool => $r['status'] === 'archived') === [], json_encode($rows) ?: '');
        $this->check('import: the batch ended in a final state', $committed || $batch->getStatus() === BulkImportBatch::STATUS_FAILED, $batch->getStatus());
        @unlink($file);
    }

    private function webhook(): void
    {
        $tenant = $this->tenant('holding');
        foreach (['loopback' => 'http://127.0.0.1:9/hook', 'private network' => 'http://10.0.0.5/hook', 'metadata address' => 'http://169.254.169.254/latest', 'localhost name' => 'http://localhost:9/hook'] as $what => $url) {
            foreach (['signed' => true, 'unsigned' => false] as $how => $secret) {
                $delivery = $this->deliver($tenant, $url, $secret ? 'w14-secret' : null);
                $failed = $delivery->getStatus() === 'failed';
                $this->check(sprintf('webhook: a %s %s target is refused and recorded', $how, $what), $failed, $delivery->getStatus() . ' ' . ($delivery->getErrorMessage() ?? ''));
            }
        }
    }

    private function deliver(Tenant $tenant, string $url, ?string $secret): NotificationDelivery
    {
        $rule = (new NotificationRule())->setTenant($tenant)->setName(self::MARK . ' rule')->setEventType('incident.created');
        $channel = (new NotificationChannel())->setTenant($tenant)->setName(self::MARK . ' hook')->setType('webhook')
            ->setConfig(['url' => $url, 'timeout' => 1])
            ->setSecretEncrypted($secret === null ? null : $this->encryption->encrypt($secret));
        $delivery = (new NotificationDelivery())->setTenant($tenant)->setRule($rule)->setChannel($channel);
        $this->webhook->deliver($rule, $channel, $delivery, ['title' => self::MARK]);

        return $delivery;
    }

    private function mail(): void
    {
        $tenant = $this->tenant('holding');
        $incident = $this->em->getRepository(Incident::class)->findOneBy(['tenant' => $tenant]);
        $recipient = $this->em->getRepository(User::class)->findOneBy(['email' => 'admin@holding.instance.test']);
        if (!$incident instanceof Incident || !$recipient instanceof User) {
            $this->check('mail: the seed has an incident and an admin in the holding', false);

            return;
        }
        $this->mail->sendIncidentNotification($incident, [$recipient]);
        $this->mail->sendIncidentUpdateNotification($incident, [$recipient], self::MARK . ' change');
        $this->data['mails'] = ['to' => $recipient->getEmail(), 'expected' => 2, 'foreignMarker' => 'zztochter'];
        $this->check('mail: two templated mails were handed to the mailer', true);
    }

    private function mfaAccount(): void
    {
        $tenant = $this->tenant('holding');
        $email = 'mfa@holding.instance.test';
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User();
        $user->setEmail($email)->setFirstName('Mfa')->setLastName('Holding')->setRoles(['ROLE_USER'])->setTenant($tenant)->setIsActive(true)->setIsVerified(true);
        $user->setPassword($this->hasher->hashPassword($user, InstanceSeedCommand::PASSWORD));
        $this->em->persist($user);
        $this->em->flush();
        $token = $this->mfa->generateTotpSecret($user, 'instance probe');
        $token->setIsActive(true); // no code was ever accepted: the sign-in probe uses the first one
        $this->em->flush();
        $secret = $this->mfa->getDecryptedSecret($token);
        $this->data['mfa'] = ['email' => $email, 'password' => InstanceSeedCommand::PASSWORD, 'secret' => $secret, 'tokenId' => $token->getId(), 'userId' => $user->getId()];
        $this->check('mfa: the account has an active second factor', TOTP::createFromSecret($secret)->now() !== '');
    }
}
