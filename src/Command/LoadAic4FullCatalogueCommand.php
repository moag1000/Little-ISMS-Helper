<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Repository\ComplianceFrameworkRepository;
use App\Service\Compliance\FrameworkLoaderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Registry-bound loader (`app.framework_loader`, code BSI-AIC4) for the BSI
 * AI Cloud Service Compliance Criteria Catalogue (AIC4, January 2021): 41 criteria
 * in 8 areas (PC, SR, PF, RE, DQ, DM, EX, BI), ids as in the BSI document.
 *
 * Source: fixtures/library/catalogues/bsi-aic4-2021-en/catalogue.json — ids and names
 * follow BSI, the summaries are own wording (BSI terms of use allow downloads only
 * unchanged), `c5_refs` are the C5 criteria the AIC4 text itself names.
 */
#[AsCommand(
    name: 'app:load-aic4-full-catalogue',
    description: 'Load the BSI AIC4 catalogue (41 criteria) from fixtures/library/catalogues/bsi-aic4-2021-en/catalogue.json as ComplianceRequirement rows.'
)]
final class LoadAic4FullCatalogueCommand extends Command implements FrameworkLoaderInterface
{
    public function __construct(
        private readonly ComplianceFrameworkRepository $frameworkRepository,
        private readonly EntityManagerInterface $em,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    public function getFrameworkCode(): string
    {
        return 'BSI-AIC4';
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->loadRequirements(false, new SymfonyStyle($input, $output));
    }

    public function loadRequirements(bool $update = false, ?SymfonyStyle $io = null): int
    {
        $path = $this->projectDir . '/fixtures/library/catalogues/bsi-aic4-2021-en/catalogue.json';
        if (!is_readable($path)) {
            $io?->error("Catalogue not found: {$path}");

            return Command::FAILURE;
        }

        $catalogue = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($catalogue) || !is_array($catalogue['criteria'] ?? null) || !is_array($catalogue['areas'] ?? null)) {
            $io?->error('AIC4 catalogue JSON malformed.');

            return Command::FAILURE;
        }

        $framework = $this->resolveFramework($catalogue);
        $reqRepo = $this->em->getRepository(ComplianceRequirement::class);
        $created = 0;
        $updated = 0;

        foreach ($catalogue['criteria'] as $criterion) {
            $id = (string) $criterion['id'];
            $area = $catalogue['areas'][$criterion['area']] ?? null;
            if ($area === null) {
                $io?->error(sprintf('Criterion %s names an unknown area.', $id));

                return Command::FAILURE;
            }

            $req = $reqRepo->findOneBy(['framework' => $framework, 'requirementId' => $id]);
            if ($req === null) {
                $req = new ComplianceRequirement();
                $req->setFramework($framework);
                $req->setRequirementId($id);
                $req->setRequirementType('core');
                $req->setPriority('medium');
                ++$created;
            } elseif (!$update) {
                continue;
            } else {
                ++$updated;
            }

            $description = sprintf(
                "AIC4 %s (BSI, %s), section %s %s.\n\n%s",
                $id,
                $catalogue['edition'],
                $area['section'],
                $area['name'],
                $criterion['summary'],
            );
            if ($criterion['c5_refs'] !== []) {
                $description .= sprintf("\n\nC5:2020 criteria named by the AIC4 text: %s.", implode(', ', $criterion['c5_refs']));
            }

            $req->setTitle(mb_substr((string) $criterion['title'], 0, 250));
            $req->setDescription($description);
            $req->setCategory((string) $area['name']);
            $this->em->persist($req);
        }

        $this->em->flush();
        $io?->success(sprintf('BSI AIC4 catalogue: %d created, %d updated.', $created, $updated));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed> $catalogue
     */
    private function resolveFramework(array $catalogue): ComplianceFramework
    {
        $framework = $this->frameworkRepository->findOneBy(['code' => 'BSI-AIC4']);
        if ($framework instanceof ComplianceFramework) {
            return $framework;
        }

        $framework = new ComplianceFramework();
        $framework->setCode('BSI-AIC4')
            ->setName('BSI AIC4 - AI Cloud Service Compliance Criteria Catalogue')
            ->setDescription('BSI criteria catalogue for AI cloud services (January 2021, 41 criteria in 8 areas). Extends C5: an AIC4 attestation presupposes a C5 report for the AI service (PC-01).')
            ->setVersion('2021')
            ->setApplicableIndustry('cloud_services')
            ->setRegulatoryBody('BSI - Bundesamt für Sicherheit in der Informationstechnik')
            ->setMandatory(false)
            ->setScopeDescription('Voluntary audit basis for providers of cloud services that use machine learning; customers use the report in their own risk analysis.')
            ->setActive(true);
        $this->em->persist($framework);

        return $framework;
    }
}
