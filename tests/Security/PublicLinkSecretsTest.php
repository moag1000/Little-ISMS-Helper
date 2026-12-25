<?php

declare(strict_types=1);

namespace App\Tests\Security;

use App\Entity\SupplierQuestionnaire;
use App\Entity\Tenant;
use App\Security\Token\PublicLinkAccess;
use App\Security\Token\PublicLinkToken;
use App\Service\ModuleConfigurationService;
use App\Service\Restore\RestoreTenantGuard;
use App\Service\SupplierQuestionnaireService;
use App\Tests\Lifecycle\Support\YamlWorkflowLifecycle;
use App\Service\AuditLogger;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * S48: links nobody logs in for (Trust Center, supplier questionnaire) — organisation switched off or
 * module off answers 404, a questionnaire link can be replaced, and no restore takes a link secret
 * from a file (Z-06, Z-07, Z-10).
 */
#[AllowMockObjectsWithoutExpectations]
final class PublicLinkSecretsTest extends TestCase
{
    private function access(bool $moduleOn, ?LoggerInterface $logger = null): PublicLinkAccess
    {
        $modules = $this->createMock(ModuleConfigurationService::class);
        $modules->method('isModuleActiveForTenant')->willReturn($moduleOn);

        return new PublicLinkAccess($modules, $logger ?? $this->createMock(LoggerInterface::class));
    }

    #[Test]
    public function anActiveOrganisationWithTheModuleIsAdmittedAndLogged(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('info')->with('public_link.access', self::anything());

        $this->access(true, $logger)->admit((new Tenant())->setIsActive(true), 'suppliers', 'supplier_questionnaire');
    }

    #[Test]
    public function aSwitchedOffOrganisationAnswersLikeAnUnknownLink(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->access(true)->admit((new Tenant())->setIsActive(false), 'suppliers', 'supplier_questionnaire');
    }

    #[Test]
    public function anOrganisationWithoutTheModuleAnswersLikeAnUnknownLink(): void
    {
        $this->expectException(NotFoundHttpException::class);
        $this->access(false)->admit((new Tenant())->setIsActive(true), 'compliance', 'trust_center');
    }

    private function service(): SupplierQuestionnaireService
    {
        return new SupplierQuestionnaireService(
            $this->createMock(EntityManagerInterface::class),
            $this->createMock(AuditLogger::class),
            new YamlWorkflowLifecycle(),
        );
    }

    #[Test]
    public function replacingTheLinkKillsTheOldOneAndRestartsTheWindow(): void
    {
        $q = (new SupplierQuestionnaire())->setStatus(SupplierQuestionnaire::STATUS_SENT)->setSentAt(new \DateTimeImmutable('-89 days'));
        $old = $q->issuePublicToken();

        $new = $this->service()->reissueLink($q);

        self::assertNotNull($new);
        self::assertFalse($q->matchesPublicToken($old), 'the old link must stop working');
        self::assertTrue($q->matchesPublicToken($new));
        self::assertGreaterThan(new \DateTimeImmutable('-1 minute'), $q->getSentAt());
    }

    #[Test]
    public function onlyAQuestionnaireWaitingForAnswersGetsANewLink(): void
    {
        $q = (new SupplierQuestionnaire())->setStatus(SupplierQuestionnaire::STATUS_COMPLETED);
        $old = $q->issuePublicToken();

        self::assertNull($this->service()->reissueLink($q));
        self::assertTrue($q->matchesPublicToken($old), 'a closed questionnaire keeps its record untouched');
    }

    #[Test]
    public function aRevokedQuestionnaireTokenMatchesNoToken(): void
    {
        $q = new SupplierQuestionnaire();
        $token = $q->issuePublicToken();
        $q->revokePublicToken();

        self::assertFalse($q->matchesPublicToken($token));
        self::assertSame(PublicLinkToken::HASH_LENGTH, strlen(PublicLinkToken::unusable()));
    }

    #[Test]
    public function noRestoreTakesALinkSecretFromAFileNotEvenTheInstanceWideOne(): void
    {
        foreach (['publicPostureToken', 'publicPostureEnabled', 'publicPostureTokenExpiresAt'] as $field) {
            self::assertTrue(RestoreTenantGuard::isProtectedField('Tenant', $field, []), $field . ' (instance restore)');
            self::assertTrue(RestoreTenantGuard::isProtectedField('Tenant', $field, [1]), $field . ' (organisation restore)');
        }
        self::assertTrue(RestoreTenantGuard::isProtectedField('SupplierQuestionnaire', 'publicToken', []));
        self::assertTrue(RestoreTenantGuard::isProtectedField('SupplierQuestionnaire', 'publicToken', [1]));
    }

    /** A new link-token column must be listed, or a restore would take it from a file. */
    #[Test]
    public function everyLinkTokenColumnOfAnEntityIsListedAsLinkSecret(): void
    {
        $found = [];
        foreach (glob(dirname(__DIR__, 2) . '/src/Entity/{,Trait/}*.php', GLOB_BRACE) ?: [] as $file) {
            $code = (string) file_get_contents($file);
            if (preg_match_all('/private\s+\??string\s+\$(public\w*Token)\b/', $code, $m) === 0) {
                continue;
            }
            $entity = basename($file, '.php');
            foreach ($m[1] as $field) {
                // Traits (PublicPostureTrait) belong to Tenant.
                $found[$entity === 'PublicPostureTrait' ? 'Tenant' : $entity][] = $field;
            }
        }

        self::assertNotEmpty($found);
        foreach ($found as $entity => $fields) {
            foreach ($fields as $field) {
                self::assertContains($field, RestoreTenantGuard::LINK_SECRET_FIELDS[$entity] ?? [], $entity . '::' . $field);
            }
        }
    }
}
