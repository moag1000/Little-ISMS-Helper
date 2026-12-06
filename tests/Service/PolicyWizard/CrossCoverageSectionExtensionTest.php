<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Entity\Document;
use App\Entity\PolicyTemplate;
use App\Entity\WizardRun;
use App\Repository\DocumentRepository;
use App\Repository\WorkflowInstanceRepository;
use App\Service\PolicyWizard\CrossCoverageCalculator;
use App\Service\PolicyWizard\GdprSectionCatalogue;
use App\Service\PolicyWizard\NormMap\PolicyNormMap;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Cross-coverage of a further norm counts exactly the requirements the generated policy
 * carries: the rows of `config/policy_norm_map.yaml` for the adopted norms, the same rows the
 * generator weaves into the text. A norm the run did not adopt counts nothing, and a reference
 * the template also lists is counted once.
 */
final class CrossCoverageSectionExtensionTest extends TestCase
{
    private const string MAP = __DIR__ . '/../../../config/policy_norm_map.yaml';

    #[Test]
    public function rowsOfTheAdoptedNormsAreCounted(): void
    {
        $map = new PolicyNormMap(self::MAP);
        $report = $this->calculator([$this->document('cryptography')], $map)
            ->calculateForRun($this->wizardRun(['iso27001', 'dora', 'gspp']));

        self::assertEqualsCanonicalizing(
            array_keys($map->rowsFor('cryptography', ['dora'])['dora']),
            $report->coverageByFramework['DORA']['covered_refs'],
        );
        self::assertEqualsCanonicalizing(
            array_keys($map->rowsFor('cryptography', ['gspp'])['gspp']),
            $report->coverageByFramework['BSI-GSPP']['covered_refs'],
        );
        self::assertArrayNotHasKey('NIS2', $report->coverageByFramework, 'NIS-2 not adopted, nothing counted');
    }

    #[Test]
    public function aReferenceTheTemplateAlsoListsIsCountedOnce(): void
    {
        $report = $this->calculator([$this->document('cryptography', ['Art. 9(2)'])], new PolicyNormMap(self::MAP))
            ->calculateForRun($this->wizardRun(['iso27001', 'dora']));

        self::assertSame(1, array_count_values($report->coverageByFramework['DORA']['covered_refs'])['Art. 9(2)'] ?? 0);
    }

    #[Test]
    public function withoutTheMapOnlyTemplateFieldsCount(): void
    {
        $report = $this->calculator([$this->document('cryptography', ['Art. 9(2)'])], null)
            ->calculateForRun($this->wizardRun(['iso27001', 'dora']));

        self::assertSame(['Art. 9(2)'], $report->coverageByFramework['DORA']['covered_refs']);
    }

    #[Test]
    public function aNonIsoTemplateGetsNoRows(): void
    {
        $template = (new PolicyTemplate())->setStandard('dora')->setTopic('cryptography');
        $report = $this->calculator([(new Document())->setGeneratedFromTemplate($template)], new PolicyNormMap(self::MAP))
            ->calculateForRun($this->wizardRun(['dora']));

        self::assertSame([], $report->coverageByFramework['DORA']['covered_refs']);
    }

    /** @param list<string>|null $doraArticles */
    private function document(string $topic, ?array $doraArticles = null): Document
    {
        $template = (new PolicyTemplate())->setStandard('iso27001')->setTopic($topic)->setLinkedDoraArticles($doraArticles);

        return (new Document())->setGeneratedFromTemplate($template);
    }

    /** @param list<string> $standards */
    private function wizardRun(array $standards): WizardRun
    {
        return (new WizardRun())->setStandardsAdopted($standards)->setGeneratedDocumentIds([999]);
    }

    /** @param list<Document> $documents */
    private function calculator(array $documents, ?PolicyNormMap $map): CrossCoverageCalculator
    {
        $documentRepository = $this->createStub(DocumentRepository::class);
        $documentRepository->method('findBy')->willReturn($documents);
        $workflows = $this->createStub(WorkflowInstanceRepository::class);
        $workflows->method('findByEntity')->willReturn([]);

        return new CrossCoverageCalculator(
            documentRepository: $documentRepository,
            workflowInstanceRepository: $workflows,
            gdprSectionCatalogue: new GdprSectionCatalogue(),
            normMap: $map,
        );
    }
}
