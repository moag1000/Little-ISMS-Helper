<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Partial NIS2UmsuCG loader producing NIS2UMSUCG-N delta ids with ISO 27001
 * control mappings. NOT registry-bound: the single registry loader for code
 * NIS2UMSUCG is {@see LoadNis2UmsuCGFullCommand} (§N ids), because the
 * cross-framework mappings reference §N requirement ids. Registry-binding this
 * partial loader instead would make every § mapping pair silent-skip
 * (a registry-wiring defect). This command remains available standalone
 * via `app:load-nis2umsucg-requirements`.
 */
#[AsCommand(
    name: 'app:load-nis2umsucg-requirements',
    description: 'Load NIS-2-Umsetzungs- und Cybersicherheitsstärkungsgesetz (BGBl. 2025 I Nr. 301) requirements with ISO 27001 control mappings'
)]
class LoadNis2UmsuCGRequirementsCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this->addOption('update', 'u', InputOption::VALUE_NONE, 'Update existing requirements instead of skipping them');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->loadRequirements(
            (bool) $input->getOption('update'),
            new SymfonyStyle($input, $output),
        );
    }

    public function loadRequirements(bool $update = false, ?SymfonyStyle $io = null): int
    {
        $symfonyStyle = $io;
        $updateMode = $update;

        $symfonyStyle?->title('Loading NIS2UmsuCG Requirements');
        $symfonyStyle?->text(sprintf('Mode: %s', $updateMode ? 'UPDATE existing' : 'CREATE new (skip existing)'));

        // Create or get NIS2UmsuCG framework
        $framework = $this->entityManager->getRepository(ComplianceFramework::class)
            ->findOneBy(['code' => 'NIS2UMSUCG']);
        $isNew = !$framework instanceof ComplianceFramework;
        if ($isNew) {
            $framework = new ComplianceFramework();
        }
        $framework->setCode('NIS2UMSUCG')
            ->setName('NIS-2-Umsetzungs- und Cybersicherheitsstärkungsgesetz')
            ->setDescription('German implementation of EU NIS2 directive - Gesetz zur Umsetzung der NIS-2-Richtlinie und zur Stärkung der Cybersicherheit (BGBl. 2025 I Nr. 301)')
            ->setVersion('2025')
            ->setApplicableIndustry('all')
            ->setRegulatoryBody('BSI / BMI')
            ->setMandatory(true)
            ->setScopeDescription('German implementation of EU NIS2 directive. Applies to besonders wichtige Einrichtungen and wichtige Einrichtungen in critical and important sectors in Germany.')
            ->setActive(true);

        if ($isNew) {
            $this->entityManager->persist($framework);
            $symfonyStyle?->text('Created framework');
        } else {
            $symfonyStyle?->text('Framework exists');
        }

        $requirements = $this->getNis2UmsuCGRequirements();
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($requirements as $reqData) {
            $existing = $this->entityManager->getRepository(ComplianceRequirement::class)
                ->findOneBy([
                    'framework' => $framework,
                    'requirementId' => $reqData['id'],
                ]);

            if ($existing instanceof ComplianceRequirement) {
                if ($updateMode) {
                    $existing->setTitle($reqData['title'])
                        ->setDescription($reqData['description'])
                        ->setCategory($reqData['category'])
                        ->setPriority($reqData['priority'])
                        ->setDataSourceMapping($reqData['data_source_mapping']);
                    $stats['updated']++;
                } else {
                    $stats['skipped']++;
                }
            } else {
                $requirement = new ComplianceRequirement();
                $requirement->setFramework($framework)
                    ->setRequirementId($reqData['id'])
                    ->setTitle($reqData['title'])
                    ->setDescription($reqData['description'])
                    ->setCategory($reqData['category'])
                    ->setPriority($reqData['priority'])
                    ->setDataSourceMapping($reqData['data_source_mapping']);

                $this->entityManager->persist($requirement);
                $stats['created']++;
            }

            // Batch flush
            if (($stats['created'] + $stats['updated']) % 50 === 0) {
                $this->entityManager->flush();
            }
        }

        $this->entityManager->flush();

        $symfonyStyle?->success('NIS2UmsuCG requirements loaded!');
        $symfonyStyle?->table(
            ['Action', 'Count'],
            [
                ['Created', $stats['created']],
                ['Updated', $stats['updated']],
                ['Skipped', $stats['skipped']],
                ['Total', count($requirements)],
            ]
        );

        return Command::SUCCESS;
    }

    private function getNis2UmsuCGRequirements(): array
    {
        return [
            // Registrierung und Meldepflichten
            [
                'id' => 'NIS2UMSUCG-1',
                'title' => 'BSI-Registrierungspflicht',
                'description' => 'Registrierung bei BSI innerhalb 3 Monaten nach Inkrafttreten des Gesetzes. Besonders wichtige und wichtige Einrichtungen müssen sich beim Bundesamt für Sicherheit in der Informationstechnik registrieren (§29 NIS2UmsuCG).',
                'category' => 'Registrierung',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.5'],
                    'legal_reference' => '§29 NIS2UmsuCG',
                    'deadline' => '3_months',
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-2',
                'title' => 'Meldepflicht Stufe 1 - Erstmeldung',
                'description' => 'Erstmeldung eines erheblichen Sicherheitsvorfalls innerhalb von 24 Stunden an das BSI. Die Meldung muss eine erste Bewertung des Vorfalls, einschließlich seiner Schwere und Auswirkungen, sowie gegebenenfalls die Kompromittierungsindikatoren enthalten (§32 Abs. 1 NIS2UmsuCG).',
                'category' => 'Meldepflichten',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.24', '5.25', '5.26'],
                    'legal_reference' => '§32 Abs. 1 NIS2UmsuCG',
                    'reporting_deadline' => '24h',
                    'incident_management' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-3',
                'title' => 'Meldepflicht Stufe 2 - Aktualisierte Meldung',
                'description' => 'Aktualisierte Meldung innerhalb von 72 Stunden nach Kenntniserlangung des erheblichen Sicherheitsvorfalls. Die Meldung aktualisiert die Erstmeldung und enthält eine erste Bewertung des Vorfalls, einschließlich seiner Schwere und Auswirkungen (§32 Abs. 2 NIS2UmsuCG).',
                'category' => 'Meldepflichten',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.24', '5.25', '5.26'],
                    'legal_reference' => '§32 Abs. 2 NIS2UmsuCG',
                    'reporting_deadline' => '72h',
                    'incident_management' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-4',
                'title' => 'Meldepflicht Stufe 3 - Abschlussbericht',
                'description' => 'Abschlussbericht innerhalb eines Monats nach der Meldung des Sicherheitsvorfalls. Der Bericht muss eine ausführliche Beschreibung des Vorfalls, der Art der Bedrohung, der ergriffenen Abhilfemaßnahmen sowie der grenzüberschreitenden Auswirkungen enthalten (§32 Abs. 3 NIS2UmsuCG).',
                'category' => 'Meldepflichten',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.24', '5.26', '5.27', '5.28'],
                    'legal_reference' => '§32 Abs. 3 NIS2UmsuCG',
                    'reporting_deadline' => '1_month',
                    'incident_management' => true,
                ],
            ],

            // Governance und Haftung
            [
                'id' => 'NIS2UMSUCG-5',
                'title' => 'Geschaeftsfuehrerhaftung',
                'description' => 'Persönliche Haftung der Geschäftsführung bei Pflichtverletzung. Geschäftsleitungen haften für Schäden, die durch Verstöße gegen die Pflichten zur Umsetzung von Risikomanagementmaßnahmen entstehen. Die Haftung kann nicht durch Vereinbarung ausgeschlossen werden (§34 NIS2UmsuCG).',
                'category' => 'Governance',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.3', '5.4'],
                    'legal_reference' => '§34 NIS2UmsuCG',
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-6',
                'title' => 'Risikomanagementmassnahmen',
                'description' => 'Umsetzung technischer und organisatorischer Maßnahmen nach Stand der Technik zur Sicherheit der Netz- und Informationssysteme. Die Maßnahmen müssen verhältnismäßig sein und dem Risikoniveau angemessen (§30 NIS2UmsuCG).',
                'category' => 'Risikomanagement',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.2', '8.1', '8.2'],
                    'legal_reference' => '§30 NIS2UmsuCG',
                    'risk_management_required' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-7',
                'title' => 'Supply-Chain-Sicherheit',
                'description' => 'Sicherheit der Lieferkette einschließlich sicherheitsbezogener Aspekte der Beziehungen zwischen den einzelnen Einrichtungen und ihren unmittelbaren Anbietern oder Diensteanbietern (§30 Abs. 2 Nr. 5 NIS2UmsuCG).',
                'category' => 'Lieferkettensicherheit',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_controls' => ['5.19', '5.20', '5.21', '5.22'],
                    'legal_reference' => '§30 Abs. 2 Nr. 5 NIS2UmsuCG',
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-8',
                'title' => 'Schulungen Geschäftsführung',
                'description' => 'Regelmäßige Cybersicherheitsschulungen für die Geschäftsführung. Mitglieder der Geschäftsleitungen müssen an Schulungen teilnehmen, um ausreichende Kenntnisse und Fähigkeiten zur Erkennung und Bewertung von Risiken zu erwerben (§34 Abs. 3 NIS2UmsuCG).',
                'category' => 'Schulung',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.3', '6.3'],
                    'legal_reference' => '§34 Abs. 3 NIS2UmsuCG',
                    'training_required' => true,
                ],
            ],

            // Nachweise und Aufsicht
            [
                'id' => 'NIS2UMSUCG-9',
                'title' => 'Nachweispflicht',
                'description' => 'Nachweis der Maßnahmen gegenüber dem BSI. Besonders wichtige Einrichtungen müssen erstmalig drei Jahre nach Inkrafttreten und danach alle drei Jahre die Erfüllung der Anforderungen gegenüber dem BSI nachweisen (§35 NIS2UmsuCG).',
                'category' => 'Nachweis',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.35', '5.36'],
                    'legal_reference' => '§35 NIS2UmsuCG',
                    'audit_evidence' => true,
                    'recurrence' => '3_years',
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-10',
                'title' => 'Sektoraufsicht',
                'description' => 'Zusammenarbeit mit zuständiger Sektoraufsichtsbehörde (BaFin, BNetzA, etc.). Die Sektoraufsichtsbehörden überwachen die Einhaltung der Verpflichtungen in ihrem jeweiligen Zuständigkeitsbereich (§60-63 NIS2UmsuCG).',
                'category' => 'Aufsicht',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.5'],
                    'legal_reference' => '§60-63 NIS2UmsuCG',
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-11',
                'title' => 'Bussgeldrahmen',
                'description' => 'Bis zu 10 Mio. EUR oder 2% des weltweiten Jahresumsatzes fuer besonders wichtige Einrichtungen. Fuer wichtige Einrichtungen bis zu 7 Mio. EUR oder 1,4% des weltweiten Jahresumsatzes (§66 NIS2UmsuCG).',
                'category' => 'Sanktionen',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.1', '5.31'],
                    'legal_reference' => '§66 NIS2UmsuCG',
                ],
            ],

            // Definitionen und technische Maßnahmen
            [
                'id' => 'NIS2UMSUCG-12',
                'title' => 'Sicherheitsvorfall-Definition',
                'description' => 'Erweiterte Definition von Sicherheitsvorfällen gemäß §2 Nr. 38 NIS2UmsuCG. Ein erheblicher Sicherheitsvorfall liegt vor, wenn er schwerwiegende Betriebsstörungen oder finanzielle Verluste verursacht hat oder verursachen kann, oder wenn er andere natürliche oder juristische Personen durch erhebliche materielle oder immaterielle Schäden beeinträchtigt hat oder beeinträchtigen kann.',
                'category' => 'Definitionen',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_controls' => ['5.24', '5.25'],
                    'legal_reference' => '§2 Nr. 38 NIS2UmsuCG',
                    'incident_management' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-13',
                'title' => 'Multi-Faktor-Authentisierung',
                'description' => 'Verwendung von Lösungen zur Multi-Faktor-Authentifizierung oder kontinuierlichen Authentifizierung, gesicherter Sprach-, Video- und Textkommunikation sowie gegebenenfalls gesicherter Notfallkommunikationssysteme (§30 Abs. 2 Nr. 10 NIS2UmsuCG).',
                'category' => 'Zugriffskontrolle',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_controls' => ['5.17', '8.5'],
                    'legal_reference' => '§30 Abs. 2 Nr. 10 NIS2UmsuCG',
                    'mfa_required' => true,
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-14',
                'title' => 'Kryptografie',
                'description' => 'Konzepte und Verfahren für den Einsatz von Kryptografie und gegebenenfalls Verschlüsselung. Die eingesetzten kryptografischen Verfahren müssen dem Stand der Technik entsprechen (§30 Abs. 2 Nr. 8 NIS2UmsuCG).',
                'category' => 'Kryptografie',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_controls' => ['8.24'],
                    'legal_reference' => '§30 Abs. 2 Nr. 8 NIS2UmsuCG',
                ],
            ],
            [
                'id' => 'NIS2UMSUCG-15',
                'title' => 'Personalsicherheit',
                'description' => 'Sicherheit des Personals, Konzepte für die Zugriffskontrolle und Management von Anlagen. Umfasst Maßnahmen bei Einstellung, Beschäftigung und nach Beendigung des Beschäftigungsverhältnisses sowie Sensibilisierungsmaßnahmen (§30 Abs. 2 Nr. 9 NIS2UmsuCG).',
                'category' => 'Personalsicherheit',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_controls' => ['5.9', '5.15', '5.16', '6.1', '6.2', '6.3', '6.4', '6.5'],
                    'legal_reference' => '§30 Abs. 2 Nr. 9 NIS2UmsuCG',
                ],
            ],
        ];
    }
}
