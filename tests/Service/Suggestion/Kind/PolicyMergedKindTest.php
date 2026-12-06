<?php

declare(strict_types=1);

namespace App\Tests\Service\Suggestion\Kind;

use App\Command\SeedIsoPolicyTemplatesCommand;
use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\SingleTopicPolicyRun;
use App\Service\Suggestion\Kind\PolicyMergedKind;
use App\Service\Suggestion\StaleSuggestionException;
use App\Service\Suggestion\SuggestionDraft;
use App\Service\Suggestion\SuggestionQueue;
use App\Service\TenantContext;
use App\Tests\Support\IsoAccessPolicyTemplate;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * An organisation still has an identity management policy after that topic was merged into the access policy:
 * first the access policy is proposed for generation, nothing while the new version waits for approval, then the
 * old policy is proposed for archiving. An access policy from before the merge does not count, and nothing is
 * archived before a person accepts.
 */
final class PolicyMergedKindTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private ?PolicyTemplate $accessTemplate = null;
    private ?PolicyTemplate $identityTemplate = null;

    protected function setUp(): void
    {
        self::bootKernel();
        try {
            $this->em = self::getContainer()->get(EntityManagerInterface::class);
            $this->em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Database not available: ' . $e->getMessage());
        }
        $id = uniqid('pmk_', true);
        $this->tenant = (new Tenant())->setName('Merged ' . $id)->setCode('pmk_' . substr(md5($id), 0, 12));
        $this->tenant->setLegalName('Muster Maschinenbau GmbH');
        $this->em->persist($this->tenant);
        $this->user = new User();
        $this->user->setEmail($id . '@example.test');
        $this->user->setFirstName('Clara');
        $this->user->setLastName('Ciso');
        $this->user->setRoles(['ROLE_USER', 'ROLE_CISO']);
        $this->user->setPassword('x');
        $this->user->setTenant($this->tenant);
        $this->user->setIsActive(true);
        $this->em->persist($this->user);
        $this->em->flush();
        $this->accessTemplate = IsoAccessPolicyTemplate::ensure($this->em);
        $this->identityTemplate = $this->em->getRepository(PolicyTemplate::class)->findOneBy(['key' => 'iso27001.identity_management']) === null
            ? $this->retiredIdentityTemplate()
            : null;
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->isOpen()) {
            try {
                foreach ([Suggestion::class, Document::class, WizardRun::class] as $class) {
                    foreach ($this->em->getRepository($class)->findBy(['tenant' => $this->tenant]) as $row) {
                        $this->em->remove($row);
                    }
                }
                $this->em->remove($this->user);
                $this->em->remove($this->tenant);
                $this->em->flush();
            } catch (\Throwable) {
                // tolerated like the other database tests
            }
        }
        if (isset($this->em)) {
            IsoAccessPolicyTemplate::remove($this->em, $this->identityTemplate);
            IsoAccessPolicyTemplate::remove($this->em, $this->accessTemplate);
        }
        parent::tearDown();
    }

    #[Test]
    public function aMergedPolicyLeadsToTheReceivingPolicyAndIsArchivedOnlyAfterItsApproval(): void
    {
        $container = self::getContainer();
        $kind = $container->get(PolicyMergedKind::class);
        $queue = $container->get(SuggestionQueue::class);
        $merged = $this->identityPolicy();

        // Step 1: the access policy does not exist yet → generate it.
        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        self::assertInstanceOf(SuggestionDraft::class, $drafts[0]);
        self::assertSame('generate', $drafts[0]->payload['step']);
        $suggestion = $queue->offer($this->tenant, $kind, $drafts[0]);
        self::assertInstanceOf(Suggestion::class, $suggestion);
        $access = $kind->apply($suggestion, $this->user, null);
        self::assertInstanceOf(Document::class, $access);
        self::assertSame('access_control', $access->getGeneratedFromTemplate()?->getTopic());
        self::assertSame('draft', $merged->getStatus(), 'generating archives nothing');

        // While the new access policy waits for approval, nothing is proposed.
        self::assertCount(0, iterator_to_array($kind->generate($this->tenant), false));

        // An access policy generated before the merge does not contain the merged text.
        $connection = $this->em->getConnection();
        $connection->executeStatement("UPDATE document SET status = 'approved', uploaded_at = '2026-01-01 00:00:00' WHERE id = ?", [$access->getId()]);
        $this->em->refresh($access);
        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        self::assertSame('generate', $drafts[0]->payload['step']);

        // Step 2: approved after the merge → archive the merged policy, once a person accepts.
        $connection->executeStatement('UPDATE document SET uploaded_at = CURRENT_TIMESTAMP WHERE id = ?', [$access->getId()]);
        $this->em->refresh($access);
        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        self::assertSame('archive', $drafts[0]->payload['step']);
        self::assertSame('draft', $merged->getStatus(), 'proposing archives nothing');
        $archive = $queue->offer($this->tenant, $kind, $drafts[0]);
        self::assertInstanceOf(Suggestion::class, $archive);

        // Accepting runs in the request of the accepting person, with their organisation in the tenant context.
        $container->get(TenantContext::class)->runAs($this->tenant, fn () => $kind->apply($archive, $this->user, null));
        $this->em->refresh($merged);
        self::assertSame('archived', $merged->getStatus());
        self::assertCount(0, iterator_to_array($kind->generate($this->tenant), false), 'done: nothing left to propose');

        $this->expectException(StaleSuggestionException::class);
        $container->get(TenantContext::class)->runAs($this->tenant, fn () => $kind->apply($archive, $this->user, null));
    }

    /**
     * A current identity management policy of this organisation, as generated while the topic still had a template.
     * The retired template no longer renders (its text is now the access policy's), so a generated policy is pointed
     * at it, as the migration leaves existing documents.
     */
    private function identityPolicy(): Document
    {
        $template = $this->em->getRepository(PolicyTemplate::class)->findOneBy(['key' => 'iso27001.identity_management']);
        self::assertInstanceOf(PolicyTemplate::class, $template);
        $ids = self::getContainer()->get(SingleTopicPolicyRun::class)->generate($this->tenant, $this->user, 'access_control');
        self::assertCount(1, $ids);
        $document = $this->em->find(Document::class, $ids[0]);
        self::assertInstanceOf(Document::class, $document);
        $document->setGeneratedFromTemplate($template);
        $this->em->flush();

        return $document;
    }

    /** The retired template row as the migration leaves it (text keys of the access policy: the old ones are gone). */
    private function retiredIdentityTemplate(): PolicyTemplate
    {
        self::assertArrayHasKey('identity_management', SeedIsoPolicyTemplatesCommand::RETIRED_TOPICS);
        $template = (new PolicyTemplate())
            ->setKey('iso27001.identity_management')
            ->setStandard(SeedIsoPolicyTemplatesCommand::STANDARD)
            ->setTopic('identity_management')
            ->setDocumentType('policy')
            ->setNormRef('A.5.16')
            ->setTitleTranslationKey(SeedIsoPolicyTemplatesCommand::titleTranslationKey('access_control'))
            ->setBodyTranslationKey(SeedIsoPolicyTemplatesCommand::bodyTranslationKey('access_control'))
            ->setLinkedAnnexAControls(['A.5.16'])
            ->setReviewIntervalMonths(12)
            ->setApprovalChain(['ROLE_CISO'])
            ->setIsActive(false)
            ->setVersion(1);
        $this->em->persist($template);
        $this->em->flush();

        return $template;
    }
}
