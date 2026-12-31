#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Builds the demo organisations "Musterwerk GmbH" and "Deichblick Software GmbH" for the persona walkthroughs (docs/sichtwechsel).
 *
 * Needs an EMPTY database made for the pictures; its name must contain "shots", anything else is refused.
 *
 * Usage: DATABASE_URL="mysql://…/shots?…" php -d memory_limit=3G scripts/screenshots/demo/load.php
 */

use App\Entity\Role;
use App\Entity\Tenant;
use App\Entity\User;
use App\EventListener\SystemRoleSetListener;
use App\Kernel;
use App\Service\AnnexAControlsBootstrapService;
use App\Service\AuditFreezeService;
use App\Service\DataImportService;
use App\Service\IndustryBaselineApplier;
use App\Service\ManagementDecision\DecisionProposalBuilder;
use App\Service\ManagementDecision\ManagementDecisionService;
use App\Service\ModuleConfigurationService;
use App\Service\Suggestion\SuggestionQueue;
use App\Service\TenantContext;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
error_reporting(E_ALL & ~E_DEPRECATED);
(new Dotenv())->bootEnv($root . '/.env');

/** The same application with the services the demo needs made public. */
final class DemoKernel extends Kernel implements CompilerPassInterface
{
    private const array SERVICES = [
        DataImportService::class, ModuleConfigurationService::class, TenantContext::class, SuggestionQueue::class,
        ManagementDecisionService::class, DecisionProposalBuilder::class, AuditFreezeService::class, 'security.token_storage',
        AnnexAControlsBootstrapService::class, IndustryBaselineApplier::class,
    ];

    public function process(ContainerBuilder $container): void
    {
        foreach (self::SERVICES as $id) {
            $container->findDefinition($id)->setPublic(true);
            if ($container->hasAlias($id)) {
                $container->getAlias($id)->setPublic(true);
            }
        }
    }

    public function getCacheDir(): string
    {
        return parent::getCacheDir() . '-demo';
    }

    public function getProjectDir(): string
    {
        return dirname(__DIR__, 3);
    }
}

$kernel = new DemoKernel('dev', false);
(new Filesystem())->remove($kernel->getCacheDir());
$kernel->boot();
$connection = $kernel->getContainer()->get('doctrine')->getConnection();
$database = (string) $connection->getDatabase();
if (!str_contains($database, 'shots')) {
    fwrite(STDERR, "Refused: database \"{$database}\" is not made for pictures (its name must contain \"shots\").\n");
    exit(2);
}

$application = new Application($kernel);
$application->setAutoExit(false);
$run = static function (string $command, array $arguments = []) use ($application): void {
    $output = new BufferedOutput();
    $input = new ArrayInput(['command' => $command] + $arguments);
    $input->setInteractive(false);
    $code = $application->run($input, $output);
    echo $code === 0 ? '  ✓ ' : '  ✗ ', $command, PHP_EOL;
    if ($code !== 0) {
        fwrite(STDERR, $output->fetch());
        exit(1);
    }
};

$run('doctrine:migrations:migrate', ['--allow-no-migration' => true]);
if ((int) $connection->fetchOne('SELECT COUNT(*) FROM users') > 0) {
    fwrite(STDERR, "Refused: \"{$database}\" already holds users. Drop and create it first.\n");
    exit(2);
}
$run('app:create-screenshot-user', ['--tenant-code' => 'demo', '--tenant-name' => 'Musterwerk GmbH']);
foreach ([
    'app:load-iso27001-requirements', 'app:load-iso27001-clauses', 'app:load-nis2-requirements', 'app:load-nis2-full',
    'app:load-gdpr-requirements', 'app:load-gdpr-full', 'app:load-tisax-requirements', 'app:load-iso22301-requirements',
    'app:load-industry-baselines', 'isms:load-annex-a-controls', 'app:setup-permissions', 'app:generate-regulatory-workflows',
    'app:policy-wizard:seed-iso27001', 'app:policy-wizard:seed-privacy',
    'app:policy-wizard:seed-bundles', 'app:seed-nis2-iso27001-mappings', 'app:seed-gdpr-iso27001-mappings',
] as $command) {
    $run($command);
}
$run('app:mapping:library:import', ['file' => 'fixtures/library/mappings/iso27001-2022_to_tisax_v1.0.yaml']);

$container = $kernel->getContainer();
$entityManager = $container->get('doctrine')->getManager();
$tenant = $entityManager->getRepository(Tenant::class)->findOneBy(['code' => 'demo']);
$user = $entityManager->getRepository(User::class)->findOneBy(['email' => 'screenshots@local.test']);
$modules = $container->get(ModuleConfigurationService::class);
// Samples that run a catalogue command are covered above; DORA does not apply to the organisation.
$samples = array_filter($modules->getSampleData(), static fn (array $sample): bool => isset($sample['file']));
$container->get(TenantContext::class)->runAs($tenant, static function () use ($container, $modules, $samples, $tenant, $user): void {
    $result = $container->get(DataImportService::class)
        ->importSampleData(array_fill_keys(array_keys($samples), true), array_keys($modules->getAllModules()), $tenant, $user);
    foreach ($result['results'] ?? [] as $row) {
        echo $row['status'] === 'success' ? '  ✓ ' : '  ! ', $row['name'], $row['status'] === 'success' ? '' : ' ' . ($row['message'] ?? ''), PHP_EOL;
    }
});
$run('app:load-connected-demo-data');

$sql = static function (string $file) use ($connection, $entityManager): void {
    $result = $connection->getNativeConnection()->query((string) file_get_contents(__DIR__ . '/' . $file));
    do {
        $result->closeCursor();
    } while ($result->nextRowset());
    // The commands that follow must read what the SQL changed, not the entities loaded before.
    $connection->close();
    $entityManager->clear();
    echo '  ✓ ', $file, PHP_EOL;
};
$sql('story.sql');
$run('cache:pool:clear', ['--all' => true]);

$run('app:compliance:refresh-fulfillments');
$sql('assessments.sql');
$run('app:suggestions:generate');
require __DIR__ . '/everyday.php';
$run('app:kpi-snapshot');
$run('app:portfolio:capture-snapshot');
$sql('history.sql');
require __DIR__ . '/small.php';
// The SQL files write accounts without passing the entity listener: give every account the permission set of its
// roles, as the listener does for an account written through the application (#1768). No audit entry: this is setup.
$entityManager->clear();
$sets = [];
foreach ($entityManager->getRepository(Role::class)->findBy(['isSystemRole' => true]) as $role) {
    if (in_array($role->getName(), SystemRoleSetListener::FOLLOWED_ROLES, true)) {
        $sets[(string) $role->getName()] = $role;
    }
}
$given = 0;
foreach ($entityManager->getRepository(User::class)->findAll() as $account) {
    foreach ($account->getStoredRoles() as $name) {
        if (isset($sets[$name]) && !$account->getCustomRoles()->contains($sets[$name])) {
            $account->addCustomRole($sets[$name]);
            ++$given;
        }
    }
}
$entityManager->flush();
echo '  ✓ permission sets for the accounts: ', $given, PHP_EOL;
$run('cache:pool:clear', ['--all' => true]);
echo "Done. Every account signs in with the password of app:create-screenshot-user.\n";
