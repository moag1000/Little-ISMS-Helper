<?php

declare(strict_types=1);

namespace App\Tests\Lifecycle;

use App\Entity\DataSubjectRequest;
use App\Lifecycle\FourEyes\LifecycleCountersign;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Translation\LocaleSwitcher;

/** #1706: the four-eyes inbox names a data subject request in words, not "DataSubjectRequest #3". */
final class CountersignRecordLabelTest extends KernelTestCase
{
    #[Test]
    public function aRecordWithoutTitleIsNamedByItsTypeInTheLanguageOfThePerson(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(LifecycleCountersign::class);
        $label = new \ReflectionMethod($service, 'label');

        $word = self::getContainer()->get(LocaleSwitcher::class)->runWithLocale(
            'de',
            static fn (): string => $label->invoke($service, new DataSubjectRequest(), 'data-subject-request'),
        );

        self::assertStringStartsWith('Betroffenenanfrage #', $word);
    }
}
