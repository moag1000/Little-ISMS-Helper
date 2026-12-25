<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\BusinessProcess;
use App\Entity\Asset;
use App\Entity\Risk;
use App\Enum\RiskStatus;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\Test;

class BusinessProcessTest extends TestCase
{
    #[Test]
    public function testNewBusinessProcessHasDefaultValues(): void
    {
        $process = new BusinessProcess();

        $this->assertNull($process->getId());
        $this->assertNull($process->getName());
        $this->assertNull($process->getDescription());
        $this->assertNull($process->getCriticality());
        $this->assertNull($process->getRto());
        $this->assertNull($process->getRpo());
        $this->assertNull($process->getMtpd());
        $this->assertNull($process->getFinancialImpactPerHour());
        $this->assertNull($process->getFinancialImpactPerDay());
        $this->assertNull($process->getReputationalImpact());
        $this->assertNull($process->getRegulatoryImpact());
        $this->assertNull($process->getOperationalImpact());
        $this->assertNull($process->getDependenciesUpstream());
        $this->assertNull($process->getDependenciesDownstream());
        $this->assertNull($process->getRecoveryStrategy());
        $this->assertInstanceOf(\DateTimeImmutable::class, $process->getCreatedAt());
        $this->assertNull($process->getUpdatedAt());
        $this->assertCount(0, $process->getSupportingAssets());
        $this->assertCount(0, $process->getIdentifiedRisks());
    }

    #[Test]
    public function testSetAndGetName(): void
    {
        $process = new BusinessProcess();
        $process->setName('Order Processing System');

        $this->assertEquals('Order Processing System', $process->getName());
    }

    #[Test]
    public function testSetAndGetDescription(): void
    {
        $process = new BusinessProcess();
        $process->setDescription('Handles all customer orders from receipt to fulfillment');

        $this->assertEquals('Handles all customer orders from receipt to fulfillment', $process->getDescription());
    }

    #[Test]
    public function testSetAndGetCriticality(): void
    {
        $process = new BusinessProcess();
        $process->setCriticality('critical');

        $this->assertEquals('critical', $process->getCriticality());
    }

    #[Test]
    public function testSetAndGetRTO(): void
    {
        $process = new BusinessProcess();
        $process->setRto(4); // 4 hours

        $this->assertEquals(4, $process->getRto());
    }

    #[Test]
    public function testSetAndGetRPO(): void
    {
        $process = new BusinessProcess();
        $process->setRpo(1); // 1 hour

        $this->assertEquals(1, $process->getRpo());
    }

    #[Test]
    public function testSetAndGetMTPD(): void
    {
        $process = new BusinessProcess();
        $process->setMtpd(24); // 24 hours

        $this->assertEquals(24, $process->getMtpd());
    }

    #[Test]
    public function testSetAndGetFinancialImpacts(): void
    {
        $process = new BusinessProcess();
        $process->setFinancialImpactPerHour('5000.00');
        $process->setFinancialImpactPerDay('120000.00');

        $this->assertEquals('5000.00', $process->getFinancialImpactPerHour());
        $this->assertEquals('120000.00', $process->getFinancialImpactPerDay());
    }

    #[Test]
    public function testSetAndGetImpactScores(): void
    {
        $process = new BusinessProcess();
        $process->setReputationalImpact(5);
        $process->setRegulatoryImpact(4);
        $process->setOperationalImpact(3);

        $this->assertEquals(5, $process->getReputationalImpact());
        $this->assertEquals(4, $process->getRegulatoryImpact());
        $this->assertEquals(3, $process->getOperationalImpact());
    }

    #[Test]
    public function testSetAndGetDependencies(): void
    {
        $process = new BusinessProcess();
        $process->setDependenciesUpstream('CRM System, Inventory Management');
        $process->setDependenciesDownstream('Shipping System, Accounting');

        $this->assertEquals('CRM System, Inventory Management', $process->getDependenciesUpstream());
        $this->assertEquals('Shipping System, Accounting', $process->getDependenciesDownstream());
    }

    #[Test]
    public function testSetAndGetRecoveryStrategy(): void
    {
        $process = new BusinessProcess();
        $process->setRecoveryStrategy('Failover to backup datacenter within 2 hours');

        $this->assertEquals('Failover to backup datacenter within 2 hours', $process->getRecoveryStrategy());
    }

    #[Test]
    public function testAddAndRemoveSupportingAsset(): void
    {
        $process = new BusinessProcess();
        $asset = new Asset();
        $asset->setName('Application Server');

        $this->assertCount(0, $process->getSupportingAssets());

        $process->addSupportingAsset($asset);
        $this->assertCount(1, $process->getSupportingAssets());
        $this->assertTrue($process->getSupportingAssets()->contains($asset));

        $process->removeSupportingAsset($asset);
        $this->assertCount(0, $process->getSupportingAssets());
    }

    #[Test]
    public function testAddSupportingAssetDoesNotDuplicate(): void
    {
        $process = new BusinessProcess();
        $asset = new Asset();
        $asset->setName('Database Server');

        $process->addSupportingAsset($asset);
        $process->addSupportingAsset($asset);

        $this->assertCount(1, $process->getSupportingAssets());
    }

    // Junior-ISB-Audit TODO_2026-05-22 §17 — Typed M2M dependencies
    #[Test]
    public function testNewBusinessProcessHasEmptyDependencyCollections(): void
    {
        $process = new BusinessProcess();

        $this->assertCount(0, $process->getUpstreamProcesses());
        $this->assertCount(0, $process->getDownstreamProcesses());
    }

    #[Test]
    public function testAddAndRemoveUpstreamProcess(): void
    {
        $process = new BusinessProcess();
        $upstream = new BusinessProcess();
        $upstream->setName('Upstream Supplier Process');

        $process->addUpstreamProcess($upstream);
        $this->assertCount(1, $process->getUpstreamProcesses());
        $this->assertTrue($process->getUpstreamProcesses()->contains($upstream));

        // Idempotent add
        $process->addUpstreamProcess($upstream);
        $this->assertCount(1, $process->getUpstreamProcesses());

        $process->removeUpstreamProcess($upstream);
        $this->assertCount(0, $process->getUpstreamProcesses());
    }

    #[Test]
    public function testAddAndRemoveDownstreamProcess(): void
    {
        $process = new BusinessProcess();
        $downstream = new BusinessProcess();
        $downstream->setName('Downstream Consumer Process');

        $process->addDownstreamProcess($downstream);
        $this->assertCount(1, $process->getDownstreamProcesses());
        $this->assertTrue($process->getDownstreamProcesses()->contains($downstream));

        // Idempotent add
        $process->addDownstreamProcess($downstream);
        $this->assertCount(1, $process->getDownstreamProcesses());

        $process->removeDownstreamProcess($downstream);
        $this->assertCount(0, $process->getDownstreamProcesses());
    }

    #[Test]
    public function testDownstreamIsDerivedFromTheConsumersUpstreamList(): void
    {
        $feeder = new BusinessProcess();
        $consumer = new BusinessProcess();

        $consumer->addUpstreamProcess($feeder);
        $this->assertTrue($feeder->getDownstreamProcesses()->contains($consumer), 'inverse side follows');

        $consumer->removeUpstreamProcess($feeder);
        $this->assertCount(0, $feeder->getDownstreamProcesses());

        // adding from the feeder's side writes the consumer's upstream list, the only place the pair lives
        $feeder->addDownstreamProcess($consumer);
        $this->assertTrue($consumer->getUpstreamProcesses()->contains($feeder));
    }

    #[Test]
    public function testCannotAddSelfAsUpstreamOrDownstream(): void
    {
        $process = new BusinessProcess();
        $process->setName('Self-Reference Test');

        $process->addUpstreamProcess($process);
        $process->addDownstreamProcess($process);

        $this->assertCount(0, $process->getUpstreamProcesses());
        $this->assertCount(0, $process->getDownstreamProcesses());
    }

    #[Test]
    public function testAddAndRemoveIdentifiedRisk(): void
    {
        $process = new BusinessProcess();
        $risk = new Risk();
        $risk->setTitle('Service Disruption Risk');

        $process->addIdentifiedRisk($risk);
        $this->assertCount(1, $process->getIdentifiedRisks());

        $process->removeIdentifiedRisk($risk);
        $this->assertCount(0, $process->getIdentifiedRisks());
    }

    #[Test]
    public function testGetBusinessImpactScoreCalculatesAverage(): void
    {
        $process = new BusinessProcess();
        $process->setReputationalImpact(5);
        $process->setRegulatoryImpact(4);
        $process->setOperationalImpact(3);

        // Average: (5 + 4 + 3) / 3 = 4
        $this->assertEquals(4, $process->getBusinessImpactScore());
    }

    #[Test]
    public function testGetBusinessImpactScoreRoundsCorrectly(): void
    {
        $process = new BusinessProcess();
        $process->setReputationalImpact(5);
        $process->setRegulatoryImpact(5);
        $process->setOperationalImpact(4);

        // Average: (5 + 5 + 4) / 3 = 4.666... rounds to 5
        $this->assertEquals(5, $process->getBusinessImpactScore());
    }

    #[Test]
    public function testGetSuggestedAvailabilityValueBasedOnRTO(): void
    {
        $process = new BusinessProcess();

        // RTO <= 1 hour = Very high (5)
        $process->setRto(1);
        $this->assertEquals(5, $process->getSuggestedAvailabilityValue());

        // RTO <= 4 hours = High (4)
        $process->setRto(3);
        $this->assertEquals(4, $process->getSuggestedAvailabilityValue());

        // RTO <= 24 hours = Medium (3)
        $process->setRto(12);
        $this->assertEquals(3, $process->getSuggestedAvailabilityValue());

        // RTO <= 72 hours = Low (2)
        $process->setRto(48);
        $this->assertEquals(2, $process->getSuggestedAvailabilityValue());

        // RTO > 72 hours = Very low (1)
        $process->setRto(100);
        $this->assertEquals(1, $process->getSuggestedAvailabilityValue());
    }

    #[Test]
    public function testGetProcessRiskLevelReturnsUnknownWhenNoRisks(): void
    {
        $process = new BusinessProcess();

        $this->assertEquals('unknown', $process->getProcessRiskLevel());
    }

    #[Test]
    public function testGetActiveRiskCountReturnsZeroWhenNoRisks(): void
    {
        $process = new BusinessProcess();

        $this->assertEquals(0, $process->getActiveRiskCount());
    }

    #[Test]
    public function testHasUnmitigatedHighRisksReturnsFalseWhenNoRisks(): void
    {
        $process = new BusinessProcess();

        $this->assertFalse($process->hasUnmitigatedHighRisks());
    }

    /**
     * Regression — the aggregation compared Risk::getStatus() (a RiskStatus
     * enum) with the string 'active', which never matched: every process with
     * risks reported 'low', zero active risks and no unmitigated high risks.
     */
    #[Test]
    public function testRiskAggregationCountsOpenRisksAndSkipsClosedOnes(): void
    {
        $process = new BusinessProcess();

        $high = new Risk();
        $high->setTitle('Ransomware');
        $high->setStatus(RiskStatus::InTreatment);
        $high->setProbability(5)->setImpact(4);
        $high->setResidualProbability(4)->setResidualImpact(4);

        $closed = new Risk();
        $closed->setTitle('Retired legacy system');
        $closed->setStatus(RiskStatus::Closed);
        $closed->setProbability(5)->setImpact(5);
        $closed->setResidualProbability(5)->setResidualImpact(5);

        $process->addIdentifiedRisk($high);
        $process->addIdentifiedRisk($closed);

        $this->assertSame(1, $process->getActiveRiskCount());
        $this->assertTrue($process->hasUnmitigatedHighRisks());
        $this->assertSame('high', $process->getProcessRiskLevel()); // residual 16 -> high band (12-19)
        $this->assertSame(4, $process->getSuggestedRTO()); // high band
    }

    #[Test]
    public function testRiskAggregationWithOnlyClosedRisksIsLow(): void
    {
        $process = new BusinessProcess();

        $closed = new Risk();
        $closed->setTitle('Closed risk');
        $closed->setStatus(RiskStatus::Closed);
        $closed->setResidualProbability(5)->setResidualImpact(5);
        $process->addIdentifiedRisk($closed);

        $this->assertSame(0, $process->getActiveRiskCount());
        $this->assertFalse($process->hasUnmitigatedHighRisks());
        $this->assertSame('low', $process->getProcessRiskLevel());
    }

    #[Test]
    public function testIsCriticalityAlignedReturnsTrueWhenNoRisks(): void
    {
        $process = new BusinessProcess();
        $process->setCriticality('critical');

        // Cannot validate without risk data
        $this->assertTrue($process->isCriticalityAligned());
    }

    #[Test]
    public function testGetSuggestedRTOReturnsCurrentRTOWhenNoRisks(): void
    {
        $process = new BusinessProcess();
        $process->setRto(24);

        // Should return current RTO when risk level is unknown
        $this->assertEquals(24, $process->getSuggestedRTO());
    }

    #[Test]
    public function testBusinessProcessCanStoreCompleteBIAData(): void
    {
        $process = new BusinessProcess();

        $process->setName('Customer Portal');
        $process->setCriticality('high');
        $process->setRto(2);
        $process->setRpo(1);
        $process->setMtpd(6);
        $process->setFinancialImpactPerHour('10000.00');
        $process->setFinancialImpactPerDay('240000.00');
        $process->setReputationalImpact(5);
        $process->setRegulatoryImpact(3);
        $process->setOperationalImpact(4);
        $process->setRecoveryStrategy('Use backup site');

        $this->assertEquals('Customer Portal', $process->getName());
        $this->assertEquals('high', $process->getCriticality());
        $this->assertEquals(2, $process->getRto());
        $this->assertEquals('10000.00', $process->getFinancialImpactPerHour());
        $this->assertEquals(4, $process->getBusinessImpactScore()); // (5+3+4)/3
        $this->assertEquals(4, $process->getSuggestedAvailabilityValue()); // RTO=2 -> High (4)
    }

    #[Test]
    public function testHandledRisksAreNotActiveOrUnmitigated(): void
    {
        $process = new BusinessProcess();
        foreach ([RiskStatus::Accepted, RiskStatus::Mitigated, RiskStatus::Treated, RiskStatus::Monitored, RiskStatus::Closed] as $status) {
            $risk = new Risk();
            $risk->setTitle('r');
            $risk->setStatus($status);
            $risk->setResidualProbability(5)->setResidualImpact(5);
            $process->addIdentifiedRisk($risk);
        }

        $this->assertSame(0, $process->getActiveRiskCount());
        $this->assertFalse($process->hasUnmitigatedHighRisks());
        $this->assertSame('low', $process->getProcessRiskLevel());
    }
}
