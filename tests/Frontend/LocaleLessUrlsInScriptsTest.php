<?php

declare(strict_types=1);

namespace App\Tests\Frontend;

use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * Nearly every route lives under `/{_locale}`. A script that calls `/admin/...` without the language part gets
 * a 404 that no page test sees, because the page itself renders fine. The address has to come from the page
 * (`path()` passed as a Stimulus value), never be typed into the script.
 */
final class LocaleLessUrlsInScriptsTest extends KernelTestCase
{
    #[Test]
    public function noScriptCallsALocalisedRouteWithoutTheLanguagePart(): void
    {
        self::bootKernel();
        $router = static::getContainer()->get(RouterInterface::class);
        $bad = [];
        $checked = 0;

        $root = \dirname(__DIR__, 2) . '/assets';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || $file->getExtension() !== 'js' || str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }
            // Comments describe addresses, they do not call them; navigateWithLocale() adds the language itself, includes() only compares.
            $source = (string) file_get_contents($file->getPathname());
            $source = (string) preg_replace('~/\*.*?\*/~s', '', $source);
            $source = (string) preg_replace('~(^|\s)//[^\n]*~', '$1', $source);
            $source = (string) preg_replace('~\\.(includes|startsWith|endsWith)\\(\\s*([\'"`])~', '.$1($2_', $source);
            $source = (string) preg_replace('~navigateWithLocale\(\s*([\'"`])~', 'navigateWithLocale($1_', $source);
            if (!preg_match_all('/([\'"`])(\/[a-z][a-z0-9_\-]*(?:\/[^\'"`\s]*)?)\1/', $source, $m)) {
                continue;
            }
            foreach ($m[2] as $literal) {
                $path = preg_replace('/\$\{[^}]*\}/', '1', explode('?', $literal)[0]);
                if (!\is_string($path) || str_contains($path, '//') || preg_match('/\.[a-z0-9]{2,5}$/i', $path)) {
                    continue;
                }
                if (!$this->routeExists($router, $path) && $this->routeExists($router, '/de' . $path)) {
                    $bad[] = $file->getFilename() . ': ' . $literal;
                }
                ++$checked;
            }
        }

        self::assertGreaterThan(5, $checked, 'The scan found almost no addresses; the pattern no longer matches.');
        self::assertSame([], array_values(array_unique($bad)), 'These scripts call a route without the language part (404). Pass path() from the template as a Stimulus value.');
    }

    private function routeExists(RouterInterface $router, string $path): bool
    {
        try {
            $router->match($path);

            return true;
        } catch (MethodNotAllowedException) {
            return true;
        } catch (ResourceNotFoundException) {
            return false;
        }
    }
}
