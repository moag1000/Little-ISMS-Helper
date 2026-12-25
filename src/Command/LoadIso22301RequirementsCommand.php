<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\ComplianceFramework;
use App\Entity\ComplianceRequirement;
use App\Service\Compliance\FrameworkLoaderInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Clause numbers and titles follow ISO 22301:2019 (Edition 2); the outline is pinned in
 * fixtures/frameworks/iso22301-2019-outline.json and checked by Iso22301CatalogueOutlineTest. The descriptions
 * are our own wording, not the standard's text. Renumbering of releases up to 5.1: {@see \App\Service\Compliance\Iso22301Rekey}.
 */
#[AsCommand(
    name: 'app:load-iso22301-requirements',
    description: 'Load ISO 22301:2019 (Business Continuity) requirements with ISO 27001 mappings'
)]
class LoadIso22301RequirementsCommand extends Command implements FrameworkLoaderInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
        parent::__construct();
    }

    public function getFrameworkCode(): string
    {
        return 'ISO-22301';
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
        // Create or get ISO 22301 framework
        $framework = $this->entityManager->getRepository(ComplianceFramework::class)
            ->findOneBy(['code' => 'ISO-22301']);
        $isNew = !$framework instanceof ComplianceFramework;
        if ($isNew) {
            $framework = new ComplianceFramework();
        }
        $framework->setCode('ISO-22301')
            ->setName('ISO 22301:2019 - Business Continuity Management')
            ->setDescription('Security and resilience — Business continuity management systems — Requirements')
            ->setVersion('2019')
            ->setApplicableIndustry('all')
            ->setRegulatoryBody('ISO (International Organization for Standardization)')
            ->setMandatory(false)
            ->setScopeDescription('International standard for business continuity management systems')
            ->setActive(true);

        if ($isNew) {
            $this->entityManager->persist($framework);
        }
        $requirements = $this->getIso22301Requirements();
        $stats = ['created' => 0, 'updated' => 0, 'skipped' => 0];

        foreach ($requirements as $reqData) {
            $existing = $this->entityManager->getRepository(ComplianceRequirement::class)
                ->findOneBy([
                    'framework' => $framework,
                    'requirementId' => $reqData['id'],
                ]);

            if ($existing instanceof ComplianceRequirement) {
                if ($update) {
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
        }
        $this->entityManager->flush();
        $symfonyStyle?->success(sprintf('ISO 22301 requirements: %d created, %d updated, %d skipped', $stats['created'], $stats['updated'], $stats['skipped']));
        return Command::SUCCESS;
    }

    private function getIso22301Requirements(): array
    {
        return [
            // Clause 4: Context of the Organization
            [
                'id' => 'ISO22301-4.1',
                'title' => 'Understanding the Organization and its Context',
                'description' => 'The organization shall determine external and internal issues relevant to its purpose and affecting its ability to achieve intended outcomes.',
                'category' => 'Context',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['4.1'],
                ],
            ],
            [
                'id' => 'ISO22301-4.2',
                'title' => 'Understanding the Needs and Expectations of Interested Parties',
                'description' => 'The organization shall determine relevant interested parties and their requirements relevant to the BCMS.',
                'category' => 'Context',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['4.2'],
                ],
            ],
            [
                'id' => 'ISO22301-4.3',
                'title' => 'Determining the Scope of the BCMS',
                'description' => 'The organization shall determine the boundaries and applicability of the BCMS.',
                'category' => 'Context',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['4.3'],
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-4.4',
                'title' => 'Business Continuity Management System',
                'description' => 'The organization shall establish, implement, maintain and continually improve a BCMS.',
                'category' => 'BCMS',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],

            // Clause 5: Leadership
            [
                'id' => 'ISO22301-5.1',
                'title' => 'Leadership and Commitment',
                'description' => 'Top management shall demonstrate leadership and commitment with respect to the BCMS.',
                'category' => 'Leadership',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['5.1'],
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-5.2',
                'title' => 'Policy',
                'description' => 'Top management shall establish a business continuity policy.',
                'category' => 'Leadership',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['5.2'],
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-5.3',
                'title' => 'Roles, Responsibilities and Authorities',
                'description' => 'Top management shall ensure that responsibilities and authorities for relevant roles are assigned and communicated.',
                'category' => 'Leadership',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['5.3'],
                ],
            ],

            // Clause 6: Planning
            [
                'id' => 'ISO22301-6.1',
                'title' => 'Actions to Address Risks and Opportunities',
                'description' => 'When planning the BCMS, the organization shall consider the issues and requirements and determine risks and opportunities.',
                'category' => 'Planning',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['6.1'],
                ],
            ],
            [
                'id' => 'ISO22301-6.2',
                'title' => 'Business Continuity Objectives and Planning to Achieve Them',
                'description' => 'The organization shall establish business continuity objectives at relevant functions and levels and plan how to achieve them: what will be done, with which resources, who is responsible, when it will be completed and how results are evaluated.',
                'category' => 'Planning',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['6.2'],
                ],
            ],
            [
                'id' => 'ISO22301-6.3',
                'title' => 'Planning Changes to the Business Continuity Management System',
                'description' => 'Where the organization determines the need for changes to the BCMS, including changes to the scope, the changes shall be carried out in a planned manner.',
                'category' => 'Planning',
                'priority' => 'high',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],

            // Clause 7: Support
            [
                'id' => 'ISO22301-7.1',
                'title' => 'Resources',
                'description' => 'The organization shall determine and provide the resources needed to establish, implement, maintain and continually improve the BCMS.',
                'category' => 'Support',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['7.1'],
                ],
            ],
            [
                'id' => 'ISO22301-7.2',
                'title' => 'Competence',
                'description' => 'The organization shall determine the necessary competence of persons performing work affecting BCMS performance and ensure those persons are competent.',
                'category' => 'Support',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['7.2'],
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-7.3',
                'title' => 'Awareness',
                'description' => 'Persons doing work under the organization\'s control shall be aware of the BC policy, their contribution to BCMS effectiveness, and the implications of not conforming.',
                'category' => 'Support',
                'priority' => 'medium',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['7.3'],
                ],
            ],
            [
                'id' => 'ISO22301-7.4',
                'title' => 'Communication',
                'description' => 'The organization shall determine the internal and external communications relevant to the BCMS, including what, when, with whom, and how to communicate.',
                'category' => 'Support',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['7.4'],
                    'bcm_required' => true,
                ],
            ],
            [
                'id' => 'ISO22301-7.5',
                'title' => 'Documented Information',
                'description' => 'The organization shall include documented information required by the standard and determined as necessary for BCMS effectiveness; controls for creation, update, and availability are required.',
                'category' => 'Support',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['7.5'],
                    'audit_evidence' => true,
                    'bcm_required' => true,
                ],
            ],

            // Clause 8.1: Operational Planning and Control
            [
                'id' => 'ISO22301-8.1',
                'title' => 'Operational Planning and Control',
                'description' => 'The organization shall plan, implement, control, and review the processes needed to meet BCMS requirements and implement the actions determined in Clause 6.',
                'category' => 'Operations',
                'priority' => 'high',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['8.1'],
                ],
            ],

            // Clause 8.2: Business Impact Analysis
            [
                'id' => 'ISO22301-8.2.1',
                'title' => 'General (BIA)',
                'description' => 'The organization shall establish, implement and maintain a process for business impact analysis.',
                'category' => 'Business Impact Analysis',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.2.2',
                'title' => 'Business Impact Analysis',
                'description' => 'The organization shall establish and use a process to analyse the impact of disruptions over time on its prioritized activities, determine the time frame within which those activities must resume and identify their dependencies. Maximum tolerable period of disruption, RTO and RPO are common BCM practice to express these time frames; they are not defined terms of the 2019 edition.',
                'category' => 'Business Impact Analysis',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.2.3',
                'title' => 'Risk Assessment',
                'description' => 'The organization shall implement and maintain a risk assessment process that identifies, analyses and evaluates the risk of disruption to its prioritized activities and their dependencies and decides which risks need treatment.',
                'category' => 'Business Impact Analysis',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['6.1'],
                ],
            ],


            // Clause 8.3: Business Continuity Strategy
            [
                'id' => 'ISO22301-8.3.1',
                'title' => 'General (Strategy)',
                'description' => 'The organization shall establish, implement and maintain a process to determine business continuity strategies.',
                'category' => 'BC Strategy',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.3.2',
                'title' => 'Identification of Strategies and Solutions',
                'description' => 'Based on the outcome of the business impact analysis and risk assessment, the organization shall identify strategies and solutions that protect prioritized activities, stabilize, continue, resume and recover them, and mitigate, respond to and manage impacts.',
                'category' => 'BC Strategy',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],

            [
                'id' => 'ISO22301-8.3.3',
                'title' => 'Selection of Strategies and Solutions',
                'description' => 'The organization shall select business continuity strategies and solutions based on how well they meet the required time frames and capacity, the level and duration of risk they accept, and their costs and benefits.',
                'category' => 'BC Strategy',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.3.4',
                'title' => 'Resource Requirements',
                'description' => 'The organization shall determine the resources required to implement the selected solutions, including people, information and data, buildings and facilities, equipment, technology, transport, finance and suppliers.',
                'category' => 'BC Strategy',
                'priority' => 'high',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.3.5',
                'title' => 'Implementation of Solutions',
                'description' => 'The organization shall implement and maintain the selected business continuity solutions so that they can be activated when needed, including measures that reduce the likelihood or impact of a disruption.',
                'category' => 'BC Strategy',
                'priority' => 'high',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['8.8'],
                ],
            ],

            // Clause 8.4: Business Continuity Plans and Procedures
            [
                'id' => 'ISO22301-8.4.1',
                'title' => 'General (Plans)',
                'description' => 'The organization shall establish, implement and maintain business continuity plans and procedures.',
                'category' => 'BC Plans',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['5.30'],
                ],
            ],
            [
                'id' => 'ISO22301-8.4.2',
                'title' => 'Response Structure',
                'description' => 'The organization shall establish a response structure that identifies the responsible people, authorities and competence for responding to a disruption and enables timely, effective response.',
                'category' => 'BC Plans',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['5.24', '5.25'],
                    'incident_management' => true,
                ],
            ],
            [
                'id' => 'ISO22301-8.4.3',
                'title' => 'Warning and Communication',
                'description' => 'The organization shall establish, implement and maintain warning and communication arrangements.',
                'category' => 'BC Plans',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['5.26'],
                ],
            ],
            [
                'id' => 'ISO22301-8.4.4',
                'title' => 'Business Continuity Plans',
                'description' => 'The organization shall document business continuity plans and procedures that guide the response to a disruption and the continuation and recovery of prioritized activities, including roles, activation criteria and the resources needed.',
                'category' => 'BC Plans',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                ],
            ],

            [
                'id' => 'ISO22301-8.4.5',
                'title' => 'Recovery',
                'description' => 'The organization shall establish, implement, and maintain documented procedures enabling it to return prioritized activities to normal operating levels within required time frames following a disruption.',
                'category' => 'BC Plans',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'iso_27001_controls' => ['5.30'],
                ],
            ],

            // Clause 8.5: Exercise Programme
            [
                'id' => 'ISO22301-8.5',
                'title' => 'Exercise Programme',
                'description' => 'The organization shall establish, implement, and maintain an exercise programme to validate BC plans and procedures and identify opportunities for improvement at planned intervals.',
                'category' => 'Testing',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'audit_evidence' => true,
                ],
            ],

            // Clause 8.6: Evaluation of Business Continuity Documentation and Capabilities
            [
                'id' => 'ISO22301-8.6',
                'title' => 'Evaluation of Business Continuity Documentation and Capabilities',
                'description' => 'The organization shall evaluate BC documentation and capabilities to confirm they remain fit for purpose, and shall update them when changes or exercise outcomes indicate a need for improvement.',
                'category' => 'Testing',
                'priority' => 'high',
                'data_source_mapping' => [
                    'bcm_required' => true,
                    'audit_evidence' => true,
                ],
            ],

            // Clause 9: Performance Evaluation
            [
                'id' => 'ISO22301-9.1',
                'title' => 'Monitoring, Measurement, Analysis and Evaluation',
                'description' => 'The organization shall evaluate BCMS performance and effectiveness.',
                'category' => 'Performance Evaluation',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['9.1'],
                ],
            ],
            [
                'id' => 'ISO22301-9.2',
                'title' => 'Internal Audit',
                'description' => 'The organization shall conduct internal audits at planned intervals.',
                'category' => 'Performance Evaluation',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['9.2'],
                    'audit_evidence' => true,
                ],
            ],
            [
                'id' => 'ISO22301-9.3',
                'title' => 'Management Review',
                'description' => 'Top management shall review the BCMS at planned intervals.',
                'category' => 'Performance Evaluation',
                'priority' => 'critical',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['9.3'],
                    'audit_evidence' => true,
                ],
            ],

            // Clause 10: Improvement
            [
                'id' => 'ISO22301-10.1',
                'title' => 'Nonconformity and Corrective Action',
                'description' => 'When nonconformity occurs, the organization shall react, evaluate and take corrective action.',
                'category' => 'Improvement',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['10.1'],
                ],
            ],
            [
                'id' => 'ISO22301-10.2',
                'title' => 'Continual Improvement',
                'description' => 'The organization shall continually improve the suitability, adequacy and effectiveness of the BCMS.',
                'category' => 'Improvement',
                'priority' => 'high',
                'data_source_mapping' => [
                    'iso_27001_controls' => ['10.2'],
                ],
            ],
        ];
    }
}
