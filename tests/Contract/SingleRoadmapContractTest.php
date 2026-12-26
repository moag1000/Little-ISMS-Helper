<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * There is one roadmap: `ROADMAP.md` in the repository root. Plans, backlogs and phase lists live there;
 * finished ones move to `docs/archive/`. A second Markdown document named like a roadmap, backlog,
 * to-do list or plan fails here, so the files do not drift apart again.
 */
final class SingleRoadmapContractTest extends TestCase
{
    private const SKIP_DIRS = ['vendor', 'node_modules', 'var', '.git', 'public', 'archive'];
    private const NAME = '/(roadmap|backlog|todo|improvement[_-]?(plan|projects)|(feature|phase|sprint)[_-]?plan)/i';

    #[Test]
    public function theRoadmapExistsAtTheRoot(): void
    {
        self::assertFileExists(dirname(__DIR__, 2) . '/ROADMAP.md');
    }

    #[Test]
    public function noSecondRoadmapOrBacklogDocumentExists(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $f): bool => !($f->isDir() && in_array($f->getFilename(), self::SKIP_DIRS, true)),
        ));
        foreach ($iterator as $file) {
            if (!in_array(strtolower($file->getExtension()), ['md', 'txt', 'rst', 'adoc'], true)) {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if ($relative === 'ROADMAP.md' || preg_match(self::NAME, $file->getFilename()) !== 1) {
                continue;
            }
            $found[] = $relative;
        }
        sort($found);
        self::assertSame([], $found, 'Put plans and backlogs into ROADMAP.md; finished ones into docs/archive/.');
    }
}
