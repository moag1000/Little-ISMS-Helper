<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Risk;
use App\Entity\User;
use App\Form\RiskQuickType;
use App\Form\RiskType;
use App\Security\FieldVisibilityResolver;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * #1600: what FIELD_ROLE_MAP withholds on the detail page and in the REST API, the edit form does not
 * offer either (a NEW risk keeps the owner picker: nothing is read there and a plain user must name an owner, S28) — it would read and write the closed value. Every key of the map must be named below, so
 * a field added to the map has to meet its form here.
 */
final class RiskFormFieldVisibilityTest extends KernelTestCase
{
    /** FIELD_ROLE_MAP key → form children (RiskType; RiskQuickType takes only the owner). `ale` is computed, no input. */
    private const array FORM_FIELDS = [
        'owner' => ['riskOwner'],
        'ownerPerson' => ['riskOwnerPerson'],
        'ownerDeputies' => ['riskOwnerDeputyPersons'],
        'sle' => ['singleLossExpectancy'],
        'aro' => ['annualRateOfOccurrence'],
        'ale' => [],
    ];

    #[Test]
    public function everyKeyOfTheFieldMapMeetsItsFormChild(): void
    {
        self::bootKernel();
        $keys = array_keys(FieldVisibilityResolver::getFieldRoleMap()['Risk']);
        sort($keys);
        $named = array_keys(self::FORM_FIELDS);
        sort($named);
        self::assertSame($keys, $named, 'FIELD_ROLE_MAP[Risk] and the form children listed here drifted');
    }

    #[Test]
    public function aPersonWithoutTheRoleGetsNoClosedField(): void
    {
        $this->actAs('ROLE_USER');
        $form = $this->forms()->create(RiskType::class, $this->existingRisk(), ['csrf_protection' => false]);
        foreach (self::FORM_FIELDS as $key => $children) {
            foreach ($children as $child) {
                self::assertFalse($form->has($child), sprintf('the edit form offers "%s" (map key %s) to a ROLE_USER', $child, $key));
            }
        }
    }

    /** S28: a plain user creating a risk names its owner (not themselves) — nothing is read there, so the picker stays. */
    #[Test]
    public function aNewRiskStillAsksAPlainUserForItsOwner(): void
    {
        $this->actAs('ROLE_USER');
        // the builder only: building the view would prefill the unsaved test user into the picker
        $form = $this->forms()->createBuilder(RiskType::class, new Risk(), ['csrf_protection' => false]);
        self::assertTrue($form->has('riskOwner'));
        self::assertFalse($form->has('singleLossExpectancy'), 'the monetary fields stay closed on creation too');
    }

    #[Test]
    public function aManagerKeepsTheOwnerAndTheQuantitativeFields(): void
    {
        $this->actAs('ROLE_MANAGER');
        $form = $this->forms()->create(RiskType::class, $this->existingRisk(), ['csrf_protection' => false]);
        foreach (['riskOwner', 'riskOwnerPerson', 'riskOwnerDeputyPersons'] as $child) {
            self::assertTrue($form->has($child), $child);
        }
        self::assertTrue($this->forms()->create(RiskQuickType::class, $this->existingRisk(), ['csrf_protection' => false])->has('riskOwner'));
    }

    /** An existing record: the owner picker does not prefill it with the (unsaved) test user. */
    private function existingRisk(): Risk
    {
        $risk = new Risk();
        (new \ReflectionProperty(Risk::class, 'id'))->setValue($risk, 1);

        return $risk;
    }

    private function actAs(string $role): void
    {
        self::bootKernel();
        $user = (new User())->setRoles([$role]);
        static::getContainer()->get('security.token_storage')->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
    }

    private function forms(): FormFactoryInterface
    {
        return static::getContainer()->get(FormFactoryInterface::class);
    }
}
