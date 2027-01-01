<?php

declare(strict_types=1);

namespace App\Tests\Twig;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1780: a pill with overflow hidden was squeezed in every flex row ("100 %" stood as "100"). CSS is not run in PHPUnit, so the rule itself is held. */
final class StatusPillCssTest extends TestCase
{
    #[Test]
    public function thePillIsNeverSqueezedBelowItsText(): void
    {
        $css = (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/styles/fairy-aurora-components.css');
        self::assertSame(1, preg_match('/\n\.fa-status-pill \{(.*?)\n\}/s', $css, $m), 'the pill rule exists');

        self::assertStringContainsString('flex-shrink: 0', $m[1]);
        self::assertStringNotContainsString('overflow', $m[1], 'overflow hidden lets a flex item shrink below its content');
        self::assertStringNotContainsString('text-overflow', $m[1]);
    }

    #[Test]
    public function aLabelledProgressTrackKeepsRoomForItsNumber(): void
    {
        $css = (string) file_get_contents(\dirname(__DIR__, 2) . '/assets/styles/app.css');
        self::assertMatchesRegularExpression('/\.progress\.fa-progress--labelled\s*\{[^}]*min-width:/', $css);
    }
}
