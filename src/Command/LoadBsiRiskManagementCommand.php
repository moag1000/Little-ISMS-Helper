<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Repository\ComplianceFrameworkRepository;
use App\Service\Compliance\CatalogueBatch;
use App\Service\Compliance\FrameworkLoaderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Registry-bound loader (`app.framework_loader`, code BSI-RRM) for the BSI catalogue
 * "Anforderungen zum Risikomanagement" (41 requirements, December 2026).
 *
 * Reads fixtures/library/catalogues/bsi-risikomanagement/catalogue.json, generated from the
 * OSCAL catalogue of the BSI Stand-der-Technik-Bibliothek (CC BY-SA 4.0) by
 * scripts/library/build_bsi_risikomanagement.py. Four of the 41 requirements are also part of
 * Grundschutz++ (BSI-GSPP, same UUID); the other 37 only exist here.
 *
 * Like Grundschutz++ the BSI renumbers between publications and keeps the alt-identifier UUID, so
 * rows are recognised by the UUID stamped in dataSourceMapping.rrm.uuid and renumbered on --update.
 */
#[AsCommand(
    name: 'app:load-bsi-risk-management',
    description: 'Load the BSI requirements for risk management (41 requirements) from fixtures/library/catalogues/bsi-risikomanagement/catalogue.json.'
)]
final class LoadBsiRiskManagementCommand extends Command implements FrameworkLoaderInterface
{
    private const CODE = 'BSI-RRM';
    private const CATALOGUE = 'fixtures/library/catalogues/bsi-risikomanagement/catalogue.json';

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
        return self::CODE;
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('update', 'u', InputOption::VALUE_NONE, 'Update existing requirements instead of skipping them');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->loadRequirements((bool) $input->getOption('update'), new SymfonyStyle($input, $output));
    }

    public function loadRequirements(bool $update = false, ?SymfonyStyle $io = null): int
    {
        $path = $this->projectDir . '/' . self::CATALOGUE;
        if (!is_readable($path)) {
            $io?->error("Catalogue not found: {$path}");
            return Command::FAILURE;
        }
        $catalogue = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($catalogue) || !is_array($catalogue['requirements'] ?? null)) {
            $io?->error('Catalogue JSON has no "requirements" list.');
            return Command::FAILURE;
        }

        return $this->em->wrapInTransaction(fn (): int => $this->writeCatalogue($catalogue, $update, $io));
    }

    /** @param array<string, mixed> $catalogue */
    private function writeCatalogue(array $catalogue, bool $update, ?SymfonyStyle $io): int
    {
        $batch = new CatalogueBatch($this->em);
        $framework = $this->resolveFramework($catalogue['source'] ?? []);
        $groupTitles = [];
        foreach ($catalogue['groups'] ?? [] as $group) {
            $groupTitles[(string) ($group['id'] ?? '')] = (string) ($group['title'] ?? '');
        }

        $existing = [];
        $byUuid = [];
        foreach ($this->em->getRepository(ComplianceRequirement::class)->findBy(['framework' => $framework]) as $req) {
            $existing[(string) $req->getRequirementId()] = $req;
            $stamped = $req->getDataSourceMapping()['rrm']['uuid'] ?? null;
            if (is_string($stamped) && $stamped !== '') {
                $byUuid[$stamped] = $req;
            }
        }
        if ($update) {
            // IDs can swap places: move every renumbered row out of the way before the final IDs are set.
            $moved = false;
            foreach ($catalogue['requirements'] as $row) {
                $req = $byUuid[(string) ($row['uuid'] ?? '')] ?? null;
                if ($req !== null && $req->getRequirementId() !== (string) ($row['id'] ?? '')) {
                    unset($existing[(string) $req->getRequirementId()]);
                    $req->setRequirementId('~' . $row['uuid']);
                    $moved = true;
                }
            }
            if ($moved) {
                $this->em->flush();
            }
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        foreach ($catalogue['requirements'] as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $req = $byUuid[(string) ($row['uuid'] ?? '')] ?? $existing[$id] ?? null;
            if ($req !== null && !$update) {
                $skipped++;
                continue;
            }
            if ($req === null) {
                $req = (new ComplianceRequirement())->setFramework($framework)->setRequirementId($id);
                $this->apply($req, $row, $groupTitles);
                $batch->add($req);
                $created++;
            } else {
                $req->setRequirementId($id);
                $this->apply($req, $row, $groupTitles);
                $updated++;
            }
        }

        $batch->flush();
        $io?->success(sprintf(
            'BSI risk management: %d created, %d updated, %d skipped (total in catalogue: %d).',
            $created,
            $updated,
            $skipped,
            count($catalogue['requirements']),
        ));

        return Command::SUCCESS;
    }

    /**
     * @param array<string, mixed>  $row
     * @param array<string, string> $groupTitles
     */
    private function apply(ComplianceRequirement $req, array $row, array $groupTitles): void
    {
        $modalVerb = (string) ($row['modal_verb'] ?? '');
        $topic = (string) ($row['topic'] ?? '');

        $description = trim((string) ($row['statement'] ?? ''));
        $guidance = trim((string) ($row['guidance'] ?? ''));
        if ($guidance !== '') {
            $description .= "\n\n" . $guidance;
        }
        $description .= sprintf(
            "\n\nQuelle: BSI Anforderungen zum Risikomanagement, %s. Lizenz CC BY-SA 4.0.",
            $groupTitles[$topic] ?? $topic,
        );

        $req->setTitle(mb_substr((string) ($row['title'] ?? $req->getRequirementId()), 0, 255))
            ->setDescription($description)
            ->setCategory($groupTitles[$topic] ?? $topic)
            ->setPriority(match ($modalVerb) {
                'MUSS' => 'high',
                'SOLLTE' => 'medium',
                default => 'low',
            })
            ->setRequirementType('detailed')
            ->setAbsicherungsStufe($modalVerb === 'MUSS' ? 'basis' : 'standard')
            ->setDataSourceMapping([
                'rrm' => [
                    'uuid' => $row['uuid'] ?? null,
                    'topic' => $topic,
                    'parent' => $row['parent'] ?? null,
                    'modal_verb' => $modalVerb,
                    'sec_level' => $row['sec_level'] ?? null,
                ],
            ]);
    }

    /** @param array<string, mixed> $source */
    private function resolveFramework(array $source): ComplianceFramework
    {
        $framework = $this->frameworkRepository->findOneBy(['code' => self::CODE]);
        if (!$framework instanceof ComplianceFramework) {
            $framework = (new ComplianceFramework())
                ->setCode(self::CODE)
                ->setApplicableIndustry('all_sectors')
                ->setRegulatoryBody('BSI (Bundesamt für Sicherheit in der Informationstechnik)')
                ->setMandatory(false)
                ->setActive(true);
            $this->em->persist($framework);
        }

        return $framework
            ->setName('BSI Anforderungen zum Risikomanagement')
            ->setDescription(
                'Referenzrahmen des BSI für das Management von Informations- und Cybersicherheitsrisiken: '
                . '41 Anforderungen zu Rahmenwerk, Risikobeurteilung, Risikobehandlung sowie Überwachung, '
                . 'Dokumentation und Kommunikation. Orientierung ohne eigene Verbindlichkeit; vier Anforderungen '
                . 'sind Teil von Grundschutz++.'
            )
            ->setVersion(substr((string) ($source['version'] ?? '2026'), 0, 10))
            ->setScopeDescription('Risikomanagement für alle Institutionen, ergänzt ISO 27001 Kapitel 6.1 und ISO 27005.');
    }
}
