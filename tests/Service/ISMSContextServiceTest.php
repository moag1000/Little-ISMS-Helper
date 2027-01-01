<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\ISMSContext;
use App\Entity\Tenant;
use App\Entity\User;
use App\Repository\ISMSContextRepository;
use App\Service\CorporateStructureService;
use App\Service\ISMSContextService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Contracts\Translation\TranslatorInterface;
use PHPUnit\Framework\Attributes\Test;

#[AllowMockObjectsWithoutExpectations]
class ISMSContextServiceTest extends TestCase
{
    private MockObject $contextRepository;
    private MockObject $entityManager;
    private MockObject $corporateStructureService;
    private MockObject $security;
    private ISMSContextService $service;

    protected function setUp(): void
    {
        $this->contextRepository = $this->createMock(ISMSContextRepository::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->corporateStructureService = $this->createMock(CorporateStructureService::class);
        $this->security = $this->createMock(Security::class);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $this->service = new ISMSContextService(
            $this->contextRepository,
            $this->entityManager,
            $translator,
            $this->corporateStructureService,
            $this->security
        );
    }

    #[Test]
    public function testGetCurrentContextReturnsExistingContextForTenant(): void
    {
        $tenant = $this->createTenant(1, 'Test Corp');
        $user = $this->createUser($tenant);
        $context = $this->createContext(1, $tenant, 'Test Corp');

        $this->security->method('getUser')->willReturn($user);
        $this->contextRepository->method('getContextForTenant')
            ->willReturn($context);

        $result = $this->service->getCurrentContext();

        $this->assertSame($context, $result);
    }

    #[Test]
    public function testGetCurrentContextCreatesNewContextForTenant(): void
    {
        $tenant = $this->createTenant(1, 'New Corp');
        $user = $this->createUser($tenant);

        $this->security->method('getUser')->willReturn($user);
        $this->contextRepository->method('getContextForTenant')
            ->willReturn(null);

        $this->entityManager->expects($this->once())
            ->method('persist')
            ->with($this->isInstanceOf(ISMSContext::class));

        $result = $this->service->getCurrentContext();

        $this->assertInstanceOf(ISMSContext::class, $result);
        $this->assertSame('New Corp', $result->getOrganizationName());
    }

    #[Test]
    public function testGetCurrentContextWithoutUserTenant(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Default');

        $this->security->method('getUser')->willReturn(null);
        $this->contextRepository->method('getCurrentContext')->willReturn($context);

        $result = $this->service->getCurrentContext();

        $this->assertSame($context, $result);
    }

    #[Test]
    public function testSaveContextSyncsOrganizationName(): void
    {
        $tenant = $this->createTenant(1, 'Updated Corp');
        $context = new ISMSContext();
        $context->setTenant($tenant);
        $context->setOrganizationName('Old Name');

        $this->entityManager->expects($this->once())->method('flush');

        $this->service->saveContext($context);

        $this->assertSame('Updated Corp', $context->getOrganizationName());
        $this->assertNotNull($context->getUpdatedAt());
    }

    #[Test]
    public function testSaveContextPersistsNewContext(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('New Context');

        $this->entityManager->expects($this->once())->method('persist')->with($context);
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->saveContext($context);
    }

    #[Test]
    public function testSyncOrganizationNameFromTenant(): void
    {
        $tenant = $this->createTenant(1, 'Synced Corp');
        $context = new ISMSContext();
        $context->setTenant($tenant);
        $context->setOrganizationName('Old Name');

        $this->service->syncOrganizationNameFromTenant($context);

        $this->assertSame('Synced Corp', $context->getOrganizationName());
    }

    #[Test]
    public function testSyncOrganizationNameWithoutTenant(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Original Name');

        $this->service->syncOrganizationNameFromTenant($context);

        $this->assertSame('Original Name', $context->getOrganizationName());
    }

    #[Test]
    public function testCalculateCompletenessAllFieldsFilled(): void
    {
        $context = $this->createFullContext();

        $completeness = $this->service->calculateCompleteness($context);

        $this->assertSame(100, $completeness);
    }

    #[Test]
    public function testCalculateCompletenessNoFieldsFilled(): void
    {
        $context = new ISMSContext();

        $completeness = $this->service->calculateCompleteness($context);

        $this->assertSame(0, $completeness);
    }

    #[Test]
    public function testCalculateCompletenessPartiallyFilled(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Test Corp');
        $context->setIsmsScope('Scope');
        $context->setIsmsPolicy('Policy');
        $context->setRolesAndResponsibilities('Roles');
        // 4 out of 11 fields filled = 36%

        $completeness = $this->service->calculateCompleteness($context);

        $this->assertSame(36, $completeness);
    }

    #[Test]
    public function testIsReviewDueWithNullDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(null);

        $this->assertTrue($this->service->isReviewDue($context));
    }

    #[Test]
    public function testIsReviewDueWithPastDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(new \DateTime('-1 day'));

        $this->assertTrue($this->service->isReviewDue($context));
    }

    #[Test]
    public function testIsReviewDueWithFutureDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(new \DateTime('+30 days'));

        $this->assertFalse($this->service->isReviewDue($context));
    }

    #[Test]
    public function testIsReviewDueWithTodayDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(new \DateTime('today'));

        $this->assertTrue($this->service->isReviewDue($context));
    }

    #[Test]
    public function testGetDaysUntilReviewWithNullDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(null);

        $this->assertNull($this->service->getDaysUntilReview($context));
    }

    #[Test]
    public function testGetDaysUntilReviewWithFutureDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(new \DateTime('+10 days'));

        $days = $this->service->getDaysUntilReview($context);

        $this->assertGreaterThanOrEqual(9, $days);
        $this->assertLessThanOrEqual(10, $days);
    }

    #[Test]
    public function testGetDaysUntilReviewWithPastDate(): void
    {
        $context = new ISMSContext();
        $context->setNextReviewDate(new \DateTime('-5 days'));

        $days = $this->service->getDaysUntilReview($context);

        $this->assertLessThan(0, $days);
    }

    #[Test]
    public function testScheduleNextReviewFromToday(): void
    {
        $context = new ISMSContext();

        $this->service->scheduleNextReview($context);

        $nextReview = $context->getNextReviewDate();
        $this->assertNotNull($nextReview);

        $expectedDate = (new \DateTime())->modify('+1 year');
        $this->assertSame(
            $expectedDate->format('Y-m-d'),
            $nextReview->format('Y-m-d')
        );
    }

    #[Test]
    public function testScheduleNextReviewFromLastReview(): void
    {
        $context = new ISMSContext();
        $lastReview = new \DateTime('2024-01-01');
        $context->setLastReviewDate($lastReview);

        $this->service->scheduleNextReview($context);

        $nextReview = $context->getNextReviewDate();
        $this->assertSame('2025-01-01', $nextReview->format('Y-m-d'));
    }

    #[Test]
    public function testScheduleNextReviewFromCustomDate(): void
    {
        $context = new ISMSContext();
        $customDate = new \DateTime('2024-06-15');

        $this->service->scheduleNextReview($context, $customDate);

        $nextReview = $context->getNextReviewDate();
        $this->assertSame('2025-06-15', $nextReview->format('Y-m-d'));
    }

    #[Test]
    public function testValidateContextWithAllRequiredFields(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Test Corp');
        $context->setIsmsScope('Scope');
        $context->setIsmsPolicy('Policy');
        $context->setRolesAndResponsibilities('Roles');

        $errors = $this->service->validateContext($context);

        $this->assertEmpty($errors);
    }

    #[Test]
    public function testValidateContextWithMissingRequiredFields(): void
    {
        $context = new ISMSContext();

        $errors = $this->service->validateContext($context);

        $this->assertCount(4, $errors);
        $this->assertStringContainsString('organization_name_required', $errors[0]);
        $this->assertStringContainsString('isms_scope_required', $errors[1]);
        $this->assertStringContainsString('isms_policy_required', $errors[2]);
        $this->assertStringContainsString('roles_and_responsibilities_required', $errors[3]);
    }

    #[Test]
    public function testValidateContextWithPartialFields(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Test Corp');
        $context->setIsmsScope('Scope');

        $errors = $this->service->validateContext($context);

        $this->assertCount(2, $errors);
    }

    #[Test]
    public function testGetEffectiveContextWithoutCorporateService(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $simpleService = new ISMSContextService(
            $this->contextRepository,
            $this->entityManager,
            $translator,
            null,
            $this->security
        );

        $context = new ISMSContext();
        $context->setOrganizationName('Test');

        $result = $simpleService->getEffectiveContext($context);

        $this->assertSame($context, $result);
    }

    #[Test]
    public function testGetEffectiveContextWithoutTenant(): void
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Test');

        $result = $this->service->getEffectiveContext($context);

        $this->assertSame($context, $result);
    }

    #[Test]
    public function testGetEffectiveContextWithInheritedContext(): void
    {
        $tenant = $this->createTenant(1, 'Child Corp');
        $context = $this->createContext(1, $tenant, 'Child Corp');

        $parentContext = new ISMSContext();
        $parentContext->setOrganizationName('Parent Corp');

        $this->corporateStructureService->method('getEffectiveISMSContext')
            ->willReturn($parentContext);

        $result = $this->service->getEffectiveContext($context);

        $this->assertSame($parentContext, $result);
    }

    #[Test]
    public function testCanEditContextOwnContext(): void
    {
        $tenant = $this->createTenant(1, 'My Corp');
        $user = $this->createUser($tenant);
        $context = $this->createContext(1, $tenant, 'My Corp');

        $this->security->method('getUser')->willReturn($user);
        $this->corporateStructureService->method('getEffectiveISMSContext')
            ->willReturn($context);

        $result = $this->service->canEditContext($context);

        $this->assertTrue($result);
    }

    #[Test]
    public function testCanEditContextInheritedContext(): void
    {
        $parentTenant = $this->createTenant(1, 'Parent Corp');
        $childTenant = $this->createTenant(2, 'Child Corp');
        $user = $this->createUser($childTenant);

        $childContext = $this->createContext(2, $childTenant, 'Child Corp');
        $parentContext = $this->createContext(1, $parentTenant, 'Parent Corp');

        $this->security->method('getUser')->willReturn($user);
        $this->corporateStructureService->method('getEffectiveISMSContext')
            ->willReturn($parentContext);

        $result = $this->service->canEditContext($childContext);

        $this->assertFalse($result);
    }

    #[Test]
    public function testCanEditContextWithoutSecurity(): void
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $simpleService = new ISMSContextService(
            $this->contextRepository,
            $this->entityManager,
            $translator,
            $this->corporateStructureService,
            null
        );

        $context = new ISMSContext();

        $result = $simpleService->canEditContext($context);

        // without a security service nobody is known: closed, not "allowed by default"
        $this->assertFalse($result);
    }

    #[Test]
    public function testCanEditContextIsClosedWithoutAnOrganisationOrPerson(): void
    {
        $tenant = $this->createTenant(1, 'My Corp');
        $context = $this->createContext(1, $tenant, 'My Corp');

        // no signed-in person
        $this->security->method('getUser')->willReturn(null);
        $this->assertFalse($this->service->canEditContext($context));

        // a context without an organisation
        $this->assertFalse($this->service->canEditContext(new ISMSContext()));
    }

    #[Test]
    public function testCanEditContextIsClosedForAPersonWithoutOrganisation(): void
    {
        $tenant = $this->createTenant(1, 'My Corp');
        $context = $this->createContext(1, $tenant, 'My Corp');
        $user = $this->createUser(null);
        $this->security->method('getUser')->willReturn($user);

        $this->assertFalse($this->service->canEditContext($context));
    }

    #[Test]
    public function testGetContextInheritanceInfoOwnContext(): void
    {
        $tenant = $this->createTenant(1, 'My Corp');
        $context = $this->createContext(1, $tenant, 'My Corp');

        $this->corporateStructureService->method('getEffectiveISMSContext')
            ->willReturn($context);

        $info = $this->service->getContextInheritanceInfo($context);

        $this->assertFalse($info['isInherited']);
        $this->assertNull($info['inheritedFrom']);
        $this->assertSame($context, $info['effectiveContext']);
        $this->assertSame($context, $info['ownContext']);
    }

    #[Test]
    public function testGetContextInheritanceInfoInheritedContext(): void
    {
        $parentTenant = $this->createTenant(1, 'Parent Corp');

        // Create child tenant with parent configured directly (can't override mock after creation)
        $childTenant = $this->createMock(Tenant::class);
        $childTenant->method('getId')->willReturn(2);
        $childTenant->method('getName')->willReturn('Child Corp');
        $childTenant->method('getParent')->willReturn($parentTenant);

        $childContext = $this->createContext(2, $childTenant, 'Child Corp');
        $parentContext = $this->createContext(1, $parentTenant, 'Parent Corp');

        $this->corporateStructureService->method('getEffectiveISMSContext')
            ->willReturn($parentContext);

        $info = $this->service->getContextInheritanceInfo($childContext);

        $this->assertTrue($info['isInherited']);
        $this->assertSame($parentTenant, $info['inheritedFrom']);
        $this->assertSame($parentContext, $info['effectiveContext']);
        $this->assertTrue($info['hasParent']);
    }

    private function createTenant(int $id, string $name): MockObject
    {
        $tenant = $this->createMock(Tenant::class);
        $tenant->method('getId')->willReturn($id);
        $tenant->method('getName')->willReturn($name);
        $tenant->method('getParent')->willReturn(null);
        return $tenant;
    }

    private function createUser(?Tenant $tenant): MockObject
    {
        $user = $this->createMock(User::class);
        $user->method('getTenant')->willReturn($tenant);
        return $user;
    }

    private function createContext(int $id, ?Tenant $tenant, string $orgName): ISMSContext
    {
        $context = new ISMSContext();

        $reflection = new \ReflectionClass($context);
        $idProperty = $reflection->getProperty('id');
        $idProperty->setValue($context, $id);

        $context->setTenant($tenant);
        $context->setOrganizationName($orgName);

        return $context;
    }

    private function createFullContext(): ISMSContext
    {
        $context = new ISMSContext();
        $context->setOrganizationName('Full Corp');
        $context->setIsmsScope('Global Scope');
        $context->setExternalIssues('External Issues');
        $context->setInternalIssues('Internal Issues');
        $context->setInterestedParties('Stakeholders');
        $context->setInterestedPartiesRequirements('Requirements');
        $context->setLegalRequirements('Legal');
        $context->setRegulatoryRequirements('Regulatory');
        $context->setContractualObligations('Contracts');
        $context->setIsmsPolicy('Policy');
        $context->setRolesAndResponsibilities('Roles');

        return $context;
    }
}
