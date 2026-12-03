<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use App\Attribute\PersonalDataResource;
use App\Service\Suggestion\Kind\AbstractAiKind;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * S37b (N3): free text about data subjects never goes to an external AI endpoint. The
 * kinds find themselves: every AI kind whose subject is a record about a person as a whole
 * (`#[PersonalDataResource]` without a field list) must say `personalFreeText() === true`.
 * A new kind on such a record fails here until it does.
 */
final class AiPersonalFreeTextContractTest extends TestCase
{
    #[Test]
    public function everyAiKindOnAPersonalRecordRunsLocalOnly(): void
    {
        $checked = 0;
        foreach (glob(dirname(__DIR__, 2) . '/src/Service/Suggestion/Kind/*.php') ?: [] as $file) {
            $class = 'App\\Service\\Suggestion\\Kind\\' . basename($file, '.php');
            $reflection = new \ReflectionClass($class);
            if ($reflection->isAbstract() || !$reflection->isSubclassOf(AbstractAiKind::class)) {
                continue;
            }
            /** @var AbstractAiKind $kind */
            $kind = $reflection->newInstanceWithoutConstructor();
            foreach ($kind->subjectClasses() as $subject) {
                $attribute = (new \ReflectionClass($subject))->getAttributes(PersonalDataResource::class)[0] ?? null;
                if ($attribute === null || $attribute->newInstance()->isFieldLevel()) {
                    continue;
                }
                $checked++;
                self::assertTrue(
                    $kind->personalFreeText(),
                    sprintf('%s reads %s (a record about a person as a whole) and must return true from personalFreeText().', $class, $subject),
                );
            }
        }
        self::assertGreaterThanOrEqual(2, $checked, 'the data subject request and the breach kinds must be found');
    }
}
