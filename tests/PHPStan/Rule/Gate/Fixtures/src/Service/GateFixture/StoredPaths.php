<?php

declare(strict_types=1);

namespace App\Service\GateFixture;

use App\Entity\AuditFreeze;
use App\Entity\Tenant;
use App\Service\Upload\StoredFilePath;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Gate 94 fixture (T4: B3, B15–B20 of the counter-check). Every `expect:` line is a mutation the rule must report. */
final class StoredPaths
{
    public function __construct(
        private readonly StoredFilePath $storedFilePath,
        private readonly Filesystem $filesystem,
        private readonly string $uploadsDirectory = '/srv/public/uploads',
    ) {
    }

    /** @return list<mixed> */
    public function joins(Tenant $tenant, AuditFreeze $freeze, string $dir): array
    {
        return [
            $dir . '/' . $tenant->getLogoPath(), // expect: gate94.storedPath
            sprintf('%s/%s', $dir, $tenant->getLogoPath()), // expect: gate94.storedPath
            implode('/', [$dir, $freeze->getPdfPath()]), // expect: gate94.storedPath
            Path::join($dir, $freeze->getPdfPath()), // expect: gate94.storedPath
            "{$dir}/{$tenant->getLogoPath()}", // expect: gate94.storedPath
            $dir . // expect: gate94.storedPath
                $tenant->getLogoPath(),
            $dir . $tenant->{'getLogoPath'}(), // expect: gate94.storedPath
            $this->storedFilePath->publicUpload($tenant->getLogoPath(), StoredFilePath::TENANT_LOGOS),
            $dir . '/' . basename((string) $tenant->getLogoPath()), // expect: gate94.storedPath
            $tenant->getLogoPath() !== null,
        ];
    }

    public function alias(AuditFreeze $freeze, string $dir): string
    {
        $p = $freeze->getPdfPath();
        $q = $p;

        return $dir . '/' . $q; // expect: gate94.storedPath
    }

    public function rawFiles(Tenant $tenant, AuditFreeze $freeze): mixed
    {
        unlink((string) $tenant->getLogoPath()); // expect: gate94.storedPath
        $this->filesystem->remove((string) $tenant->getLogoPath()); // expect: gate94.storedPath
        new BinaryFileResponse((string) $freeze->getPdfPath()); // expect: gate94.storedPath

        return file_get_contents((string) $freeze->getPdfPath()); // expect: gate94.storedPath
    }

    public function reviewed(Tenant $tenant, string $dir): string
    {
        // @stored-path-ok: fixture of a reviewed join
        return $dir . $tenant->getLogoPath();
    }

    public function markerWithoutReason(Tenant $tenant, string $dir): string
    {
        // @stored-path-ok:
        return $dir . $tenant->getLogoPath(); // expect: gate94.storedPath
    }

    public function publicFolder(string $name): string
    {
        $fixed = __DIR__ . '/public/' . $this->uploadsDirectory;

        return $fixed . __DIR__ . '/public/' . $name; // expect: gate94.storedPath
    }

    public function ninthRound(Tenant $d, string $dir): void
    {
        $paths = [];
        $paths[] = $d->getLogoPath();
        unlink($paths[0]); // expect: gate94.storedPath
        file_get_contents(substr((string) $d->getLogoPath(), 0)); // expect: gate94.storedPath
        (new \ZipArchive())->open((string) $d->getLogoPath()); // expect: gate94.storedPath
        (new \finfo(FILEINFO_MIME_TYPE))->file((string) $d->getLogoPath()); // expect: gate94.storedPath
        finfo_file(new \finfo(), (string) $d->getLogoPath()); // expect: gate94.storedPath
        new \Imagick((string) $d->getLogoPath()); // expect: gate94.storedPath
        \PhpOffice\PhpSpreadsheet\IOFactory::load((string) $d->getLogoPath()); // expect: gate94.storedPath
        $p = call_user_func([$d, 'getLogoPath']);
        unlink($p); // expect: gate94.storedPath
        unlink($this->raw($d)); // expect: gate94.storedPath
        foreach ([$d->getLogoPath()] as $each) {
            unlink($each); // expect: gate94.storedPath
        }
        [$q] = [$d->getLogoPath()];
        unlink($q); // expect: gate94.storedPath
        [$a, $b] = [$dir, $d->getLogoPath()];
        list($c) = [$d->getLogoPath()];
        unlink($c); // expect: gate94.storedPath
        $name = basename((string) $d->getLogoPath());
        unlink('/var/uploads/' . $name); // expect: gate94.storedPath
        $size = strlen((string) $d->getLogoPath());
        unlink('/var/uploads/' . $size);
    }

    private function raw(Tenant $d): ?string
    {
        return $d->getLogoPath();
    }
}

trait StoredPathsTrait
{
    public function readLogo(Tenant $d): string|false
    {
        return file_get_contents((string) $d->getLogoPath()); // expect: gate94.storedPath
    }
}

final class StoredPathsTraitUser
{
    use StoredPathsTrait;
}
