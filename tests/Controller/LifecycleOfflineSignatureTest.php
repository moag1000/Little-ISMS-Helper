<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\LifecycleController;
use App\Entity\Document;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\TenantContext;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * A four-eyes transition in an organisation where nobody else could countersign (one person does IT and
 * ISMS): the dropdown asks who countersigned outside the system, the answer is the reason. With a second
 * approver the transition files a request instead and asks for nothing.
 */
final class LifecycleOfflineSignatureTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Tenant $tenant;
    private User $actor;
    private string $uid;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->uid = str_replace('.', '', uniqid('los', true));
        $this->tenant = (new Tenant())->setName('LOS ' . $this->uid)->setCode('los_' . $this->uid);
        $this->em->persist($this->tenant);
        $this->actor = $this->makeUser('actor');
        $this->em->flush();
        static::getContainer()->get(TokenStorageInterface::class)
            ->setToken(new UsernamePasswordToken($this->actor, 'main', $this->actor->getRoles()));
        static::getContainer()->get(TenantContext::class)->setCurrentTenant($this->tenant);
    }

    private function makeUser(string $name): User
    {
        $user = (new User())->setEmail($name . '_' . $this->uid . '@example.com')->setFirstName('First')->setLastName($name)
            ->setRoles(['ROLE_MANAGER'])->setPassword('hashed_password')->setTenant($this->tenant)->setIsActive(true);
        $this->em->persist($user);

        return $user;
    }

    /** @return array<string, mixed> the publish entry of the allowed transitions */
    private function publishEntry(): array
    {
        $doc = (new Document())->setTenant($this->tenant)->setFilename('los.md')->setOriginalFilename('los.md')
            ->setMimeType('text/markdown')->setFileSize(1)->setFilePath('virtual:test')->setCategory('policy')
            ->setUploadedAt(new \DateTimeImmutable());
        $doc->setStatus('approved');
        $this->em->persist($doc);
        $this->em->flush();
        $body = json_decode((string) static::getContainer()->get(LifecycleController::class)
            ->allowedTransitions('document', (int) $doc->getId())->getContent(), true);
        foreach ($body['allowed_transitions'] as $transition) {
            if ($transition['name'] === 'publish') {
                return $transition;
            }
        }
        self::fail('publish is not offered');
    }

    #[Test]
    public function aOnePersonOrganisationIsAskedWhoCountersignedOutsideTheSystem(): void
    {
        $publish = $this->publishEntry();

        self::assertTrue($publish['four_eyes_required']);
        self::assertTrue($publish['offline_signature']);
        self::assertTrue($publish['reason_required'], 'the dropdown must ask for the reason, otherwise the POST ends in 422');
    }

    #[Test]
    public function withASecondApproverNothingIsAsked(): void
    {
        $this->makeUser('colleague');
        $this->em->flush();

        $publish = $this->publishEntry();

        self::assertFalse($publish['offline_signature']);
        self::assertFalse($publish['reason_required']);
    }

    #[Test]
    public function theRefusalIsReadableInGerman(): void
    {
        $doc = (new Document())->setTenant($this->tenant)->setFilename('los2.md')->setOriginalFilename('los2.md')
            ->setMimeType('text/markdown')->setFileSize(1)->setFilePath('virtual:test')->setCategory('policy')
            ->setUploadedAt(new \DateTimeImmutable());
        $doc->setStatus('approved');
        $this->em->persist($doc);
        $this->em->flush();

        $request = Request::create('/lifecycle/document/' . $doc->getId() . '/transition', 'POST', content: (string) json_encode(['transition' => 'publish']));
        $request->setLocale('de');
        $body = json_decode((string) static::getContainer()->get(LifecycleController::class)
            ->transition('document', (int) $doc->getId(), $request)->getContent(), true);

        self::assertSame('four_eyes_required', $body['error'] ?? null);
        self::assertStringNotContainsString('Four-eyes approval required', (string) ($body['message'] ?? ''));
    }
}
