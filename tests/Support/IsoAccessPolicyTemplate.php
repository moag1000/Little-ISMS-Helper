<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Entity\PolicyTemplate;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The ISO access policy template as the seed migration writes it. The CI test database is built with
 * `schema:create`, so the global template catalogue is empty there; tests that generate a policy add
 * this one row when it is missing and take it away again.
 */
final class IsoAccessPolicyTemplate
{
    /** @return PolicyTemplate|null the row this call created (to remove in tearDown), null when it existed */
    public static function ensure(EntityManagerInterface $em): ?PolicyTemplate
    {
        $existing = $em->getRepository(PolicyTemplate::class)->findOneBy(['key' => 'iso27001.access_control']);
        if ($existing instanceof PolicyTemplate) {
            return null;
        }
        $template = (new PolicyTemplate())
            ->setKey('iso27001.access_control')
            ->setStandard(SeedIsoPolicyTemplatesCommand::STANDARD)
            ->setTopic('access_control')
            ->setDocumentType('policy')
            ->setNormRef('A.5.15')
            ->setTitleTranslationKey(SeedIsoPolicyTemplatesCommand::titleTranslationKey('access_control'))
            ->setBodyTranslationKey(SeedIsoPolicyTemplatesCommand::bodyTranslationKey('access_control'))
            ->setLinkedAnnexAControls(['A.5.15', 'A.5.16', 'A.5.17', 'A.5.18', 'A.8.2', 'A.8.3', 'A.8.4', 'A.8.5'])
            ->setAffectedFunctions(['CISO', 'IT_OPERATIONS'])
            ->setReviewIntervalMonths(12)
            ->setApprovalChain(['ROLE_CISO'])
            ->setIsActive(true)
            ->setVersion(1);
        $em->persist($template);
        $em->flush();

        return $template;
    }

    /** Takes away the row {@see ensure()} created, whatever the test's own cleanup managed. */
    public static function remove(EntityManagerInterface $em, ?PolicyTemplate $created): void
    {
        if ($created === null || $created->getId() === null) {
            return;
        }
        try {
            $connection = $em->getConnection();
            $connection->executeStatement('UPDATE document SET generated_from_template_id = NULL WHERE generated_from_template_id = ?', [$created->getId()]);
            $connection->executeStatement('DELETE FROM policy_template WHERE id = ?', [$created->getId()]);
        } catch (\Throwable) {
            // a test that left other rows pointing at it has failed already
        }
    }
}
