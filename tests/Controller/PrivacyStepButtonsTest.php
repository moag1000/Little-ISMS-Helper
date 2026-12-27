<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Consent;
use App\Entity\DataBreach;
use App\Entity\DataProtectionImpactAssessment;
use App\Entity\DataSubjectRequest;
use App\Entity\FourEyesApprovalRequest;
use App\Entity\ProcessingActivity;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleConfigurationService;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Csrf\TokenGenerator\UriSafeTokenGenerator;

/**
 * The privacy buttons that apply a lifecycle step by themselves (#1649, #1650, #1652): they
 * must do what the status menu does — give the reason, ask a second person where the
 * step is four-eyes, and never leave a record half written.
 */
final class PrivacyStepButtonsTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $dpo;
    private User $secondDpo;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        $container = static::getContainer();
        $modules = $this->createStub(ModuleConfigurationService::class);
        $modules->method('isModuleActive')->willReturn(true);
        $modules->method('isModuleActiveForTenant')->willReturn(true);
        $container->set(ModuleConfigurationService::class, $modules);
        $this->em = $container->get(EntityManagerInterface::class);

        $uid = uniqid('pst_', true);
        $this->tenant = (new Tenant())->setName('Privacy ' . $uid)->setCode('pst_' . substr($uid, -10));
        $this->em->persist($this->tenant);
        $this->dpo = $this->user('dpo1_' . $uid, ['ROLE_DPO', 'ROLE_MANAGER']);
        $this->secondDpo = $this->user('dpo2_' . $uid, ['ROLE_DPO', 'ROLE_MANAGER']);
        $this->em->flush();
        $this->client->loginUser($this->dpo);
    }

    /** @param list<string> $roles */
    private function user(string $slug, array $roles): User
    {
        $user = (new User())->setEmail($slug . '@example.com')->setFirstName('Pat')->setLastName($slug)
            ->setRoles($roles)->setPassword('x')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($user);

        return $user;
    }

    private function token(string $id, string $page = '/en/data-breach'): string
    {
        $this->client->request('GET', $page);
        $session = $this->client->getRequest()->getSession();
        $token = (new UriSafeTokenGenerator())->generateToken();
        $session->set('_csrf/' . $id, $token);
        $session->save();

        return $token;
    }

    #[Test]
    public function dataSubjectRequestCanBeCreatedAndAFailureIsVisible(): void
    {
        $this->client->request('POST', '/en/data-subject-request/new', ['data_subject_request' => [
            '_token' => 'csrf-token',
            'requestType' => 'access',
            'receivedAt' => (new DateTimeImmutable())->format('Y-m-d\TH:i'),
            'description' => 'Auskunft',
            'dataSubjectName' => 'Erika Muster',
            'assignedTo' => (string) $this->dpo->getId(),
        ]], [], ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_REFERER' => 'http://localhost/']);

        self::assertResponseRedirects(null, 302, 'a valid request is stored (it was refused with 422 and no message): ' . substr(strip_tags((string) $this->client->getResponse()->getContent()), 0, 0) . implode('|', $this->client->getCrawler()->filter('.invalid-feedback, .fa-alert, .form-error-message, li')->each(static fn ($n) => trim($n->text()))));
        self::assertNotNull($this->em->getRepository(DataSubjectRequest::class)->findOneBy(['dataSubjectName' => 'Erika Muster']));
    }

    #[Test]
    public function revokingAConsentWritesStatusAndWithdrawalTogether(): void
    {
        $consent = $this->consent();
        $id = $consent->getId();

        $this->client->request('POST', '/en/consent/' . $id . '/revoke', ['_token' => $this->token('revoke' . $id, '/en/consent/')]);
        self::assertResponseRedirects();
        $this->em->clear();
        $fresh = $this->em->find(Consent::class, $id);
        self::assertSame('active', $fresh->getStatus(), 'no reason: nothing is written');
        self::assertFalse($fresh->isRevoked());

        $this->client->request('POST', '/en/consent/' . $id . '/revoke', [
            '_token' => $this->token('revoke' . $id, '/en/consent/'),
            'revocationReason' => 'Per E-Mail widerrufen',
        ]);
        $this->em->clear();
        $fresh = $this->em->find(Consent::class, $id);
        self::assertSame('revoked', $fresh->getStatus(), $this->flashes());
        self::assertTrue($fresh->isRevoked());
    }

    #[Test]
    public function aFourEyesStepAsksTheSecondPersonInsteadOfFailing(): void
    {
        $dsr = (new DataSubjectRequest())->setTenant($this->tenant)->setRequestType('access')->setDataSubjectName('X Y')
            ->setDescription('d')->setReceivedAt(new DateTimeImmutable())->setStatus('in_progress');
        $this->em->persist($dsr);
        $this->em->flush();

        $this->client->request('POST', '/en/data-subject-request/' . $dsr->getId() . '/reject', [
            '_token' => $this->token('reject' . $dsr->getId(), '/en/data-subject-request'),
            'rejection_reason' => 'offensichtlich unbegründet',
        ]);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame('in_progress', $this->em->find(DataSubjectRequest::class, $dsr->getId())->getStatus(), 'waits for the second person');
        $pending = $this->em->getRepository(FourEyesApprovalRequest::class)->findBy(['actionType' => FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION]);
        self::assertNotEmpty($pending, 'the same counter-sign request as the status menu: ' . $this->flashes());
    }

    #[Test]
    public function onlyAPersonWhoMayConfirmGetsTheButtonAndTheRequesterSeesItWaiting(): void
    {
        $dsr = (new DataSubjectRequest())->setTenant($this->tenant)->setRequestType('access')->setDataSubjectName('X Y')
            ->setDescription('d')->setReceivedAt(new DateTimeImmutable())->setStatus('in_progress');
        $this->em->persist($dsr);
        $outsider = $this->user('outsider_' . uniqid(), ['ROLE_MANAGER']);
        $this->em->flush();
        $this->client->request('POST', '/en/data-subject-request/' . $dsr->getId() . '/reject', [
            '_token' => $this->token('reject' . $dsr->getId(), '/en/data-subject-request'),
            'rejection_reason' => 'offensichtlich unbegründet',
        ]);
        $request = $this->em->getRepository(FourEyesApprovalRequest::class)->findOneBy(['actionType' => FourEyesApprovalRequest::ACTION_LIFECYCLE_TRANSITION], ['id' => 'DESC']);
        self::assertNotNull($request);

        $decisions = static::getContainer()->get(\App\Lifecycle\FourEyes\CountersignDecisions::class);
        self::assertFalse($decisions->mayConfirm($request, $this->dpo), 'the requester never confirms their own request');
        self::assertTrue($decisions->mayConfirm($request, $this->secondDpo), 'the second person with the role may');
        self::assertFalse($decisions->mayConfirm($request, $outsider), 'a manager without the role of the step is not offered the button');

        $this->client->request('GET', '/en/four-eyes/inbox');
        $own = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Waits for a counter-signature', $own, 'the requester sees it waiting');
        self::assertStringNotContainsString('/four-eyes/' . $request->getId() . '/approve', $own, 'and gets no approve button');

        $this->client->loginUser($this->secondDpo);
        $this->client->request('GET', '/en/four-eyes/inbox');
        $second = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('/four-eyes/' . $request->getId() . '/approve', $second);
        self::assertStringNotContainsString('entity_type', $second, 'words, not the stored JSON');
    }

    #[Test]
    public function aRefusedBreachSaveSaysWhatIsMissingAndTheFirstCaptureIsPrefilled(): void
    {
        $service = static::getContainer()->get(\App\Service\DataBreachService::class);
        static::getContainer()->get(\App\Service\TenantContext::class)->setCurrentTenant($this->tenant);
        $breach = $service->prepareNewBreach();
        $service->prefillResponsible($breach, $this->dpo);
        self::assertNull($breach->getDataProtectionOfficer(), 'two data protection officers: nobody is guessed');

        $this->secondDpo->setIsActive(false);
        $this->em->flush();
        $resolver = static::getContainer()->get(\App\Service\Responsibility\ResponsibilityResolver::class);
        \Closure::fromCallable([$resolver, 'reset'])();
        $breach = $service->prepareNewBreach();
        $service->prefillResponsible($breach, $this->dpo);
        self::assertSame($this->dpo->getId(), $breach->getDataProtectionOfficer()?->getId(), 'the one officer is entered beforehand (#1651)');

        $this->client->request('POST', '/en/data-breach/new', ['data_breach' => ['_token' => 'csrf-token']], [], ['HTTP_ORIGIN' => 'http://localhost', 'HTTP_REFERER' => 'http://localhost/']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('The form was not saved', (string) $this->client->getResponse()->getContent(), 'a refused save names what is missing at the top');
    }

    #[Test]
    public function anEmptyStatusMenuSaysWhoMayDoTheStep(): void
    {
        $review = (new \App\Entity\ManagementReview())->setTitle('MR')->setReviewDate(new \DateTime('+1 day'));
        $review->setTenant($this->tenant);
        $this->em->persist($review);
        $this->em->flush();

        $this->client->request('GET', '/lifecycle/management-review/' . $review->getId() . '/allowed-transitions');
        self::assertResponseIsSuccessful();
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertSame([], $data['allowed_transitions'], 'a DPO/manager may not complete a management review');
        self::assertStringContainsString('top management', (string) ($data['withheld_hint'] ?? ''), 'the empty menu names who completes it (#1662)');
    }

    #[Test]
    public function notifyingTheAuthorityDoesNotWaitForASecondPerson(): void
    {
        $breach = (new DataBreach())->setTenant($this->tenant)->setReferenceNumber('B-' . uniqid())->setTitle('Panne')
            ->setStatus('under_assessment')->setSeverity('high')->setDetectedAt(new DateTimeImmutable())
            ->setDataCategories(['contact'])->setDataSubjectCategories(['customers'])->setBreachNature('n')
            ->setLikelyConsequences('c')->setMeasuresTaken('m')->setAffectedDataSubjects(3)
            ->setRequiresAuthorityNotification(true)->setRequiresSubjectNotification(false)->setRiskLevel('high');
        $this->em->persist($breach);
        $this->em->flush();

        $this->client->request('POST', '/en/data-breach/' . $breach->getId() . '/notify-authority', [
            '_token' => $this->token('notify_authority' . $breach->getId()),
            'authority_name' => 'Landesbeauftragte',
            'notification_method' => 'portal',
        ]);

        $this->em->clear();
        self::assertSame('authority_notified', $this->em->find(DataBreach::class, $breach->getId())->getStatus(), 'the 72-hour step is documented at once: ' . $this->flashes());
    }

    private function flashes(): string
    {
        return json_encode($this->client->getRequest()->getSession()->getFlashBag()->peekAll(), JSON_UNESCAPED_UNICODE) ?: '';
    }

    private function consent(): Consent
    {
        $pa = (new ProcessingActivity())->setTenant($this->tenant)->setName('PA')->setPurposes(['t'])
            ->setDataSubjectCategories(['customers'])->setPersonalDataCategories(['identification'])->setLegalBasis('consent');
        $this->em->persist($pa);
        $consent = (new Consent())->setTenant($this->tenant)->setProcessingActivity($pa)->setDataSubjectIdentifier('s-1')
            ->setIdentifierType('email')->setPurposes(['marketing'])->setConsentMethod('email')->setConsentText('ok')
            ->setGrantedAt(new DateTimeImmutable())->setDocumentedAt(new DateTimeImmutable())->setStatus('active');
        $this->em->persist($consent);
        $this->em->flush();

        return $consent;
    }
}
