<?php

declare(strict_types=1);

namespace App\Tests\Service\Workflow;

use App\Command\SeedPolicyApprovalWorkflowCommand;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\WorkflowInstance;
use App\Service\TenantContext;
use App\Service\Workflow\WorkflowSubjectResolver;
use App\Workflow\Loader\RegulatoryWorkflowLoader;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * S38: the one resolution of (entity type, id) for approval chains. Keeps every legitimate
 * chain type resolvable, refuses every other spelling, never reaches another organisation's
 * record, and stays the only place that turns a chain's type into a record.
 */
final class WorkflowSubjectResolverTest extends KernelTestCase
{
    /** Callers of WorkflowService::subjectClass() that only read labels inside the tenant filter. */
    private const array LABEL_ONLY_CALLERS = [
        'src/Service/MyDay/MyDayInboxEnricher.php',
    ];

    #[Test]
    public function everyRegulatoryChainTypeIsATenantRecord(): void
    {
        self::bootKernel();
        $loader = self::getContainer()->get(RegulatoryWorkflowLoader::class);
        $resolver = $this->resolver();
        $types = [SeedPolicyApprovalWorkflowCommand::WORKFLOW_ENTITY_TYPE, 'Incident', 'RiskTreatmentPlan'];
        foreach ($loader->getRegisteredRegulatoryWorkflowNames() as $name) {
            $types[] = (string) ($loader->getRegulatoryMetadata($name)['entity_type'] ?? '');
        }

        foreach (array_unique($types) as $type) {
            self::assertNotNull($resolver->recordClass($type), sprintf('chain type "%s" must resolve', $type));
        }
    }

    #[Test]
    public function everyOtherSpellingIsRefused(): void
    {
        $resolver = $this->resolver();

        foreach (['', 'App\\Entity\\Risk', '\\Risk', 'risk', 'DataProtectionImpactAssessment', 'NoSuchRecord',
            'ComplianceRequirement', 'Tenant', 'ComplianceFramework'] as $type) {
            self::assertNull($resolver->recordClass($type), sprintf('"%s" names no chain subject', $type));
        }
        self::assertSame(Risk::class, $resolver->recordClass('Risk'));
    }

    #[Test]
    public function aNewChainNeedsARecordOfTheActingOrganisation(): void
    {
        [$own, $other] = [$this->tenant(1), $this->tenant(2)];
        $risk = (new Risk())->setTenant($other);

        self::assertNull($this->resolver($risk, $own)->forNewChain('Risk', 5), 'another organisation');
        self::assertSame($risk, $this->resolver($risk, $other)->forNewChain('Risk', 5));
        self::assertSame($risk, $this->resolver($risk, null)->forNewChain('Risk', 5), 'job without organisation: the record\'s own');
        self::assertNull($this->resolver(new Risk(), null)->forNewChain('Risk', 5), 'record without organisation');
        self::assertNull($this->resolver(null, $own)->forNewChain('Risk', 5), 'no such record');
    }

    #[Test]
    public function aRunningChainReachesOnlyARecordOfItsOwnOrganisation(): void
    {
        [$own, $other] = [$this->tenant(1), $this->tenant(2)];
        $risk = (new Risk())->setTenant($other);
        $instance = (new WorkflowInstance())->setEntityType('Risk')->setEntityId(5);

        self::assertNull($this->resolver($risk)->ofInstance($instance->setTenant($own)));
        self::assertSame($risk, $this->resolver($risk)->ofInstance($instance->setTenant($other)));
        self::assertNull($this->resolver($risk)->ofInstance((clone $instance)->setEntityType('App\\Entity\\Risk')));
    }

    #[Test]
    public function noOtherCodeTurnsAChainTypeIntoARecord(): void
    {
        $root = dirname(__DIR__, 3);
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = substr((string) $file, strlen($root) + 1);
            if (!str_ends_with($path, '.php') || in_array($path, self::LABEL_ONLY_CALLERS, true)
                || $path === 'src/Service/WorkflowService.php' || $path === 'src/Service/Workflow/WorkflowSubjectResolver.php') {
                continue;
            }
            if (str_contains((string) file_get_contents((string) $file), 'WorkflowService::subjectClass(')) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders, 'resolve a chain\'s record through WorkflowSubjectResolver (S38)');
    }

    private function resolver(?object $found = null, ?Tenant $acting = null): WorkflowSubjectResolver
    {
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('find')->willReturn($found);
        $context = $this->createStub(TenantContext::class);
        $context->method('getCurrentTenant')->willReturn($acting);

        return new WorkflowSubjectResolver($em, $context);
    }

    private function tenant(int $id): Tenant
    {
        $tenant = $this->createStub(Tenant::class);
        $tenant->method('getId')->willReturn($id);

        return $tenant;
    }
}
