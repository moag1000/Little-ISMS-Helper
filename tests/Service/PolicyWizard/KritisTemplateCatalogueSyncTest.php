<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Command\SeedKritisPolicyTemplatesCommand;
use App\Entity\PolicyTemplate;
use App\Repository\PolicyTemplateRepository;
use App\Service\PolicyWizard\KritisTemplateCatalogueSync;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The post-update step aligns legal anchors of seeded KRITIS templates; it never creates rows
 * and never touches templates of another standard.
 */
final class KritisTemplateCatalogueSyncTest extends TestCase
{
    private function template(string $standard, string $normRef, int $interval): PolicyTemplate
    {
        $template = new PolicyTemplate();
        $template->setStandard($standard);
        $template->setNormRef($normRef);
        $template->setReviewIntervalMonths($interval);

        return $template;
    }

    #[Test]
    public function outdatedAnchorsAreAlignedAndCurrentRowsAreLeftAlone(): void
    {
        $old = $this->template('kritis', 'BSIG § 8a + BSI-KritisV § 6 + TKG § 165', 24);
        $rows = SeedKritisPolicyTemplatesCommand::TEMPLATES;
        $current = $this->template('kritis', $rows[1]['norm_ref'], $rows[1]['review_interval_months']);
        $foreign = $this->template('other', 'x', 12);

        $repo = $this->createStub(PolicyTemplateRepository::class);
        $repo->method('findOneByKey')->willReturnCallback(static fn (string $key): ?PolicyTemplate => match ($key) {
            $rows[0]['key'] => $old,
            $rows[1]['key'] => $current,
            $rows[2]['key'] => $foreign,
            default => null,
        });
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('flush');
        $em->expects($this->never())->method('persist');

        $this->assertSame(1, (new KritisTemplateCatalogueSync($em, $repo))->sync());
        $this->assertSame($rows[0]['norm_ref'], $old->getNormRef());
        $this->assertSame($rows[0]['review_interval_months'], $old->getReviewIntervalMonths());
        $this->assertSame('x', $foreign->getNormRef());
        $this->assertSame(12, $foreign->getReviewIntervalMonths());
    }

    #[Test]
    public function nothingToDoWritesNothing(): void
    {
        $repo = $this->createStub(PolicyTemplateRepository::class);
        $repo->method('findOneByKey')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->never())->method('flush');

        $this->assertSame(0, (new KritisTemplateCatalogueSync($em, $repo))->sync());
    }
}
