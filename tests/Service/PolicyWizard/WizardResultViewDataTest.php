<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard;

use App\Service\PolicyWizard\WizardResultViewData;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WizardResultViewDataTest extends TestCase
{
    #[Test]
    public function snippetStripsMarkdownMarkersAndCollapsesWhitespace(): void
    {
        $body = "# Title\n\n> quote  text\n* bullet\n\nplain";

        self::assertSame('Title quote text bullet plain', WizardResultViewData::snippet($body));
    }

    #[Test]
    public function snippetIsCutAt280CharsWithEllipsis(): void
    {
        $snippet = WizardResultViewData::snippet(str_repeat('ä', 300));

        self::assertSame(str_repeat('ä', 280) . '…', $snippet);
        self::assertSame(str_repeat('ä', 280), WizardResultViewData::snippet(str_repeat('ä', 280)));
    }

    #[Test]
    public function emptyBodyHasNoSnippet(): void
    {
        self::assertNull(WizardResultViewData::snippet(''));
    }
}
