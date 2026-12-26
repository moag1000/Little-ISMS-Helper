<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use App\Controller\LifecycleController;
use App\Entity\Incident;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\IncidentSeverity;
use App\Enum\IncidentStatus;
use App\Enum\RiskStatus;
use App\Lifecycle\LifecycleService;
use App\Lifecycle\StatusValue;
use App\Service\RiskAcceptanceWorkflowService;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Risk and Incident keep their status as a backed enum, Document and Supplier as a string. A `(string)` cast of the
 * enum is always an Error, so every status change, the "Aktionen" menu and the risk acceptance failed for the two
 * enum entities while the string ones worked — and the unit tests replaced the LifecycleService by a mock. These
 * run the real service and controller.
 */
final class EnumStatusTransitionTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $actor;
    private string $uid;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = str_replace('.', '', uniqid('est', true));
        $this->tenant = (new Tenant())->setName('EST ' . $this->uid)->setCode('est_' . $this->uid);
        $this->em->persist($this->tenant);
        $this->actor = (new User())->setEmail('est_' . $this->uid . '@example.com')->setFirstName('E')->setLastName('S')
            ->setRoles(['ROLE_ADMIN'])->setPassword('hashed_password')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($this->actor);
        $this->em->flush();
        static::getContainer()->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($this->actor, 'main', $this->actor->getRoles()));
        static::getContainer()->get(TenantContext::class)->setCurrentTenant($this->tenant);
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        try {
            $conn->executeStatement('DELETE FROM audit_log WHERE tenant_id = ?', [$this->tenant->getId()]);
        } catch (\Throwable) {
        }
        foreach (['incident', 'risk'] as $table) {
            try {
                $conn->executeStatement("DELETE FROM $table WHERE tenant_id = ?", [$this->tenant->getId()]);
            } catch (\Throwable) {
            }
        }
        try {
            $conn->executeStatement('DELETE FROM users WHERE tenant_id = ?', [$this->tenant->getId()]);
            $conn->delete('tenant', ['id' => $this->tenant->getId()]);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    private function risk(RiskStatus $status): Risk
    {
        $risk = (new Risk())->setTenant($this->tenant)->setTitle('Risiko ' . $this->uid)->setDescription('d')
            ->setCategory('operational')->setThreat('t')->setVulnerability('v')->setProbability(3)->setImpact(3)->setResidualProbability(2)->setResidualImpact(2)
            ->setStatus($status);
        $this->em->persist($risk);
        $this->em->flush();

        return $risk;
    }

    private function incident(): Incident
    {
        $incident = (new Incident())->setTenant($this->tenant)->setTitle('Vorfall ' . $this->uid)->setIncidentNumber('INC-' . $this->uid)
            ->setDescription('d')->setCategory('other')->setSeverity(IncidentSeverity::Low)->setStatus(IncidentStatus::Reported);
        $incident->setDetectedAt(new \DateTimeImmutable('-1 day'));
        $this->em->persist($incident);
        $this->em->flush();

        return $incident;
    }

    #[Test]
    public function theStatusOfAnEnumAndOfAStringEntityIsReadTheSameWay(): void
    {
        self::assertSame('assessed', StatusValue::of((new Risk())->setStatus(RiskStatus::Assessed)));
        self::assertSame('reported', StatusValue::of((new Incident())->setStatus(IncidentStatus::Reported)));
        self::assertSame('', StatusValue::of(new \stdClass()), 'no status is an empty string, not an Error');
    }

    #[Test]
    public function theActionsMenuOpensForRisksAndIncidents(): void
    {
        $controller = static::getContainer()->get(LifecycleController::class);
        $risk = $this->risk(RiskStatus::Identified);
        $incident = $this->incident();

        foreach ([['risk', $risk->getId()], ['incident', $incident->getId()]] as [$type, $id]) {
            $response = $controller->allowedTransitions($type, (int) $id);
            self::assertSame(200, $response->getStatusCode(), $type . ': the menu must open');
            $body = json_decode((string) $response->getContent(), true);
            self::assertNotEmpty($body['allowed_transitions'], $type . ' offers at least one transition');
        }
    }

    #[Test]
    public function aTransitionMovesAnIncidentWithAnEnumStatus(): void
    {
        $incident = $this->incident();

        static::getContainer()->get(LifecycleService::class)->transition(
            $incident,
            'incident_lifecycle',
            'start_investigation',
            $this->actor,
            'Untersuchung beginnt',
        );

        $this->em->clear();
        self::assertSame(IncidentStatus::InInvestigation, $this->em->find(Incident::class, $incident->getId())?->getStatus());
    }

    #[Test]
    public function approvingARiskAcceptanceStoresTheApprovalAndTheNewStatusTogether(): void
    {
        $risk = $this->risk(RiskStatus::Assessed);
        $risk->setAcceptanceJustification('Restrisiko tragbar');
        $this->em->flush();

        static::getContainer()->get(RiskAcceptanceWorkflowService::class)->approveAcceptance($risk, $this->actor, 'ok');

        $this->em->clear();
        $stored = $this->em->find(Risk::class, $risk->getId());
        self::assertSame(RiskStatus::Accepted, $stored?->getStatus());
        self::assertTrue($stored->isFormallyAccepted());
        self::assertNotNull($stored->getAcceptanceApprovedAt());
    }

    #[Test]
    public function aRefusedAcceptanceLeavesNoHalfApprovalBehind(): void
    {
        $risk = $this->risk(RiskStatus::Closed); // "accept" is only offered from "assessed"

        try {
            static::getContainer()->get(RiskAcceptanceWorkflowService::class)->approveAcceptance($risk, $this->actor, 'ok');
            self::fail('the transition must be refused');
        } catch (\Throwable $e) {
            self::assertNotInstanceOf(\PHPUnit\Framework\AssertionFailedError::class, $e);
        }

        // Neither in memory nor in the database: a later flush in the same request must not store it either.
        self::assertFalse($risk->isFormallyAccepted());
        $this->em->flush();
        $this->em->clear();
        self::assertFalse($this->em->find(Risk::class, $risk->getId())?->isFormallyAccepted());
    }

    /**
     * Every lifecycle-managed type of the registry: its status, whether string or enum, reads as the place name the
     * workflow knows. A new entity with an enum status that bypasses StatusValue fails here, not in production.
     */
    #[Test]
    public function everyRegisteredTypeReadsItsStatusAsThePlaceName(): void
    {
        $registry = static::getContainer()->get(\App\Lifecycle\EntityTypeRegistry::class);
        $workflows = static::getContainer()->get('workflow.registry');
        $checked = 0;
        foreach ($registry->knownSlugs() as $slug) {
            $mapping = $registry->lookup($slug);
            $entity = (new \ReflectionClass($mapping['class']))->newInstanceWithoutConstructor();
            $place = array_key_first(array_filter(
                $workflows->get($entity, $mapping['workflow'])->getDefinition()->getPlaces(),
            ));
            $setter = new \ReflectionMethod($entity, 'setStatus');
            $type = $setter->getParameters()[0]->getType();
            $value = ($type instanceof \ReflectionNamedType && is_subclass_of($type->getName(), \BackedEnum::class))
                ? $type->getName()::tryFrom($place)
                : $place;
            if ($value === null) {
                continue; // an enum without that case: the YAML/enum parity tests own that
            }
            $entity->setStatus($value);
            self::assertSame($place, StatusValue::of($entity), $slug . ' reads its status as the workflow place name');
            ++$checked;
        }
        self::assertGreaterThan(10, $checked);
    }
}
