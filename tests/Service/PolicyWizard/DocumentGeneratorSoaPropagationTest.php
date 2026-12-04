<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Control;
use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Entity\Tenant;
use App\Entity\User;
use App\Entity\WizardRun;
use App\Repository\ControlRepository;
use App\Repository\DocumentControlLinkRepository;
use App\Repository\DocumentRepository;
use App\Repository\PolicyTemplateRepository;
use App\Repository\TagRepository;
use App\Service\PolicyWizard\DocumentGenerator;
use App\Service\PolicyWizard\VariableCollector;
use App\Service\PolicyWizard\WizardStepKeys;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

/**
 * Policy-Wizard — a generated DRAFT is no evidence (N0, 2026-12).
 *
 * Generation leaves the SoA alone: no control status moves, no control link is
 * written. Both happen on approval ({@see \App\EventListener\DocumentApprovalListener},
 * covered by DocumentApprovalListenerTest). Mutation check: put a
 * `setImplementationStatus('in_progress')` back into the generator and the first test
 * turns red.
 */
#[AllowMockObjectsWithoutExpectations]
final class DocumentGeneratorSoaPropagationTest extends TestCase
{
    /** @var list<object> */
    private array $persisted = [];


    protected function setUp(): void
    {
        $this->persisted = [];
    }

    private function makeTenant(int $id = 41): Tenant
    {
        $stub = $this->createStub(Tenant::class);
        $stub->method('getId')->willReturn($id);
        $stub->method('getLegalName')->willReturn('TestCo GmbH');
        $stub->method('getName')->willReturn('TestCo');
        return $stub;
    }

    private function makeUser(int $id = 9): User
    {
        $stub = $this->createStub(User::class);
        $stub->method('getId')->willReturn($id);
        $stub->method('getFullName')->willReturn('Tester User');
        $stub->method('getEmail')->willReturn('tester@example.com');
        return $stub;
    }

    private function makeTemplate(int $id, string $topic, array $linkedAnnexA): PolicyTemplate
    {
        $template = new PolicyTemplate();
        $template->setKey('iso27001.' . $topic);
        $template->setStandard('iso27001');
        $template->setTopic($topic);
        $template->setDocumentType('policy');
        $template->setTitleTranslationKey('policy.iso27001.' . $topic . '.v1.title');
        $template->setBodyTranslationKey('policy.iso27001.' . $topic . '.v1.body');
        $template->setLinkedAnnexAControls($linkedAnnexA);
        $template->setVersion(1);

        $reflection = new \ReflectionProperty(PolicyTemplate::class, 'id');
        $reflection->setValue($template, $id);
        return $template;
    }

    private function makeControl(int $id, string $controlId, string $impl = 'not_started'): Control
    {
        $c = new Control();
        $c->setControlId($controlId);
        $c->setName('Control ' . $controlId);
        $c->setDescription('desc');
        $c->setCategory('cat');
        $c->setApplicable(false);
        $c->setImplementationStatus($impl);
        $reflection = new \ReflectionProperty(Control::class, 'id');
        $reflection->setValue($c, $id);
        return $c;
    }

    private function makeRun(Tenant $tenant, string $mode = WizardStepKeys::MODE_FULL): WizardRun
    {
        $run = new WizardRun();
        $run->setTenant($tenant);
        $run->setStandardsAdopted(['iso27001']);
        $run->setMode($mode);
        $run->setStartedByUser($this->makeUser());
        $run->setInputs([
            WizardStepKeys::STEP_ORG_SCOPE => [
                'legal_name'      => 'TestCo GmbH',
                'scope_statement' => 'Whole company.',
            ],
        ]);
        $reflection = new \ReflectionProperty(WizardRun::class, 'id');
        $reflection->setValue($run, 77);
        return $run;
    }

    /**
     * @param list<PolicyTemplate>      $templates
     * @param array<string, Control>    $controlsByRef
     */
    private function makeGenerator(array $templates, array $controlsByRef): DocumentGenerator
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
            if ($entity instanceof Document && $entity->getId() === null) {
                $reflection = new \ReflectionProperty(Document::class, 'id');
                $reflection->setValue($entity, count($this->persisted) + 2000);
            }
        });
        $em->method('flush');
        $em->method('wrapInTransaction')->willReturnCallback(function (callable $cb) {
            try {
                return $cb(null);
            } catch (Throwable $error) {
                throw $error;
            }
        });

        $templateRepo = $this->createMock(PolicyTemplateRepository::class);
        $templateRepo->method('findActiveByStandard')->willReturnCallback(
            static fn (string $standard) => array_values(array_filter(
                $templates,
                static fn (PolicyTemplate $t): bool => $t->getStandard() === $standard,
            )),
        );

        $controlRepo = $this->createMock(ControlRepository::class);
        $controlRepo->method('findOneBy')->willReturnCallback(
            static function (array $criteria) use ($controlsByRef): ?Control {
                $cid = $criteria['controlId'] ?? null;
                if (!is_string($cid)) {
                    return null;
                }
                return $controlsByRef[$cid] ?? null;
            },
        );

        $dclRepo = $this->createMock(DocumentControlLinkRepository::class);
        $dclRepo->method('findOneByDocumentAndControl')->willReturn(null);

        $documentRepo = $this->createMock(DocumentRepository::class);
        $documentRepo->method('findOneBy')->willReturn(null);

        $tagRepo = $this->createMock(TagRepository::class);
        $tagRepo->method('findOneByName')->willReturn(null);

        $variableCollector = $this->createMock(VariableCollector::class);
        $variableCollector->method('collectFor')->willReturn([
            'tenant.legal_name' => 'TestCo GmbH',
            'tenant.scope_statement' => 'Whole company.',
        ]);

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $key): string => match (true) {
                str_ends_with($key, '.title') => 'Title for ' . $key,
                str_ends_with($key, '.body')  => "Body for {$key}\n\nTenant: TestCo GmbH / Scope: Whole company.",
                default                       => $key,
            },
        );

        return new DocumentGenerator(
            $em,
            $templateRepo,
            $documentRepo,
            $tagRepo,
            $variableCollector,
            $translator,
            null, // documentSectionRepository
            new \Psr\Log\NullLogger(),
            null, // doraExtensionCatalogue
            null, // policySettingProvider
            null, // gdprSectionCatalogue
        );
    }

    #[Test]
    public function testGeneratingADraftMovesNoControlAndWritesNoLink(): void
    {
        $tenant = $this->makeTenant();
        $templates = [
            $this->makeTemplate(1, 'access_control', ['A.5.15']),
            $this->makeTemplate(2, 'cryptography', ['A.8.24']),
        ];
        $controls = [
            '5.15' => $this->makeControl(501, '5.15', 'not_implemented'),
            '8.24' => $this->makeControl(502, '8.24', 'not_implemented'),
        ];
        $generator = $this->makeGenerator($templates, $controls);

        $generator->generate($this->makeRun($tenant));

        foreach ($controls as $control) {
            self::assertSame('not_implemented', $control->getImplementationStatus(), 'a draft must not move the SoA');
            self::assertCount(0, $control->getEvidenceDocuments(), 'a draft is no evidence');
        }
        self::assertSame([], array_filter(
            $this->persisted,
            static fn (object $o): bool => $o instanceof \App\Entity\DocumentControlLink,
        ), 'control links are written on approval');
    }

    #[Test]
    public function testSandboxRunPersistsNothing(): void
    {
        $tenant = $this->makeTenant();
        $generator = $this->makeGenerator([$this->makeTemplate(1, 'access_control', ['A.5.15'])], []);

        $generator->generate($this->makeRun($tenant, mode: WizardStepKeys::MODE_SANDBOX));

        self::assertSame([], array_filter($this->persisted, static fn (object $o): bool => $o instanceof Document));
    }
}
