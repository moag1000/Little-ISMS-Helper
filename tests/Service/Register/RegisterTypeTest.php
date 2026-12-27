<?php

declare(strict_types=1);

namespace App\Tests\Service\Register;

use App\Enum\RegisterType;
use App\Service\Register\RegisterLinkTypes;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RegisterTypeTest extends TestCase
{
    #[Test]
    public function everyTypeNamesItsNormAndMaintainer(): void
    {
        foreach (RegisterType::cases() as $type) {
            self::assertNotSame('', $type->normReference(), $type->value);
            self::assertStringStartsWith('ROLE_', $type->maintainerRole(), $type->value);
            self::assertGreaterThan(0, $type->reviewMonths(), $type->value);
        }
    }

    #[Test]
    public function everyLinkFieldIsAKnownLinkKind(): void
    {
        foreach (RegisterType::cases() as $type) {
            foreach ($type->linkFields() as $field) {
                self::assertNotSame('', RegisterLinkTypes::classOf($field), $type->value . '.' . $field);
            }
        }
    }

    #[Test]
    public function categoriesOnlyForTypesThatUseThem(): void
    {
        foreach (RegisterType::cases() as $type) {
            if (!$type->uses('category')) {
                self::assertSame([], $type->categories(), $type->value);
            }
        }
    }

    #[Test]
    public function communicationIsReviewedQuarterlyAndLegalByCompliance(): void
    {
        self::assertSame(3, RegisterType::COMMUNICATION->reviewMonths());
        self::assertSame('ROLE_COMPLIANCE_MANAGER', RegisterType::LEGAL_REQUIREMENT->maintainerRole());
        self::assertSame('register.type.legal_requirement.field.reference', RegisterType::LEGAL_REQUIREMENT->labelKey('reference'));
        self::assertSame('register.field.frequency', RegisterType::COMMUNICATION->labelKey('frequency'));
    }

    #[Test]
    public function cryptoInventoryAnswersA824AndUsesCategoryRatingAndAlgorithm(): void
    {
        $type = RegisterType::CRYPTO_OBJECT;
        self::assertStringContainsString('A.8.24', $type->normReference());
        self::assertTrue($type->uses('rating'));
        self::assertTrue($type->uses('reference'));
        self::assertContains('certificate', $type->categories());
        self::assertSame('register.type.crypto_object.field.reference', $type->labelKey('reference'));
    }

    #[Test]
    public function tisaxLabelsFollowTheObjectivesAndAreValidForThreeYears(): void
    {
        $type = RegisterType::TISAX_LABEL;
        self::assertSame(\App\Enum\TisaxObjective::values(), $type->categories());
        self::assertSame('tisax', $type->requiredModule());
        self::assertNull(RegisterType::ROLE->requiredModule());
        self::assertSame(24, $type->reviewMonths(), 'renewal starts a year before the three years end (handbook 5.4.14.3)');
        self::assertSame(2, \App\Enum\TisaxObjective::CONFIDENTIAL->assessmentLevel());
        self::assertSame(3, \App\Enum\TisaxObjective::STRICTLY_CONFIDENTIAL->assessmentLevel());
        self::assertSame(3, \App\Enum\TisaxObjective::PROTO_PARTS->assessmentLevel());
        self::assertTrue(\App\Enum\TisaxObjective::INFO_HIGH->isRetired());
        $o = \App\Enum\TisaxObjective::class;
        self::assertSame(['information_security', 'data_protection'], $o::SPECIAL_DATA->catalogues());
        self::assertSame(['prototype_protection'], $o::TEST_VEHICLES->catalogues());
        self::assertSame([$o::DATA], $o::SPECIAL_DATA->included());
        self::assertContains($o::HIGH_AVAILABILITY, $o::INFO_VERY_HIGH->included());
        self::assertSame([], $o::CONFIDENTIAL->included());
        self::assertFalse(\App\Enum\TisaxObjective::CONFIDENTIAL->isRetired());
    }
}
