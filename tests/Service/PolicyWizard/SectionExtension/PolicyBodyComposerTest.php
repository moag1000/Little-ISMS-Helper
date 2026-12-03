<?php

declare(strict_types=1);

namespace App\Tests\Service\PolicyWizard\SectionExtension;

use App\Service\PolicyWizard\SectionExtension\PolicyBodyComposer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PolicyBodyComposerTest extends TestCase
{
    #[Test]
    public function block_goes_in_front_of_the_closing_note(): void
    {
        $body = "# P\n\n## 1. Rules\nText.\n\n---\n*Cross-Refs: A.5.1*";

        self::assertSame(
            "# P\n\n## 1. Rules\nText.\n\n## Extra\n\nMore.\n\n---\n*Cross-Refs: A.5.1*\n",
            PolicyBodyComposer::insertBeforeClosingNote($body, "## Extra\n\nMore."),
        );
    }

    #[Test]
    public function body_without_closing_note_gets_the_block_appended(): void
    {
        self::assertSame("# P\n\nText.\n\nMore.\n", PolicyBodyComposer::insertBeforeClosingNote("# P\n\nText.\n", 'More.'));
    }

    #[Test]
    public function a_rule_followed_by_a_section_is_no_closing_note(): void
    {
        $body = "# P\n\n---\n\n## 2. Section\nText.";

        self::assertSame($body . "\n\nMore.\n", PolicyBodyComposer::insertBeforeClosingNote($body, 'More.'));
    }
}
