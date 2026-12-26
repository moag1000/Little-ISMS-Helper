<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\DocumentSection;
use App\Entity\Tenant;
use App\Entity\User;
use App\Exception\BusinessRule\BusinessRuleException;
use App\Lifecycle\Guard\PolicyDpoStatementGuard;
use App\Repository\DocumentSectionRepository;
use App\Security\Authority\ExplicitRole;
use App\Service\AuditLogger;
use App\Service\ModuleConfigurationService;
use App\Service\PolicyWizard\PolicyDpoStatementService;
use App\Service\Responsibility\ResponsibilityResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Workflow\Event\GuardEvent;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\Transition;
use Symfony\Component\Workflow\WorkflowInterface;

final class PolicyDpoStatementTest extends TestCase
{
    private Tenant $tenant;
    private DocumentSectionRepository&Stub $sections;
    private ResponsibilityResolver&Stub $responsibility;
    private ModuleConfigurationService&Stub $modules;
    private User $dpo;

    protected function setUp(): void
    {
        $this->tenant = new Tenant();
        $this->dpo = (new User())->setRoles(['ROLE_DPO'])->setTenant($this->tenant);
        $this->sections = $this->createStub(DocumentSectionRepository::class);
        $this->sections->method('findByDocument')->willReturn([new DocumentSection()]);
        $this->responsibility = $this->createStub(ResponsibilityResolver::class);
        $this->responsibility->method('usersHolding')->willReturn([$this->dpo]);
        $this->modules = $this->createStub(ModuleConfigurationService::class);
        $this->modules->method('isModuleActiveForTenant')->willReturn(true);
    }

    #[Test]
    public function aPolicyWithPrivacyTextAndAnOfficerWaitsForTheStatementAndTheGuardBlocksApproval(): void
    {
        $document = $this->policy('Text A');
        $service = $this->service();

        self::assertTrue($service->isOpen($document));
        $event = $this->event($document);
        (new PolicyDpoStatementGuard($service))->onGuard($event);
        self::assertTrue($event->isBlocked());

        $service->record($document, $this->dpo, ' Aus Datenschutzsicht in Ordnung. ');

        self::assertFalse($service->isOpen($document));
        self::assertSame('Aus Datenschutzsicht in Ordnung.', $document->getDpoStatement());
        $event = $this->event($document);
        (new PolicyDpoStatementGuard($service))->onGuard($event);
        self::assertFalse($event->isBlocked(), 'the statement lifts the block; it is no decision');
    }

    #[Test]
    public function aChangedTextNeedsANewStatement(): void
    {
        $document = $this->policy('Text A');
        $service = $this->service();
        $service->record($document, $this->dpo, 'ok');
        $document->setPolicyBody('Text B');

        self::assertTrue($service->isOpen($document));
    }

    #[Test]
    public function nothingIsAskedWhereNobodyCouldGiveIt(): void
    {
        $document = $this->policy('Text A');

        // no officer appointed
        $none = $this->createStub(ResponsibilityResolver::class);
        $none->method('usersHolding')->willReturn([]);
        self::assertFalse($this->service(responsibility: $none)->isOpen($document), 'no officer: the block would be permanent');

        // a current reason why none has to be appointed
        $this->tenant->setDpoNotRequiredReason('unter 20 Personen');
        self::assertFalse($this->service()->isOpen($document));
    }

    #[Test]
    public function nothingIsAskedWithoutPrivacySectionsOrWithTheModuleOff(): void
    {
        $document = $this->policy('Text A');

        $noSections = $this->createStub(DocumentSectionRepository::class);
        $noSections->method('findByDocument')->willReturn([]);
        self::assertFalse($this->service(sections: $noSections)->isOpen($document));

        $off = $this->createStub(ModuleConfigurationService::class);
        $off->method('isModuleActiveForTenant')->willReturn(false);
        self::assertFalse($this->service(modules: $off)->isOpen($document));
    }

    #[Test]
    public function onlyTheAssignedOfficerGivesIt(): void
    {
        $document = $this->policy('Text A');
        $admin = (new User())->setRoles(['ROLE_ADMIN']);

        $this->expectException(BusinessRuleException::class);
        $this->service()->record($document, $admin, 'ok');
    }

    #[Test]
    public function anEmptyStatementIsRefused(): void
    {
        $document = $this->policy('Text A');

        try {
            $this->service()->record($document, $this->dpo, '   ');
            self::fail('empty statement accepted');
        } catch (BusinessRuleException) {
            self::assertNull($document->getDpoStatementAt());
        }
    }

    private function policy(string $body): Document
    {
        $document = new Document();
        $document->setTenant($this->tenant);
        $document->setPolicyBody($body);

        return $document;
    }

    private function service(?DocumentSectionRepository $sections = null, ?ResponsibilityResolver $responsibility = null, ?ModuleConfigurationService $modules = null): PolicyDpoStatementService
    {
        return new PolicyDpoStatementService(
            $sections ?? $this->sections,
            $responsibility ?? $this->responsibility,
            new ExplicitRole(new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_DPO', 'ROLE_MANAGER'], 'ROLE_MANAGER' => ['ROLE_USER']])),
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(AuditLogger::class),
            $modules ?? $this->modules,
        );
    }

    private function event(Document $document): GuardEvent
    {
        return new GuardEvent(
            $document,
            new Marking(['in_review' => 1]),
            new Transition('approve', ['in_review'], ['approved']),
            $this->createStub(WorkflowInterface::class),
        );
    }
}
