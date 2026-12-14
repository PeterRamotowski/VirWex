<?php

namespace App\Infrastructure\Scanner\Strategy;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScanStrategyInterface;
use Symfony\Component\Filesystem\Filesystem;

class ArchiveStrategy implements ScanStrategyInterface
{
    private string $tempDir;
    private Filesystem $filesystem;

    public function __construct()
    {
        $this->tempDir = sys_get_temp_dir() . '/malware_scan_' . uniqid();
        $this->filesystem = new Filesystem();
    }

    public function execute(array $scanners, array $targets, array $options = []): array
    {
        $results = [];
        $maxExtractedSize = $options['max_extracted_size'] ?? 100 * 1024 * 1024; // 100MB

        foreach ($targets as $target) {
            if (!$this->supportsTarget($target)) {
                continue;
            }

            try {
                $extractedPath = $this->extractArchive($target, $maxExtractedSize);

                if ($extractedPath === null) {
                    $results[$target] = [
                        ScanResult::create(
                            'Archive Strategy',
                            $target,
                            false,
                            [],
                            0.0,
                            ['error' => 'Failed to extract archive or archive too large']
                        )
                    ];
                    continue;
                }

                $multipleFilesStrategy = new MultipleFilesStrategy();
                $extractedResults = $multipleFilesStrategy->execute($scanners, [$extractedPath], $options);

                $results[$target] = $this->flattenResults($extractedResults);

                $this->filesystem->remove($extractedPath);
            } catch (\Exception $e) {
                $results[$target] = [
                    ScanResult::create(
                        'Archive Strategy',
                        $target,
                        false,
                        [],
                        0.0,
                        ['error' => $e->getMessage()]
                    )
                ];
            }
        }

        return $results;
    }

    public function getName(): string
    {
        return 'Archive Strategy';
    }

    public function supportsTarget(string $target): bool
    {
        if (!is_file($target) || !is_readable($target)) {
            return false;
        }

        $extension = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        return in_array($extension, ['zip', 'tar', 'gz'], true);
    }

    private function extractArchive(string $archivePath, int $maxSize): ?string
    {
        $extension = strtolower(pathinfo($archivePath, PATHINFO_EXTENSION));
        $extractPath = $this->tempDir . '/' . basename($archivePath, '.' . $extension);

        $this->filesystem->mkdir($extractPath);

        switch ($extension) {
            case 'zip':
                return $this->extractZip($archivePath, $extractPath, $maxSize);
            case 'tar':
            case 'gz':
                return $this->extractTar($archivePath, $extractPath, $maxSize);
            default:
                return null;
        }
    }

    private function extractZip(string $zipPath, string $extractPath, int $maxSize): ?string
    {
        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== true) {
            return null;
        }

        // Check for zip bombs, Zip-Slip path traversal, and symlinks
        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false || !$this->isSafeArchiveEntryPath($stat['name'])) {
                $zip->close();
                return null;
            }

            // Reject Unix symlinks inside ZIP archives
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr)) {
                if ($opsys === \ZipArchive::OPSYS_UNIX && (($attr >> 16) & 0xF000) === 0xA000) {
                    $zip->close();
                    return null;
                }
            }

            $totalUncompressed += $stat['size'];

            if ($totalUncompressed > $maxSize) {
                $zip->close();
                return null;
            }
        }

        $zip->extractTo($extractPath);
        $zip->close();

        return $extractPath;
    }

    private function extractTar(string $tarPath, string $extractPath, int $maxSize): ?string
    {
        try {
            $phar = new \PharData($tarPath);

            // Check for tar bombs, path traversal, and symlinks
            $totalUncompressed = 0;
            $pharPrefix = 'phar://' . str_replace('\\', '/', realpath($tarPath) ?: $tarPath) . '/';

            /** @var \PharFileInfo $file */
            foreach (new \RecursiveIteratorIterator($phar) as $file) {
                $entryPath = str_replace('\\', '/', $file->getPathname());
                if (str_starts_with($entryPath, $pharPrefix)) {
                    $entryPath = substr($entryPath, strlen($pharPrefix));
                }

                if (!$this->isSafeArchiveEntryPath($entryPath) || $file->isLink()) {
                    return null;
                }

                $totalUncompressed += $file->getSize();
                if ($totalUncompressed > $maxSize) {
                    return null;
                }
            }

            $phar->extractTo($extractPath);
            return $extractPath;
        } catch (\Exception $e) {
            return null;
        }
    }

    private function isSafeArchiveEntryPath(string $entryName): bool
    {
        if ($entryName === '' || str_contains($entryName, "\0")) {
            return false;
        }

        $normalized = str_replace('\\', '/', $entryName);

        // Reject absolute paths or Windows drive prefixes
        if (str_starts_with($normalized, '/') || preg_match('/^[a-zA-Z]:/', $normalized) === 1) {
            return false;
        }

        foreach (explode('/', $normalized) as $segment) {
            if ($segment === '..') {
                return false;
            }
        }

        return true;
    }

    private function flattenResults(array $results): array
    {
        $flattened = [];

        foreach ($results as $directory => $fileResults) {
            foreach ($fileResults as $file => $scanResults) {
                foreach ($scanResults as $scanResult) {
                    $flattened[] = $scanResult;
                }
            }
        }

        return $flattened;
    }

    public function __destruct()
    {
        if ($this->filesystem->exists($this->tempDir)) {
            $this->filesystem->remove($this->tempDir);
        }
    }
}
