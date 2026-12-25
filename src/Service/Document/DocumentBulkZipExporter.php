<?php

declare(strict_types=1);

namespace App\Service\Document;

use App\Entity\Document;
use App\Entity\TenantBranding;
use App\Service\PolicyWizard\Export\PolicyPdfExporter;
use App\Service\Upload\ProtectedUploads;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Packs documents into one ZIP: wizard-generated documents are rendered as PDF
 * on the fly, legacy uploads are added as stored. A document that cannot be
 * rendered is skipped (never aborts the whole ZIP) but reported, so the caller
 * can tell the user the export is incomplete.
 */
final readonly class DocumentBulkZipExporter
{
    public function __construct(
        private PolicyPdfExporter $pdfExporter,
        #[Autowire('%kernel.project_dir%')]
        private string $projectDir,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @param iterable<Document> $documents already tenant-scoped by the caller
     *
     * @return array{path: string, packed: int, failed: list<string>}|null null when the ZIP cannot be created
     */
    public function build(iterable $documents, ?TenantBranding $branding): ?array
    {
        $tmpZip = tempnam(sys_get_temp_dir(), 'doc_bulk_export_') . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        $packed = 0;
        $failed = [];
        foreach ($documents as $doc) {
            $safeName = preg_replace('/[^\w\.\-]+/', '_', (string) ($doc->getOriginalFilename() ?: 'document-' . $doc->getId()));

            if ($doc->getGeneratedFromTemplate() !== null
                || str_starts_with((string) $doc->getFilePath(), 'virtual:')) {
                // Wizard-generated → render PDF on the fly.
                try {
                    $zip->addFromString($safeName . '.pdf', $this->pdfExporter->exportDocument($doc, $branding));
                    $packed++;
                } catch (\Throwable $e) {
                    $failed[] = $safeName;
                    $this->logger?->warning('Bulk export: PDF render failed for document {id}: {msg}', ['id' => $doc->getId(), 'msg' => $e->getMessage()]);
                }
                continue;
            }

            // Legacy uploaded file.
            $path = (new ProtectedUploads($this->projectDir))->resolve($doc->getFilePath());
            if ($path !== null) {
                $zip->addFile($path, $safeName);
                $packed++;
            }
        }
        $zip->close();

        return ['path' => $tmpZip, 'packed' => $packed, 'failed' => $failed];
    }
}
