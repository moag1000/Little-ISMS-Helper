<?php

declare(strict_types=1);

namespace App\Tests\Service\Suggestion\Kind;

use App\Entity\Document;
use App\Entity\RecurringDuty;
use App\Entity\Suggestion;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\SingleTopicPolicyRun;
use App\Service\Suggestion\Kind\PolicyRevisionKind;
use App\Service\Suggestion\StaleSuggestionException;
use App\Service\Suggestion\SuggestionQueue;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * A value the access policy states is changed in the duty calendar: the policy gets a
 * revision suggestion that names the old and new value; accepting it yields a new draft
 * with the new value, and a suggestion whose values moved on is stale.
 */
final class PolicyRevisionKindTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private ?\App\Entity\PolicyTemplate $createdTemplate = null;

    protected function setUp(): void
    {
        self::bootKernel();
        try {
            $this->em = self::getContainer()->get(EntityManagerInterface::class);
            $this->em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable $e) {
            self::markTestSkipped('Database not available: ' . $e->getMessage());
        }
        $id = uniqid('prk_', true);
        $this->tenant = (new Tenant())->setName('Revision ' . $id)->setCode('prk_' . substr(md5($id), 0, 12));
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
        $this->createdTemplate = \App\Tests\Support\IsoAccessPolicyTemplate::ensure($this->em);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->isOpen()) {
            try {
                foreach ([Suggestion::class, Document::class, WizardRun::class, RecurringDuty::class] as $class) {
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
            \App\Tests\Support\IsoAccessPolicyTemplate::remove($this->em, $this->createdTemplate);
        }
        parent::tearDown();
    }

    #[Test]
    public function aChangedIntervalYieldsARevisionWithTheDifference(): void
    {
        $container = self::getContainer();
        $kind = $container->get(PolicyRevisionKind::class);
        $ids = $container->get(SingleTopicPolicyRun::class)->generate($this->tenant, $this->user, 'access_control');
        self::assertCount(1, $ids);

        self::assertSame([], iterator_to_array($kind->generate($this->tenant), false), 'unchanged values, no suggestion');

        $duty = new RecurringDuty($this->tenant, 'privileged_access_review', 6, new \DateTimeImmutable('+6 months'));
        $this->em->persist($duty);
        $this->em->flush();

        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        $revision = array_shift($drafts);
        self::assertInstanceOf(\App\Service\Suggestion\SuggestionDraft::class, $revision);
        self::assertSame($ids[0], $revision->subjectId());
        self::assertStringContainsString('3 → 6', $revision->rationale);

        $suggestion = $container->get(SuggestionQueue::class)->offer($this->tenant, $kind, $revision);
        self::assertInstanceOf(Suggestion::class, $suggestion);
        $draft = $kind->apply($suggestion, $this->user, null);

        self::assertInstanceOf(Document::class, $draft);
        self::assertSame($ids[0], $draft->getId(), 'a draft is updated in place; an approved policy gets a new draft');
        self::assertStringContainsString('alle 6 Monate', (string) $draft->getPolicyBody());

        $duty->setIntervalMonths(12);
        $this->em->flush();
        $this->expectException(StaleSuggestionException::class);
        $kind->apply($suggestion, $this->user, null);
    }

    #[Test]
    public function aReworkedTemplateTextYieldsARevisionAndOnlyOnce(): void
    {
        $container = self::getContainer();
        $kind = $container->get(PolicyRevisionKind::class);
        $ids = $container->get(SingleTopicPolicyRun::class)->generate($this->tenant, $this->user, 'access_control');
        $document = $this->em->find(Document::class, $ids[0]);
        self::assertInstanceOf(Document::class, $document);
        $stored = $document->getSubstitutionVariables() ?? [];
        self::assertArrayHasKey('_text_hash', $stored, 'a generated policy records which wording it was made from');

        // The template wording moved on since: the stored fingerprint is another one (or missing: generated before it existed).
        $document->setSubstitutionVariables(array_merge($stored, ['_text_hash' => 'older-wording']));
        $this->em->flush();

        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        self::assertStringContainsString('Wortlaut der Vorlage', $drafts[0]->rationale);

        $suggestion = $container->get(SuggestionQueue::class)->offer($this->tenant, $kind, $drafts[0]);
        self::assertInstanceOf(Suggestion::class, $suggestion);
        $draft = $kind->apply($suggestion, $this->user, null);

        self::assertSame($stored['_text_hash'], ($draft->getSubstitutionVariables() ?? [])['_text_hash']);
        self::assertSame([], iterator_to_array($kind->generate($this->tenant), false), 'the new draft carries the current wording');
    }

    #[Test]
    public function aHandEditedPolicyNamesTheEditInTheProposalAndTheSuccessorKeepsTheTrace(): void
    {
        $container = self::getContainer();
        $kind = $container->get(PolicyRevisionKind::class);
        $ids = $container->get(SingleTopicPolicyRun::class)->generate($this->tenant, $this->user, 'access_control');
        $document = $this->em->find(Document::class, $ids[0]);
        self::assertInstanceOf(Document::class, $document);
        $document->setSubstitutionVariables(array_merge($document->getSubstitutionVariables() ?? [], ['_text_hash' => 'older-wording']));
        $document->setPolicyBodyEditedAt(new \DateTimeImmutable('2026-12-01'));
        $this->em->flush();

        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts);
        self::assertStringContainsString('01.12.2026', $drafts[0]->rationale, 'the hand edit is named before anyone accepts');
        self::assertStringContainsString('von Hand', $drafts[0]->rationale);
    }

    #[Test]
    public function aNormTheOrganisationIsSubjectToSinceTheRunYieldsARevisionWithThatNorm(): void
    {
        $container = self::getContainer();
        $kind = $container->get(PolicyRevisionKind::class);
        // The catalogue of the test database may be empty: this test brings the topic it generates.
        $incidentTemplate = \App\Tests\Support\IsoAccessPolicyTemplate::ensureTopic($this->em, 'incident_management');
        try {
            $this->generateIncidentRevision($container, $kind);
        } finally {
            \App\Tests\Support\IsoAccessPolicyTemplate::remove($this->em, $incidentTemplate);
        }
    }

    private function generateIncidentRevision(\Psr\Container\ContainerInterface $container, PolicyRevisionKind $kind): void
    {
        $container->get(SingleTopicPolicyRun::class)->generate($this->tenant, $this->user, 'incident_management');
        self::assertSame([], iterator_to_array($kind->generate($this->tenant), false), 'nothing changed yet');

        $this->tenant->setNis2Classification(Tenant::NIS2_IMPORTANT);
        $this->em->flush();

        $drafts = iterator_to_array($kind->generate($this->tenant), false);
        self::assertCount(1, $drafts, 'a later NIS-2 classification is a change of the text');

        $suggestion = $container->get(SuggestionQueue::class)->offer($this->tenant, $kind, $drafts[0]);
        self::assertInstanceOf(Suggestion::class, $suggestion);
        $draft = $kind->apply($suggestion, $this->user, null);
        self::assertContains('nis2', (array) $draft->getGeneratedFromWizardRun()?->getStandardsAdopted());
        self::assertStringContainsString('NIS-2', (string) $draft->getPolicyBody());
    }

    #[Test]
    public function aPolicyInReviewIsNeitherOverwrittenNorProposed(): void
    {
        $container = self::getContainer();
        $run = $container->get(SingleTopicPolicyRun::class);
        $ids = $run->generate($this->tenant, $this->user, 'access_control');
        $document = $this->em->find(Document::class, $ids[0]);
        self::assertInstanceOf(Document::class, $document);
        self::assertSame('Zugriffsrichtlinie', $document->getOriginalFilename(), 'the title people see, not a file name');
        self::assertStringStartsWith('Diese Richtlinie', (string) $document->getDescription(), 'summary = first prose paragraph');
        self::assertStringNotContainsString('**', (string) $document->getDescription());

        $this->em->getConnection()->executeStatement("UPDATE document SET status = 'in_review' WHERE id = ?", [$ids[0]]);
        $this->em->refresh($document);
        $sent = $document->getPolicyBody();
        $this->em->persist(new RecurringDuty($this->tenant, 'privileged_access_review', 6, new \DateTimeImmutable('+6 months')));
        $this->em->flush();

        self::assertSame([], iterator_to_array($container->get(PolicyRevisionKind::class)->generate($this->tenant), false), 'no suggestion while in review');
        self::assertSame($ids, $run->generate($this->tenant, $this->user, 'access_control'));
        $this->em->refresh($document);
        self::assertSame($sent, $document->getPolicyBody(), 'the reviewers keep the text they were sent');
        self::assertSame('in_review', $document->getStatus());
    }
}
