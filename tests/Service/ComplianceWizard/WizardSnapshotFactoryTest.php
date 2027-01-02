<?php

declare(strict_types=1);

namespace App\Tests\Service\ComplianceWizard;

use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardSession;
use App\Service\ComplianceWizard\UnavailableWizardCatalogue;
use App\Service\ComplianceWizard\WizardSnapshotFactory;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WizardSnapshotFactoryTest extends TestCase
{
    #[Test]
    public function snapshotCarriesScoreCategoriesAndStepCounts(): void
    {
        $tenant = new Tenant();
        $user = new User();
        $result = [
            'overall_score' => 72.6,
            'categories' => ['a' => ['x' => 1], 'b' => ['x' => 2]],
            'recommendations' => ['r'],
            'critical_gaps' => ['g'],
        ];

        $session = (new WizardSnapshotFactory())->build('nis2', $tenant, $user, $result);

        self::assertSame($tenant, $session->getTenant());
        self::assertSame($user, $session->getUser());
        self::assertSame('nis2', $session->getWizardType());
        self::assertSame(WizardSession::STATUS_COMPLETED, $session->getStatus());
        self::assertSame(72, $session->getOverallScore());
        self::assertSame(2, $session->getTotalSteps());
        self::assertSame(['a', 'b'], $session->getCompletedCategories());
        self::assertSame(['r'], $session->getRecommendations());
        self::assertSame(['g'], $session->getCriticalGaps());
    }

    #[Test]
    public function emptyResultKeepsOneTotalStep(): void
    {
        $session = (new WizardSnapshotFactory())->build('dora', new Tenant(), new User(), []);

        self::assertSame(1, $session->getTotalSteps());
        self::assertSame(0, $session->getOverallScore());
    }

    #[Test]
    public function unknownWizardCodeFallsBackToIso27001(): void
    {
        self::assertSame(WizardSession::WIZARD_ISO27001, WizardSnapshotFactory::sessionType('nope'));
        self::assertSame('dora', WizardSnapshotFactory::sessionType('dora'));
    }

    #[Test]
    public function wizardsWithInactiveModulesAreListedWithTheMissingOnes(): void
    {
        $unavailable = (new UnavailableWizardCatalogue())->unavailable(['controls']);

        self::assertArrayNotHasKey('iso27001', $unavailable);
        self::assertSame(['incidents'], $unavailable['nis2']['missing_modules']);
        self::assertSame(['bcm', 'incidents'], $unavailable['dora']['missing_modules']);
        self::assertSame(['assets'], $unavailable['tisax']['missing_modules']);
        self::assertSame([], (new UnavailableWizardCatalogue())->unavailable(['controls', 'incidents', 'bcm', 'assets']));
    }
}
