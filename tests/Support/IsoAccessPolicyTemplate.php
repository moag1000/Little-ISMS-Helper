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
        return self::ensureTopic($em, 'access_control');
    }

    /**
     * The row of any topic, built from the seed catalogue itself ({@see SeedIsoPolicyTemplatesCommand::TEMPLATES}) so a
     * test on another topic does not depend on what an earlier test or a seed left in the table.
     *
     * @return PolicyTemplate|null the row this call created (to remove in tearDown), null when it existed
     */
    public static function ensureTopic(EntityManagerInterface $em, string $topic): ?PolicyTemplate
    {
        $row = null;
        foreach (SeedIsoPolicyTemplatesCommand::TEMPLATES as $candidate) {
            if ($candidate['topic'] === $topic) {
                $row = $candidate;
            }
        }
        if ($row === null) {
            throw new \LogicException(sprintf('No seed template for topic "%s".', $topic));
        }
        $existing = $em->getRepository(PolicyTemplate::class)->findOneBy(['key' => $row['key']]);
        if ($existing instanceof PolicyTemplate) {
            return null;
        }
        $template = (new PolicyTemplate())
            ->setKey($row['key'])
            ->setStandard(SeedIsoPolicyTemplatesCommand::STANDARD)
            ->setTopic($row['topic'])
            ->setDocumentType($row['document_type'])
            ->setNormRef($row['norm_ref'])
            ->setTitleTranslationKey(SeedIsoPolicyTemplatesCommand::titleTranslationKey($row['translation_topic']))
            ->setBodyTranslationKey(SeedIsoPolicyTemplatesCommand::bodyTranslationKey($row['translation_topic']))
            ->setLinkedAnnexAControls($row['linked_annex_a_controls'])
            ->setAffectedFunctions($row['affected_functions'])
            ->setReviewIntervalMonths($row['review_interval_months'])
            ->setApprovalChain($row['approval_chain'])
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
