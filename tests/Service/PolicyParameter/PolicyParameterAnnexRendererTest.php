<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyParameter;

use App\Entity\OrganizationSecurityProfile;
use App\Entity\Tenant;
use App\Repository\OrganizationSecurityProfileRepository;
use App\Service\PolicyParameter\FrameworkConstraintChecker;
use App\Service\PolicyParameter\FrameworkCoverageEvaluator;
use App\Service\PolicyParameter\ParameterRegisterBuilder;
use App\Service\PolicyParameter\PolicyBaselineApplier;
use App\Service\PolicyParameter\PolicyBaselineCatalog;
use App\Service\PolicyParameter\PolicyParameterAnnexRenderer;
use App\Service\PolicyParameter\PolicyParameterCatalog;
use App\Service\PolicyParameter\PolicyParameterResolver;
use App\Service\PolicyParameter\PolicyProfileManager;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class PolicyParameterAnnexRendererTest extends TestCase
{
    private function renderer(?OrganizationSecurityProfile $profile): PolicyParameterAnnexRenderer
    {
        $params = new PolicyParameterCatalog(\dirname(__DIR__, 3) . '/config/policy_parameters');
        $baselines = new PolicyBaselineCatalog(\dirname(__DIR__, 3) . '/config/policy_baselines');
        $manager = new PolicyProfileManager(
            $params,
            $baselines,
            new PolicyParameterResolver($params),
            new PolicyBaselineApplier($baselines),
            new FrameworkCoverageEvaluator($params, new FrameworkConstraintChecker()),
        );

        $repo = $this->createStub(OrganizationSecurityProfileRepository::class);
        $repo->method('findForTenant')->willReturn($profile);

        // Identity translator: returns the key so we can assert structure.
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(static fn (string $id): string => $id);

        return new PolicyParameterAnnexRenderer(
            $repo,
            $manager,
            new ParameterRegisterBuilder($params),
            $translator,
            $params,
        );
    }

    #[Test]
    public function it_names_where_each_value_of_the_text_is_set(): void
    {
        $profile = (new OrganizationSecurityProfile())
            ->setTenantId(2)
            ->setValue('mfa_scope', 'all')
            ->setValue('approval_model', 'dual_signoff');
        $body = "MFA: {{ policy.access.mfa_value }}. Alle {{ access.review_months }} Monate. "
            . 'Prüfung alle {{review.interval_months}} Monate.';

        $md = $this->renderer($profile)->render(
            $this->tenant(),
            ['dora'],
            $body,
            ['access.review_months' => 6, 'review.interval_months' => 24],
        );

        self::assertStringContainsString('## annex.heading', $md);
        self::assertStringContainsString('annex.col.origin', $md);
        self::assertStringContainsString('| all | annex.origin.profile | annex.authority.regulatory: DORA Art. 9(4)(d), RTS (EU) 2024/1774 Art. 21(f) |', $md);
        self::assertStringContainsString('recurring_duty.duty.access_review_campaign.title | annex.value.months | annex.origin.duty_default', $md);
        self::assertStringContainsString('annex.row.review_interval | annex.value.months | annex.origin.review', $md);
        // The approval model is set, but this text does not use it: no row.
        self::assertStringNotContainsString('dual_signoff', $md);
        self::assertStringNotContainsString('access_privileged', $md);
    }

    #[Test]
    public function a_value_nobody_set_is_named_as_the_default(): void
    {
        $md = $this->renderer(null)->render($this->tenant(), [], 'MFA: {{ policy.access.mfa_value }}', []);

        self::assertStringContainsString('| privileged_external | annex.origin.profile_default', $md);
    }

    #[Test]
    public function a_value_below_an_adopted_norm_is_said_in_the_policy(): void
    {
        // "privileged_only" is below DORA's minimum: remote access needs strong authentication too (RTS 2024/1774 Art. 21(f)).
        $profile = (new OrganizationSecurityProfile())->setTenantId(2)->setValue('mfa_scope', 'privileged_only');
        $md = $this->renderer($profile)->render($this->tenant(), ['dora'], 'MFA: {{ policy.access.mfa_value }}', []);

        self::assertStringContainsString('| privileged_only | annex.origin.profile | annex.not_met |', $md);
    }

    #[Test]
    public function a_text_without_set_values_gets_no_section(): void
    {
        self::assertSame('', $this->renderer(null)->render($this->tenant(), ['dora'], 'Kein Wert.', ['review.interval_months' => 12]));
    }

    private function tenant(): Tenant
    {
        $tenant = new Tenant();
        (new \ReflectionProperty(Tenant::class, 'id'))->setValue($tenant, 2);

        return $tenant;
    }
}
