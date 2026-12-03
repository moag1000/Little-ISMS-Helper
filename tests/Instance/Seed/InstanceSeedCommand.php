<?php

declare(strict_types=1);

namespace App\Tests\Instance\Seed;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\Entity\Tenant;
use App\Entity\User;
use App\Mcp\McpSettings;
use App\Repository\SystemSettingsRepository;
use App\Service\ApiTokenManager;
use App\Tests\Contract\Support\ContractRecordFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fills the test instance (APP_ENV=instance): a holding with two subsidiaries, one account and two API tokens
 * (read, write) per role in every organisation, and records of EVERY tenant-owned entity — core modules in
 * realistic quantities, the rest at a base quantity — so each module, deadline source and list has rows.
 *
 * Writes var/instance/{accounts,operations,records}.json for the probes (tests/Instance/Probe, browser/).
 * Records are built by {@see ContractRecordFactory} (the contract tests' generic builder: a new entity is covered
 * the day it exists) and then given owners, spread dates and a per-organisation marker in their name.
 */
#[AsCommand(name: 'instance:seed', description: 'Fill the test instance with organisations, accounts, tokens and records of every module')]
final class InstanceSeedCommand extends Command
{
    public const string PASSWORD = 'Instance-Probe-2026!';

    /** Role → account slug. One account per role and organisation: slug@<tenant>.instance.test. */
    public const array ROLES = [
        'ROLE_USER' => 'user',
        'ROLE_AUDITOR' => 'auditor',
        'ROLE_MANAGER' => 'manager',
        'ROLE_ADMIN' => 'admin',
        'ROLE_SUPER_ADMIN' => 'super-admin',
        'ROLE_DPO' => 'dpo',
        'ROLE_CISO' => 'ciso',
        'ROLE_ISB' => 'isb',
        'ROLE_RISK_MANAGER' => 'risk-manager',
        'ROLE_COMPLIANCE_MANAGER' => 'compliance-manager',
        'ROLE_BCM_OFFICER' => 'bcm-officer',
        'ROLE_TOP_MGMT' => 'top-mgmt',
        'ROLE_GROUP_CISO' => 'group-ciso',
        'ROLE_KONZERN_AUDITOR' => 'konzern-auditor',
        'ROLE_GROUP_BCM_OFFICER' => 'group-bcm-officer',
        'ROLE_FUNCTION_OWNER' => 'function-owner',
    ];

    /** organisation code → [name, share of the quantities] */
    private const array TENANTS = [
        'holding' => ['Instanz Holding AG', 0.5],
        'tochter1' => ['Instanz Tochter Eins GmbH', 0.3],
        'tochter2' => ['Instanz Tochter Zwei GmbH', 0.2],
    ];

    /** Quantities over all organisations, by entity short name; everything else gets BASE. */
    private const array QUANTITIES = [
        'Asset' => 2000,
        'Risk' => 500,
        'Incident' => 300,
        'Control' => 150,
        'Document' => 200,
        'Supplier' => 120,
        'Person' => 150,
        'Vulnerability' => 150,
        'Audit' => 40,
        'Training' => 60,
        'ChangeRequest' => 80,
        'Patch' => 100,
    ];
    private const int BASE = 24;

    /** One row per organisation (unique per tenant): a second one fails the unique index. */
    private const array ONE_PER_TENANT = [
        'DoraRegisterOfInformation', 'Nis2RegistrationProfile', 'GuidedTourStepOverride', 'NotificationTemplate',
        'SlaDeadlineMonitor', 'PlanningSettings', 'ReuseTrendSnapshot', 'RiskApprovalConfig', 'TenantBranding',
        'TisaxCrosswalkEntry', 'UnavailabilityCalendar', 'AssetSubType',
    ];

    /** Never built in bulk: identity, security and chained or derived records the application writes itself. */
    private const array SKIP = [
        'User', 'Tenant', 'ApiToken', 'AuditLog', 'SystemSettings', 'Role', 'Permission', 'UserSession',
        'ObligationNotice', 'MfaToken', 'LoginAttempt', 'WorkflowInstance',
    ];

    /** Date columns that mean "this record is over / hidden": left alone. */
    private const string END_STATE_FIELD = '/(deleted|archiv|closed|complet|resolved|expire|revoked|anonym|erased|finished|ended|signed)/i';

    /** @var array<string, string> class short name → reason it got no records */
    private array $skipped = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $registry,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly ApiTokenManager $tokens,
        private readonly McpSettings $mcp,
        private readonly SystemSettingsRepository $settings,
        private readonly ResourceMetadataCollectionFactoryInterface $resources,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->addOption('scale', null, InputOption::VALUE_REQUIRED, 'Multiplier for every quantity (0.05 for a quick local run)', '1')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Directory for the probe input files', 'var/instance');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $scale = max(0.01, (float) $input->getOption('scale'));
        $out = (string) $input->getOption('out');
        if (!is_dir($out)) {
            mkdir($out, 0775, true);
        }
        @ini_set('memory_limit', '2G');

        // Every role can work without enrolling a second factor; the instance has no inbox to read codes from.
        $this->settings->setSetting('security', 'mfa_required_roles', []);

        $io->section('Organisations, accounts, tokens');
        $tenantIds = $this->createTenants();
        $accounts = $this->createAccounts($tenantIds);
        file_put_contents($out . '/accounts.json', json_encode($accounts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $io->writeln(sprintf('%d accounts, %d tokens', count($accounts), count($accounts) * 2));

        $io->section('Records of every entity');
        $records = $this->createRecords($tenantIds, $scale, $io);
        file_put_contents($out . '/records.json', json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $io->section('API operations');
        $operations = $this->apiOperations();
        file_put_contents($out . '/operations.json', json_encode($operations, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $io->writeln(sprintf('%d operations of %d resources', count($operations), count(array_unique(array_column($operations, 'class')))));

        file_put_contents($out . '/seed-report.json', json_encode([
            'classes' => array_map(static fn (array $perTenant): int => array_sum(array_column($perTenant, 'count')), $records['classes']),
            'skipped' => $this->skipped,
        ], JSON_PRETTY_PRINT));
        if ($this->skipped !== []) {
            $io->warning(sprintf('%d entities got no records:', count($this->skipped)));
            foreach ($this->skipped as $class => $why) {
                $io->writeln(' - ' . $class . ': ' . $why);
            }
        }
        $io->success('Instance seeded. Accounts: ' . $out . '/accounts.json');

        return Command::SUCCESS;
    }

    /** @return array<string, int> code → id */
    private function createTenants(): array
    {
        $holding = null;
        $ids = [];
        foreach (self::TENANTS as $code => [$name]) {
            $tenant = $this->em->getRepository(Tenant::class)->findOneBy(['code' => $code]) ?? new Tenant();
            $tenant->setCode($code)->setName($name)->setIsActive(true);
            if ($code === 'holding') {
                $tenant->setIsCorporateParent(true);
                $holding = $tenant;
            } else {
                $tenant->setParent($holding);
            }
            $this->em->persist($tenant);
            $this->em->flush();
            $ids[$code] = (int) $tenant->getId();
            $this->mcp->setEnabled($tenant, true);
            $this->mcp->setWriteEnabled($tenant, true);
        }

        return $ids;
    }

    /**
     * @param array<string, int> $tenantIds
     * @return list<array<string, mixed>>
     */
    private function createAccounts(array $tenantIds): array
    {
        $accounts = [];
        foreach ($tenantIds as $code => $id) {
            foreach (self::ROLES as $role => $slug) {
                $tenant = $this->em->find(Tenant::class, $id);
                $email = $slug . '@' . $code . '.instance.test';
                $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]) ?? new User();
                $user->setEmail($email)->setFirstName(ucfirst($slug))->setLastName(ucfirst($code))
                    ->setRoles([$role])->setTenant($tenant)->setIsActive(true)->setIsVerified(true);
                $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
                $this->em->persist($user);
                $this->em->flush();
                $accounts[] = [
                    'tenant' => $code,
                    'role' => $role,
                    'slug' => $slug,
                    'email' => $email,
                    'password' => self::PASSWORD,
                    'userId' => (int) $user->getId(),
                    'readToken' => $this->tokens->mint($user, 'instance read', 30),
                    'writeToken' => $this->tokens->mint($user, 'instance write', 30, canWrite: true),
                ];
            }
        }

        return $accounts;
    }

    /**
     * @param array<string, int> $tenantIds
     * @return array{classes: array<string, array<string, array{count: int, first: int|null}>>, pool: array<string, array<string, int>>}
     */
    private function createRecords(array $tenantIds, float $scale, SymfonyStyle $io): array
    {
        $classes = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if ($meta->isMappedSuperclass || $meta->isEmbeddedClass || !$meta->hasAssociation('tenant')) {
                continue;
            }
            if (in_array($meta->getReflectionClass()->getShortName(), self::SKIP, true) || $meta->getReflectionClass()->isAbstract()) {
                continue;
            }
            $classes[$meta->getName()] = $meta->getReflectionClass()->getShortName();
        }
        ksort($classes);

        $records = ['classes' => [], 'pool' => []];
        foreach ($classes as $class => $short) {
            $total = in_array($short, self::ONE_PER_TENANT, true) ? 1 : (int) max(1, round((self::QUANTITIES[$short] ?? self::BASE) * $scale));
            try {
                $records['classes'][$short] = $this->fill($class, $short, $tenantIds, $total);
            } catch (\Throwable $e) {
                $this->skipped[$short] = substr($e::class . ': ' . $e->getMessage(), 0, 160);
                if (getenv('INSTANCE_DEBUG') !== false) {
                    $io->writeln($short . ': ' . $e);
                }
                $this->recover();
            }
        }
        $io->writeln(sprintf('%d entities with records, %d without', count($records['classes']), count($this->skipped)));

        // One spare record per API resource and role: the write probe may delete or change it without
        // touching what the other roles' probes read.
        foreach ($this->apiClasses() as $class) {
            $short = (new \ReflectionClass($class))->getShortName();
            if (isset($this->skipped[$short])) {
                continue;
            }
            // '@tochter2': the record a member of the sibling organisation tries to change.
            foreach ([...array_keys(self::ROLES), '@tochter2'] as $role) {
                try {
                    $factory = new ContractRecordFactory($this->em);
                    $code = $role === '@tochter2' ? 'tochter2' : 'holding';
                    $tenant = $this->em->find(Tenant::class, $tenantIds[$code]);
                    $spare = $factory->create($class, $tenant, 'zz' . $code . ' spare ' . $role);
                    $this->em->flush();
                    $records['pool'][$short][$role] = (int) $spare->getId();
                } catch (\Throwable) {
                    $this->recover();
                    break;
                }
            }
        }

        return $records;
    }

    /**
     * @param class-string $class
     * @param array<string, int> $tenantIds
     * @return array<string, array{count: int, first: int|null}>
     */
    private function fill(string $class, string $short, array $tenantIds, int $total): array
    {
        $result = [];
        foreach (self::TENANTS as $code => [, $share]) {
            $count = max(1, (int) round($total * $share));
            $first = null;
            $users = [];
            for ($i = 1; $i <= $count; ++$i) {
                $em = $this->em;
                $factory = new ContractRecordFactory($em);
                $tenant = $em->find(Tenant::class, $tenantIds[$code]);
                if ($users === []) {
                    $users = $em->getRepository(User::class)->findBy(['tenant' => $tenant]);
                }
                $record = $factory->create($class, $tenant, sprintf('zz%s %s %04d', $code, $short, $i));
                $this->decorate($record, $users, $i);
                if ($i % 100 === 0) {
                    $em->flush();
                    $em->clear();
                    $users = [];
                }
                $first ??= $record;
            }
            $this->em->flush();
            $firstId = $first !== null && method_exists($first, 'getId') ? (int) $first->getId() : null;
            $result[$code] = ['count' => $count, 'first' => $firstId];
            $this->em->clear();
        }

        return $result;
    }

    /**
     * Owners spread over the organisation's accounts (My Day and the deadline sources need someone responsible)
     * and the empty date columns spread from a month back to four months ahead (the sources need dates).
     *
     * @param list<User> $users
     */
    private function decorate(object $record, array $users, int $i): void
    {
        $em = $this->em;
        $meta = $em->getClassMetadata($record::class);
        $ref = new \ReflectionClass($record);
        foreach ($meta->getFieldNames() as $field) {
            $mapping = $meta->getFieldMapping($field);
            if (!in_array($mapping->type, ['date', 'date_immutable', 'datetime', 'datetime_immutable'], true)
                || preg_match(self::END_STATE_FIELD, $field) === 1 || !($mapping->nullable ?? false)) {
                continue;
            }
            $property = $this->property($ref, $field);
            if ($property === null || ($property->isInitialized($record) && $property->getValue($record) !== null)) {
                continue;
            }
            $at = (new \DateTimeImmutable('today'))->modify(sprintf('%+d days', ($i * 7) % 150 - 30));
            $property->setValue($record, str_ends_with($mapping->type, 'immutable') ? $at : \DateTime::createFromImmutable($at));
        }
        if ($users === []) {
            return;
        }
        foreach ($meta->getAssociationNames() as $association) {
            if ($association === 'tenant' || !$meta->isSingleValuedAssociation($association)
                || $meta->getAssociationTargetClass($association) !== User::class
                || !preg_match('/(owner|assignee|responsible|reviewer|author|lead)/i', $association)) {
                continue;
            }
            $property = $this->property($ref, $association);
            if ($property !== null && (!$property->isInitialized($record) || $property->getValue($record) === null)) {
                $property->setValue($record, $users[$i % count($users)]);
            }
        }
    }

    /** After a failed flush: drop the open transaction (PostgreSQL refuses everything inside an aborted one) and start a fresh manager. */
    private function recover(): void
    {
        $this->em->getConnection()->close(); // drops the aborted transaction; the next statement reconnects
        $this->registry->resetManager();
    }

    private function property(\ReflectionClass $ref, string $name): ?\ReflectionProperty
    {
        for ($class = $ref; $class !== false; $class = $class->getParentClass()) {
            if ($class->hasProperty($name)) {
                return $class->getProperty($name);
            }
        }

        return null;
    }

    /** @return list<class-string> */
    private function apiClasses(): array
    {
        $classes = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            $ref = $meta->getReflectionClass();
            if ($ref->getAttributes(ApiResource::class) !== [] && $meta->hasAssociation('tenant')) {
                $classes[] = $meta->getName();
            }
        }
        sort($classes);

        return $classes;
    }

    /** @return list<array{class: string, short: string, method: string, template: string, collection: bool}> */
    private function apiOperations(): array
    {
        $operations = [];
        foreach ($this->apiClasses() as $class) {
            foreach ($this->resources->create($class) as $resource) {
                foreach ($resource->getOperations() ?? [] as $operation) {
                    $operations[] = [
                        'class' => $class,
                        'short' => (new \ReflectionClass($class))->getShortName(),
                        'method' => $operation->getMethod() ?? 'GET',
                        'template' => '/api' . str_replace(['{._format}', '.{_format}'], '', $operation->getUriTemplate() ?? ''),
                        'collection' => $operation instanceof CollectionOperationInterface,
                    ];
                }
            }
        }

        return $operations;
    }
}
