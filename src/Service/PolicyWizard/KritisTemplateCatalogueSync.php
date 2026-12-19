<?php

declare(strict_types=1);

namespace App\Service\PolicyWizard;

use App\Command\SeedKritisPolicyTemplatesCommand;
use App\Repository\PolicyTemplateRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Brings the legal anchors of already seeded KRITIS sector templates in line with the catalogue in
 * {@see SeedKritisPolicyTemplatesCommand::TEMPLATES} after a deploy (post-update step, no command line).
 *
 * Only `norm_ref` and `review_interval_months` are touched, only on existing rows of the `kritis`
 * standard. The texts come from the translation files and arrive with the code; documents already
 * generated from a template keep what they were generated with. Nothing is created here (a missing
 * template is seeded by `app:policy-wizard:seed-kritis`).
 */
final class KritisTemplateCatalogueSync
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PolicyTemplateRepository $templates,
    ) {
    }

    /** @return int number of templates changed */
    public function sync(): int
    {
        $changed = 0;
        foreach (SeedKritisPolicyTemplatesCommand::TEMPLATES as $row) {
            $template = $this->templates->findOneByKey($row['key']);
            if ($template === null || $template->getStandard() !== SeedKritisPolicyTemplatesCommand::STANDARD) {
                continue;
            }
            if ($template->getNormRef() === $row['norm_ref']
                && $template->getReviewIntervalMonths() === $row['review_interval_months']) {
                continue;
            }
            $template->setNormRef($row['norm_ref']);
            $template->setReviewIntervalMonths($row['review_interval_months']);
            $template->setUpdatedAt(new \DateTimeImmutable());
            ++$changed;
        }
        if ($changed > 0) {
            $this->entityManager->flush();
        }

        return $changed;
    }
}
