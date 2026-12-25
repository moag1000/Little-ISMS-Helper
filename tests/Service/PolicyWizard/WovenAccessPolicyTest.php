<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Service\PolicyWizard\WizardOrchestrator;
use App\Service\PolicyWizard\WizardStepKeys;
use App\Tests\Support\IsoAccessPolicyTemplate;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/**
 * The access policy is one text for every norm: the norm references stand in one table at the
 * start, a further norm changes sentences in place, nothing is appended as "Ergänzung", and an
 * ISO-only organisation gets neither the other norms' rows nor their sentences.
 */
final class WovenAccessPolicyTest extends KernelTestCase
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
        $id = uniqid('wap_', true);
        $this->tenant = (new Tenant())->setName('Woven ' . $id)->setCode('wap_' . substr(md5($id), 0, 12));
        $this->tenant->setLegalName('Muster Maschinenbau GmbH');
        $this->em->persist($this->tenant);
        $this->user = (new User())->setEmail($id . '@example.test')->setFirstName('Clara')->setLastName('Ciso');
        $this->user->setRoles(['ROLE_USER', 'ROLE_CISO'])->setPassword('x')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($this->user);
        $this->em->flush();
        $this->createdTemplate = IsoAccessPolicyTemplate::ensure($this->em);
    }

    protected function tearDown(): void
    {
        if (isset($this->em) && $this->em->isOpen()) {
            try {
                foreach ([Document::class, WizardRun::class] as $class) {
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
            IsoAccessPolicyTemplate::remove($this->em, $this->createdTemplate);
        }
        parent::tearDown();
    }

    #[Test]
    public function furtherNormsAreWovenInAndListedInTheTable(): void
    {
        $body = $this->generate(['iso27001', 'dora', 'nis2']);

        self::assertStringContainsString('## Normbezüge', $body);
        self::assertStringContainsString('| DORA (Verordnung (EU) 2022/2554) | Art. 9(4)(c) | 2, 3, 7, 8, 9, 11 |', $body);
        self::assertStringContainsString('|  | Art. 9(4)(d) | 6, 10 |', $body);
        self::assertStringContainsString('|  | RTS (EU) 2024/1774 Art. 21 |', $body);
        // Open words refer to the Leitlinie; the number stands there only.
        self::assertStringContainsString('„unverzüglich“', $body);
        self::assertStringNotContainsString('umgehend', $body);
        self::assertStringNotContainsString('NIS-2 (Richtlinie', $body, 'a DORA entity is outside the NIS-2 duties (§ 28 Abs. 6 Nr. 1 BSIG)');
        self::assertStringContainsString('| NIS-2 (Richtlinie (EU) 2022/2555) | Art. 21(2)(i) |', $this->generate(['iso27001', 'nis2']));
        self::assertStringContainsString('keine dauerhaften privilegierten Rechte', $body, 'the DORA rule sits in section 8');
        self::assertStringNotContainsString('Ergänzung', $body);
        self::assertStringNotContainsString('Norm-Anker', $body);
        self::assertStringNotContainsString('{{', $body);
        self::assertLessThan(strpos($body, '## 1. Zweck'), strpos($body, '## Normbezüge'), 'the table opens the policy');
    }

    #[Test]
    public function anIsoOnlyOrganisationSeesNoOtherNorm(): void
    {
        $body = $this->generate(['iso27001']);

        self::assertStringContainsString('| ISO/IEC 27001:2022 | A.5.15 | 1, 3 |', $body);
        self::assertDoesNotMatchRegularExpression('/\b(DORA|NIS-?2|BSI|C5|TISAX|SOC 2)\b/u', $body);
        self::assertStringNotContainsString('kritische oder wichtige Funktionen', $body);
    }

    /** @param list<string> $standards */
    private function generate(array $standards): string
    {
        $container = self::getContainer();
        $orchestrator = $container->get(WizardOrchestrator::class);

        return $container->get(LocaleSwitcher::class)->runWithLocale('de', function () use ($orchestrator, $standards): string {
            $run = $orchestrator->start($this->tenant, $this->user, $standards, WizardStepKeys::MODE_TARGETED);
            $run->setInputs([WizardStepKeys::STEP_WELCOME => ['standards' => $standards, 'mode' => WizardStepKeys::MODE_TARGETED]]);
            $run->setTargetedTopics(['access_control']);
            $ids = $orchestrator->complete($run)['document_ids'];
            self::assertNotEmpty($ids);

            return (string) $this->em->find(Document::class, $ids[0])?->getPolicyBody();
        });
    }
}
