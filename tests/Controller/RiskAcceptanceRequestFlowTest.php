<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AuditLog;
use App\Entity\Risk;
use App\Entity\Tenant;
use App\Entity\User;
use App\Enum\RiskStatus;
use App\Enum\TreatmentStrategy;
use App\Service\ModuleConfigurationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Asking for a risk acceptance: a refused request answers 422 with a message in the user's language, the page shows
 * no raw placeholders, and a rejection stays visible on the risk page.
 */
final class RiskAcceptanceRequestFlowTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $user;
    private Risk $risk;
    private string $uid;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = str_replace('.', '', uniqid('rar', true));
        $this->tenant = (new Tenant())->setName('RAR ' . $this->uid)->setCode('rar_' . $this->uid);
        $this->tenant->setActiveModules(array_values(array_unique([
            ...static::getContainer()->get(ModuleConfigurationService::class)->getInstanceDefaultModules(), 'risks', 'risk_appetite',
        ])));
        $this->em->persist($this->tenant);
        $this->user = (new User())->setEmail('rar_' . $this->uid . '@example.com')->setFirstName('Rita')->setLastName('Risiko')
            ->setRoles(['ROLE_ADMIN'])->setPassword('hashed_password')->setTenant($this->tenant)->setAuthProvider('local')->setIsActive(true);
        $this->em->persist($this->user);
        $this->risk = (new Risk())->setTenant($this->tenant)->setTitle('Risiko ' . $this->uid)->setDescription('d')->setCategory('operational')
            ->setThreat('t')->setVulnerability('v')->setProbability(3)->setImpact(3)->setResidualProbability(2)->setResidualImpact(2)
            ->setStatus(RiskStatus::Assessed)->setTreatmentStrategy(TreatmentStrategy::Accept)->setRiskOwner($this->user);
        $this->em->persist($this->risk);
        $this->em->flush();
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        $conn = $this->em->getConnection();
        foreach (['audit_log', 'risk'] as $table) {
            try {
                $conn->executeStatement($table === 'audit_log'
                    ? 'DELETE FROM audit_log WHERE entity_type = ? AND entity_id = ?'
                    : "DELETE FROM $table WHERE tenant_id = ?", $table === 'audit_log' ? ['Risk', $this->risk->getId()] : [$this->tenant->getId()]);
            } catch (\Throwable) {
            }
        }
        try {
            $conn->executeStatement('DELETE FROM users WHERE tenant_id = ?', [$this->tenant->getId()]);
            $conn->delete('tenant', ['id' => $this->tenant->getId()]);
        } catch (\Throwable) {
        }
        parent::tearDown();
    }

    #[Test]
    public function theRequestPageShowsNoRawPlaceholdersAndNoEnglishThresholdTexts(): void
    {
        $page = $this->client->request('GET', '/de/risk/' . $this->risk->getId() . '/request-acceptance');

        self::assertResponseIsSuccessful();
        $text = $page->filter('main')->text();
        self::assertStringNotContainsString('%threshold%', $text);
        self::assertStringNotContainsString('%score%', $text);
        self::assertStringNotContainsString('Automatic Acceptance', $text);
        self::assertStringNotContainsString('Medium risks', $text);
        self::assertStringContainsString('Automatische Akzeptanz', $text);
    }

    #[Test]
    public function aRefusedRequestAnswers422WithAGermanMessage(): void
    {
        $page = $this->client->request('GET', '/de/risk/' . $this->risk->getId() . '/request-acceptance');
        $form = $page->filter('form')->reduce(static fn ($f): bool => $f->filter('textarea[name="justification"]')->count() > 0)->form();
        $form['justification'] = 'Kosten übersteigen den Nutzen';
        $form['expiry_date'] = (new \DateTimeImmutable('+6 months'))->format('Y-m-d');

        $page = $this->client->submit($form);

        // No risk appetite is defined for this organisation: the request is refused, visibly.
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Risikoappetit', $page->text());
        self::assertStringNotContainsString('Risk appetite must be approved', $page->text());
    }

    #[Test]
    public function aRejectionAndItsReasonStayVisibleOnTheRiskPage(): void
    {
        $log = (new AuditLog())->setTenant($this->tenant)->setAction('risk_acceptance_rejected')->setEntityType('Risk')->setEntityId($this->risk->getId())
            ->setUserName($this->user->getEmail())->setNewValues(json_encode(['rejected_by' => 'Leitung Lena', 'reason' => 'Maßnahme X fehlt noch'], \JSON_THROW_ON_ERROR))
            ->setCreatedAt(new \DateTimeImmutable());
        $this->em->persist($log);
        $this->em->flush();

        $page = $this->client->request('GET', '/de/risk/' . $this->risk->getId());

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Maßnahme X fehlt noch', $page->text());
        self::assertStringContainsString('Leitung Lena', $page->text());
    }
}
