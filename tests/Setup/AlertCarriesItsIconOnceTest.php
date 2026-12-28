<?php

declare(strict_types=1);

namespace App\Tests\Setup;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** #1743: an alert that already has its icon (fa-alert__icon) does not repeat it as the first thing in its body. */
final class AlertCarriesItsIconOnceTest extends TestCase
{
    #[Test]
    public function noTemplateShowsTheIconOfAnAlertTwice(): void
    {
        $doubled = [];
        $pattern = '/<i class="fa-icon[^"]*fa-alert__icon[^"]*"[^>]*><\/i>\s*<div class="fa-alert__body">(?:\s*<p[^>]*>)?\s*<i class="fa-icon/';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/templates'));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && str_ends_with($file->getFilename(), '.twig')
                && preg_match($pattern, (string) file_get_contents($file->getPathname())) === 1) {
                $doubled[] = $file->getPathname();
            }
        }

        self::assertSame([], $doubled, 'the icon of these alerts is shown twice');
    }
}
