<?php

declare(strict_types=1);

/**
 * Deichblick Software GmbH: twelve people, one of them does IT, quality and the ISMS on the side. Fourth week
 * with the application, started from the generic baseline. A customer (Musterwerk GmbH) has sent its supplier
 * questionnaire. Included by load.php.
 *
 * @var App\Kernel $kernel
 * @var Doctrine\ORM\EntityManagerInterface $entityManager
 * @var Doctrine\DBAL\Connection $connection
 */

use App\Entity\AnswerLibraryEntry;
use App\Entity\Asset;
use App\Entity\Control;
use App\Entity\Document;
use App\Entity\IndustryBaseline;
use App\Entity\ISMSContext;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\ManagementDecisionType;
use App\Service\AnnexAControlsBootstrapService;
use App\Service\IndustryBaselineApplier;
use App\Service\ManagementDecision\ManagementDecisionService;
use App\Service\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

$services = $kernel->getContainer();
$entityManager->clear();
$password = (string) $connection->fetchOne("SELECT password FROM users WHERE email = 'screenshots@local.test'");

$tenant = (new Tenant())
    ->setCode('deichblick')
    ->setName('Deichblick Software GmbH')
    ->setIsActive(true)
    ->setSettings(['organisation' => ['industries' => ['it_services'], 'employee_count' => '11-50', 'country' => 'DE', 'selected_frameworks' => ['ISO27001']]])
    ->setActiveModules([
        'core', 'assets', 'risks', 'controls', 'incidents', 'audits', 'reviews', 'authentication', 'audit_logging', 'notifications',
        'documents', 'objectives', 'workflows', 'compliance', 'privacy', 'suppliers', 'persons', 'training',
        'corrective_actions', 'risk_treatment_plans', 'answer_library', 'interested_parties',
    ]);
$tenant->setStatus(Tenant::STATUS_ACTIVE);
$entityManager->persist($tenant);

$people = [];
foreach ([
    't.carstens' => ['Toni', 'Carstens', ['ROLE_ADMIN'], 'IT, Qualität und Informationssicherheit'],
    'w.johannsen' => ['Wiebke', 'Johannsen', ['ROLE_TOP_MGMT'], 'Geschäftsführung'],
] as $name => [$first, $last, $roles, $job]) {
    $user = (new User())
        ->setEmail($name . '@example.com')
        ->setFirstName($first)
        ->setLastName($last)
        ->setRoles($roles)
        ->setPassword($password)
        ->setAuthProvider('local')
        ->setIsActive(true)
        ->setIsVerified(true)
        ->setJobTitle($job)
        ->setTenant($tenant)
        ->setLanguage('de');
    $entityManager->persist($user);
    $people[$name] = $user;
}
$entityManager->flush();

$services->get(TenantContext::class)->runAs($tenant, static function () use ($services, $entityManager, $tenant, $people): void {
    $toni = $people['t.carstens'];
    $services->get('security.token_storage')->setToken(new UsernamePasswordToken($toni, 'main', $toni->getRoles()));

    $context = $entityManager->getRepository(ISMSContext::class)->findOneBy(['tenant' => $tenant]) ?? (new ISMSContext())->setTenant($tenant);
    $context->setOrganizationName('Deichblick Software GmbH')
        ->setIsmsScope('Entwicklung und Betrieb des Produktkonfigurators für Maschinenbauer, Büro Husum und mobiles Arbeiten.')
        ->setExternalIssues('Kunden, die selbst unter NIS-2 fallen, verlangen Nachweise von ihren Lieferanten.')
        ->setInternalIssues('Zwölf Beschäftigte, keine eigene Sicherheitsabteilung.');
    $entityManager->persist($context);
    $entityManager->flush();

    $services->get(AnnexAControlsBootstrapService::class)->ensureLoadedForTenant($tenant);
    $services->get(IndustryBaselineApplier::class)->apply(
        $entityManager->getRepository(IndustryBaseline::class)->findOneBy(['code' => 'BL-GENERIC-v1']),
        $tenant,
        $toni,
    );

    // Four weeks of work on what the baseline put there.
    foreach ($entityManager->getRepository(Asset::class)->findBy(['tenant' => $tenant]) as $asset) {
        $asset->setOwnerUser($toni);
    }
    foreach ($entityManager->getRepository(Risk::class)->findBy(['tenant' => $tenant]) as $risk) {
        $risk->setRiskOwner($toni)->setReviewDate(new DateTime('+150 days'))
            ->setResidualProbability(max(1, $risk->getProbability() - 1))->setResidualImpact($risk->getImpact());
    }
    $done = ['A.5.1', 'A.5.2', 'A.5.9', 'A.5.15', 'A.5.17', 'A.5.23', 'A.6.6', 'A.7.1', 'A.8.1', 'A.8.2', 'A.8.5', 'A.8.7', 'A.8.8', 'A.8.28'];
    $running = ['A.5.10' => 50, 'A.5.24' => 40, 'A.5.34' => 60, 'A.6.3' => 30, 'A.8.13' => 70, 'A.8.15' => 40];
    foreach ($entityManager->getRepository(Control::class)->findBy(['tenant' => $tenant, 'applicable' => true]) as $control) {
        $id = $control->getControlId();
        $control->setResponsiblePersonUser($toni)->setJustification('Aus dem Startpaket übernommen und geprüft.');
        if (in_array($id, $done, true)) {
            $control->setImplementationStatus('implemented')->setImplementationPercentage(100)->setLastReviewDate(new DateTime('-9 days'))->setNextReviewDate(new DateTime('+356 days'));
        } elseif (isset($running[$id])) {
            $control->setImplementationStatus('in_progress')->setImplementationPercentage($running[$id])->setTargetDate(new DateTime($id === 'A.8.13' ? '+6 days' : '+40 days'));
        }
        if ($id === 'A.8.13') {
            $control->setImplementationNotes('Tägliche Sicherung in ein zweites Rechenzentrum, Kopie 30 Tage unveränderbar. Es fehlt: eine Wiederherstellung probieren und die Dauer aufschreiben.');
            foreach ($entityManager->getRepository(Risk::class)->findBy(['tenant' => $tenant, 'title' => 'Backup-Wiederherstellung nie validiert']) as $risk) {
                $control->addRisk($risk);
            }
        }
    }

    $policy = (new Document())->setTenant($tenant)
        ->setFilename('leitlinie-informationssicherheit.pdf')->setOriginalFilename('Leitlinie Informationssicherheit.pdf')
        ->setMimeType('application/pdf')->setFileSize(84_213)->setFilePath('leitlinie-informationssicherheit.pdf')
        ->setCategory('policy')->setDescription('Zwei Seiten: Ziele, Verantwortung, Meldeweg.')
        ->setUploadedBy($toni);
    $policy->setStatus('in_review');
    $entityManager->persist($policy);

    foreach ([
        ['Haben Sie Regeln zur Informationssicherheit, und wer hat sie freigegeben?', 'Ja. Die Leitlinie zur Informationssicherheit ist von der Geschäftsführung gebilligt und wird jährlich überprüft.', AnswerLibraryEntry::CATEGORY_GENERAL, 0, null],
        ['Ist der Zugang zu Systemen mit unseren Daten durch einen zweiten Faktor geschützt?', 'Ja, für alle Beschäftigten und alle Systeme mit Kundendaten, mit Authenticator-App oder Sicherheitsschlüssel.', AnswerLibraryEntry::CATEGORY_ACCESS_CONTROL, 3, 'now'],
        ['Wie oft sichern Sie Daten, und haben Sie die Wiederherstellung getestet?', 'Tägliche Sicherung in ein zweites Rechenzentrum, 30 Tage unveränderbar. Der erste dokumentierte Wiederherstellungstest ist für die nächsten Tage geplant.', AnswerLibraryEntry::CATEGORY_BCM, 0, null],
        ['Wie schnell melden Sie uns einen Sicherheitsvorfall?', 'Binnen 24 Stunden nach Feststellung an die von Ihnen benannte Kontaktstelle.', AnswerLibraryEntry::CATEGORY_INCIDENT, 1, 'now'],
        ['Welche Unterauftragnehmer verarbeiten unsere Daten?', 'Ein Hosting-Dienstleister mit Standort Deutschland und Zertifikat nach ISO 27001. Vertrag zur Auftragsverarbeitung liegt vor.', AnswerLibraryEntry::CATEGORY_SUPPLIER, 1, 'now'],
    ] as [$question, $answer, $category, $uses, $last]) {
        $entry = (new AnswerLibraryEntry())->setTenant($tenant)->setQuestion($question)->setAnswer($answer)
            ->setCategory($category)->setUseCount($uses)->setCreatedBy($toni);
        if ($last !== null) {
            $entry->setLastUsedAt(new DateTimeImmutable($last));
        }
        $entityManager->persist($entry);
    }
    $entityManager->flush();

    $decisions = $services->get(ManagementDecisionService::class);
    $decision = $decisions->prepare($tenant, ManagementDecisionType::Policy, $toni, 'de');
    $decision->setTitle('Leitlinie Informationssicherheit')
        ->setProposal('Zwei Seiten: was wir schützen, wer wofür zuständig ist, wohin ein Vorfall gemeldet wird. Gilt ab Unterschrift, Überprüfung in zwölf Monaten.')
        ->setDueDate(new DateTimeImmutable('+4 days'));
    $decisions->submit($decision);
});
$services->get('security.token_storage')->setToken(null);
$entityManager->clear();
// The baseline was applied four weeks ago; one mail channel is set up.
foreach (['applied_baseline' => 'applied_at', 'asset' => 'created_at', 'risk' => 'created_at', 'control' => 'created_at'] as $table => $column) {
    $connection->executeStatement("UPDATE {$table} SET {$column} = {$column} - INTERVAL 26 DAY WHERE tenant_id = ?", [$tenant->getId()]);
}
$connection->executeStatement('UPDATE risk SET updated_at = NOW() - INTERVAL 12 DAY WHERE tenant_id = ?', [$tenant->getId()]);
$connection->executeStatement(
    "INSERT INTO notification_channel (tenant_id, name, type, config, is_active, verified_at, created_at, updated_at, lock_version) VALUES (?, 'Toni Carstens (E-Mail)', 'email', ?, 1, NOW(), NOW(), NOW(), 0)",
    [$tenant->getId(), json_encode(['recipients' => ['sicherheit@deichblick.example.com']])],
);
$connection->executeStatement(
    'UPDATE users SET completed_tours = (SELECT t FROM (SELECT completed_tours AS t FROM users WHERE email = ?) other), last_login_at = NOW() - INTERVAL 2 HOUR WHERE tenant_id = ?',
    ['s.wagner@example.com', $tenant->getId()],
);
foreach ([
    ['Kunden aus dem Maschinenbau', 'customer', 'critical', 'Nachweis der Informationssicherheit, Meldung von Vorfällen binnen 24 Stunden'],
    ['Beschäftigte', 'employee', 'high', 'Klare Regeln, die sich im Alltag einhalten lassen'],
    ['Hosting-Dienstleister', 'supplier', 'high', 'Klare Zuständigkeit im gemeinsamen Betrieb'],
] as [$name, $type, $importance, $requirements]) {
    $connection->executeStatement(
        "INSERT INTO interested_party (name, party_type, importance, requirements, created_at, tenant_id, status, lock_version) VALUES (?, ?, ?, ?, NOW(), ?, 'active', 0)",
        [$name, $type, $importance, $requirements, $tenant->getId()],
    );
}
echo "  ✓ small.php\n";
