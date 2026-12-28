<?php

declare(strict_types=1);

/**
 * What the people of the demo organisation did in the last days, done through the services of the
 * application, so activity feed and audit log show real entries. Included by load.php.
 *
 * @var App\Kernel $kernel
 * @var Doctrine\ORM\EntityManagerInterface $entityManager
 * @var Doctrine\DBAL\Connection $connection
 */

use App\Entity\AuditFinding;
use App\Entity\AuditFreeze;
use App\Entity\Comment;
use App\Entity\Control;
use App\Entity\DataBreach;
use App\Entity\DataSubjectRequest;
use App\Entity\Incident;
use App\Entity\RiskTreatmentPlan;
use App\Entity\Suggestion;
use App\Entity\Supplier;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\ManagementDecisionType;
use App\Service\AuditFreezeService;
use App\Service\ManagementDecision\DecisionProposalBuilder;
use App\Service\ManagementDecision\ManagementDecisionService;
use App\Service\Suggestion\SuggestionQueue;
use App\Service\TenantContext;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

$services = $kernel->getContainer();
$tenant = $entityManager->getRepository(Tenant::class)->findOneBy(['code' => 'demo']);
$one = static fn (string $class, array $by): object => $entityManager->getRepository($class)->findOneBy($by)
    ?? throw new RuntimeException($class . ' not found: ' . json_encode($by));
/** Runs $work signed in as one of the people. */
$as = static function (string $who, callable $work) use ($services, $entityManager, $one): void {
    $user = $one(User::class, ['email' => $who . '@example.com']);
    $services->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    $work($user);
    $entityManager->flush();
};

$services->get(TenantContext::class)->runAs($tenant, static function () use ($services, $tenant, $entityManager, $connection, $one, $as): void {
    $as('c.brandt', static function (User $user) use ($services, $tenant): void {
        $decision = $services->get(ManagementDecisionService::class)->record(
            $tenant,
            ManagementDecisionType::RiskCriteria,
            'Risikokriterien: Schwelle „kritisch“ ab 20',
            'Matrix 5×5 beibehalten, Akzeptanz ab „hoch“ nur durch die Geschäftsführung.',
            $user,
            snapshot: $services->get(DecisionProposalBuilder::class)->criteriaSnapshot($tenant),
        );
        $decision->setRequestedAt(new DateTimeImmutable('-132 days'))->setDecidedAt(new DateTimeImmutable('-120 days'));
    });
    // The registers of clause 4 were built from these proposals long ago; six proposals are still open.
    $as('s.wagner', static function (User $user) use ($services, $entityManager): void {
        $open = 0;
        foreach ($entityManager->getRepository(Suggestion::class)->findBy(['status' => 'pending'], ['id' => 'ASC']) as $suggestion) {
            $register = str_starts_with($suggestion->getKind(), 'register.');
            if (!$register && $open < 6) {
                ++$open;
                continue;
            }
            $register
                ? $services->get(SuggestionQueue::class)->accept($suggestion, $user)
                : $services->get(SuggestionQueue::class)->reject($suggestion, $user, 'Geprüft, Wert bleibt.');
        }
    });

    // From here on the log is the story: the import itself is nobody's work.
    $connection->executeStatement('TRUNCATE audit_log');

    $as('m.schweiger', static function () use ($one): void {
        $one(Supplier::class, ['name' => 'Salesforce.com Germany GmbH'])->setSecurityRequirements('SSO mit zweitem Faktor, jährlicher SOC-2-Bericht, Meldung von Vorfällen binnen 24 Stunden.');
    });
    $as('n.albrecht', static function () use ($one): void {
        $one(AuditFinding::class, ['findingNumber' => 'F-02'])->setEvidence('Lieferantenregister, Stichprobe 5. Fragebogen am Montag versendet.');
    });
    $as('t.becker', static function () use ($one): void {
        $one(RiskTreatmentPlan::class, ['title' => 'Netz zwischen Büro und Fertigung trennen'])->setImplementationNotes('Linien 1 und 2 umgestellt und abgenommen. Für die Linien 3 und 4 fehlen die Firewalls, Bestellung nach Freigabe des Budgets.');
    });
    $as('s.wagner', static function (User $user) use ($services, $tenant): void {
        $services->get(AuditFreezeService::class)->create(
            $tenant,
            'Stand für das Überwachungsaudit',
            new DateTimeImmutable('yesterday'),
            ['ISO27001'],
            AuditFreeze::PURPOSE_SURVEILLANCE,
            'Mit der Zertifizierungsstelle vereinbarter Stichtag.',
            $user,
        );
    });
    $as('t.becker', static function () use ($one): void {
        $one(Incident::class, ['status' => 'in_investigation'])->setImmediateActions('Konto gesperrt, Sitzungen beendet, Passwort zurückgesetzt. Absender und Zielseite blockiert, Weiterleitungsregeln im Postfach geprüft.');
    });
    $as('a.kleinschmidt', static function () use ($one): void {
        $one(DataBreach::class, ['status' => 'under_assessment'])->setMeasuresTaken('Zugang gesperrt. Umfang der abgerufenen Nachrichten wird aus den Protokollen ermittelt.');
    });
    $as('a.kleinschmidt', static function () use ($one): void {
        $one(DataSubjectRequest::class, ['status' => 'in_progress'])->setNotes('Identität geprüft. Export aus dem Ersatzteil-Shop liegt vor, Prüfung auf Daten Dritter läuft.');
    });
    $as('t.becker', static function () use ($one): void {
        $one(Control::class, ['controlId' => 'A.8.5'])->setImplementationNotes('MFA für Administratoren und VPN aktiv. Webmail nach dem Vorfall vorgezogen: Vertrieb ab Montag, alle bis Ende Januar.');
    });

    $incident = $one(Incident::class, ['status' => 'in_investigation']);
    foreach ([
        't.becker' => 'Anmeldungen der letzten 72 Stunden geprüft: ein fremder Zugriff am Nachmittag, danach keiner mehr.',
        's.wagner' => 'Danke. Frühwarnung nach NIS-2 bereite ich vor, bitte Protokollauszug als Nachweis ablegen.',
        'a.kleinschmidt' => 'Rund 310 Kundenkontakte waren erreichbar. Ich prüfe die Meldung nach Art. 33.',
    ] as $who => $text) {
        $as($who, static function (User $user) use ($entityManager, $tenant, $incident, $text): void {
            $comment = (new Comment())->setTenant($tenant)->setEntityType('Incident')->setEntityId((int) $incident->getId())->setAuthor($user)->setBody($text);
            $entityManager->persist($comment);
        });
    }
});
$services->get('security.token_storage')->setToken(null);
echo "  ✓ everyday.php\n";
