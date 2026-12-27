<?php

declare(strict_types=1);

namespace App\Tests\Service\Certificate;

use App\Service\Certificate\PdfTextExtractor;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * #1654: tesseract reads no PDF, so the scan fallback never worked. The pages are rendered to images first.
 * Stand-in programs (shell scripts) take the place of the three binaries; no tool is needed on the host.
 */
final class PdfTextExtractorScanTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/pte-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
    }

    private function script(string $name, string $body): string
    {
        $path = $this->dir . '/' . $name;
        file_put_contents($path, "#!/bin/sh\n" . $body . "\n");
        chmod($path, 0700);

        return $path;
    }

    #[Test]
    public function aScannedPdfIsRenderedToImagesAndRead(): void
    {
        $pdf = $this->dir . '/scan.pdf';
        file_put_contents($pdf, "%PDF-1.4\nscan");
        $extractor = new PdfTextExtractor(
            $this->script('pdftotext', 'exit 0'),
            // fails like the real tool on a PDF, reads an image
            $this->script('tesseract', 'case "$1" in *.pdf) echo "Pdf reading is not supported" >&2; exit 1;; *.png) echo "Zertifikat ISO 27001";; esac'),
            30,
            $this->script('pdftoppm', 'for last; do :; done; : > "${last}-1.png"'),
        );

        self::assertStringContainsString('Zertifikat ISO 27001', $extractor->extractText($pdf));
    }
}
