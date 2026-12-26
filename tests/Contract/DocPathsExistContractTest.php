<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * A file path in backticks in a live Markdown document must exist. Documents that describe the past
 * (`docs/archive`, ADRs, decisions, specs under `docs/superpowers`, the changelog) keep their old paths on
 * purpose and are not scanned. Paths that only exist at run time, inside another artefact or in another place
 * (project folder, taxonomy package) are listed below with the reason; the list does not grow without one.
 */
final class DocPathsExistContractTest extends TestCase
{
    private const SKIP_DIRS = ['vendor', 'node_modules', 'var', '.git', 'public', 'archive', 'sichtwechsel', 'superpowers', 'decisions', 'adr'];
    private const SKIP_FILES = ['CHANGELOG.md'];
    private const EXTENSIONS = 'php|twig|yaml|yml|md|js|json|css|py|sh|xlf|neon|dist|lock|txt|xml|sql';

    /** Created on the operator's machine, never in the repository. */
    private const RUNTIME_PATHS = ['config/active_modules.yaml', 'config/setup_complete.lock'];

    /** @var array<string, string> "file|path" => reason */
    private const KNOWN_ELSEWHERE = [
        '.claude/skills/isms-specialist/DORA_REGISTER_EXPORT.md|META-INF/reportPackage.json' => 'path inside the EBA report package',
        'config/dora_roi/SOURCE.md|fws/dora/4.0/mod/dora.json' => 'path inside the EBA taxonomy package',
        'docs/BSI.md|panel_verdicts/bsi-it-grundschutz_to_bsi-gspp_review_v1.json' => 'output folder of the review script, not committed',
        'docs/design_system/artifact/SOURCE.md|project/tokens.css' => 'path inside the design-system artefact',
        'docs/design_system/artifact/SOURCE.md|project/assets/styles/fairy-aurora.css' => 'path inside the design-system artefact',
        'tests/Instance/README.md|results/browser.json' => 'written by the instance run',
        'tests/PHPStan/Rule/Gate/MUTATIONS.md|normbewertung/welle11-sweep/7-mutationen.md' => 'file in the project folder, not in the repository',
        'docs/plans/policy-wizard/01-iso27001-input.md|templates/policies/iso27001/access_control.manifest.yaml' => 'example in a plan',
    ];

    #[Test]
    public function everyBacktickedFilePathInLiveDocumentsExists(): void
    {
        $root = dirname(__DIR__, 2);
        $dead = [];
        foreach ($this->markdownFiles($root) as $relative) {
            $lines = file($root . '/' . $relative, \FILE_IGNORE_NEW_LINES) ?: [];
            foreach ($lines as $i => $line) {
                if (preg_match_all('#`((?:[A-Za-z0-9_.\-]+/)+[A-Za-z0-9_.\-]+\.(?:' . self::EXTENSIONS . '))`#', $line, $m) < 1) {
                    continue;
                }
                foreach ($m[1] as $path) {
                    if ($this->exists($root, $relative, $path)
                        || isset(self::KNOWN_ELSEWHERE[$relative . '|' . $path])
                        || in_array($path, self::RUNTIME_PATHS, true)
                        || str_starts_with($path, 'var/')
                    ) {
                        continue;
                    }
                    $dead[] = sprintf('%s:%d  %s', $relative, $i + 1, $path);
                }
            }
        }
        self::assertSame([], $dead, "Dead file paths in documents. Correct them, or move the document to docs/archive:\n" . implode("\n", $dead));
    }

    private function exists(string $root, string $document, string $path): bool
    {
        foreach (['', dirname($document) . '/', 'templates/', 'scripts/quality/'] as $base) {
            if (file_exists($root . '/' . $base . $path)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function markdownFiles(string $root): array
    {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            static fn (\SplFileInfo $f): bool => !($f->isDir() && in_array($f->getFilename(), self::SKIP_DIRS, true)),
        ));
        $files = [];
        foreach ($iterator as $file) {
            if (strtolower($file->getExtension()) !== 'md' || in_array($file->getFilename(), self::SKIP_FILES, true)) {
                continue;
            }
            $files[] = substr($file->getPathname(), strlen($root) + 1);
        }
        sort($files);

        return $files;
    }
}
