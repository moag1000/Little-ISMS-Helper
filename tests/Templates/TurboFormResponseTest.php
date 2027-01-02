<?php

declare(strict_types=1);

namespace App\Tests\Templates;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * #1828: Turbo throws away the answer to a form POST that is a page (200) instead of a redirect
 * ("Form responses must redirect to another location"). PHPUnit has no Turbo, so the controller
 * tests were green while the browser showed nothing. Forms whose route answers with a page
 * (secrets shown once, result pages) must switch Turbo off: this test reads every <form>
 * that posts to such a route.
 */
final class TurboFormResponseTest extends TestCase
{
    /** Routes whose POST answers with a page, not a redirect. */
    private const PAGE_ANSWER_ROUTES = [
        'app_profile_mfa_setup_totp',
        'app_profile_mfa_regenerate_backup',
        'app_api_tokens_create',
        'public_supplier_questionnaire_submit',
        'admin_loader_fixer_run_one',
        'admin_loader_fixer_run_all',
        'admin_compliance_import_commit',
    ];

    /** @return iterable<string, array{string}> */
    public static function routes(): iterable
    {
        foreach (self::PAGE_ANSWER_ROUTES as $route) {
            yield $route => [$route];
        }
    }

    #[Test]
    #[DataProvider('routes')]
    public function everyFormPostingToAPageAnswerTurnsTurboOff(string $route): void
    {
        $root = \dirname(__DIR__, 2);
        $found = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/templates')) as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.twig')) {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            if (preg_match_all('#<form\b[^>]*path\(\'' . preg_quote($route, '#') . '\'[^>]*>#s', $source, $m) < 1) {
                continue;
            }
            foreach ($m[0] as $tag) {
                ++$found;
                self::assertStringContainsString('data-turbo="false"', $tag, $file->getPathname() . ' posts to ' . $route);
            }
        }
        self::assertGreaterThan(0, $found, 'no form found for ' . $route);
    }
}
