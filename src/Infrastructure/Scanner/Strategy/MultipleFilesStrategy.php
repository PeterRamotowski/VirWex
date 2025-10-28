<?php

namespace App\Infrastructure\Scanner\Strategy;

use App\Infrastructure\Scanner\ScannerAdapterInterface;
use App\Infrastructure\Scanner\ScanStrategyInterface;
use Symfony\Component\Finder\Finder;

class MultipleFilesStrategy implements ScanStrategyInterface
{
    public function execute(array $scanners, array $targets, array $options = []): array
    {
        $results = [];
        $maxFiles = $options['max_files'] ?? 1000;
        $extensions = $options['extensions'] ?? ['php', 'js', 'html', 'htm', 'phtml'];

        foreach ($targets as $target) {
            if (!$this->supportsTarget($target)) {
                continue;
            }

            $files = $this->findFiles($target, $extensions, $maxFiles);
            $directoryResults = [];

            foreach ($files as $file) {
                $fileResults = [];

                /** @var ScannerAdapterInterface $scanner */
                foreach ($scanners as $scanner) {
                    if (!$scanner->isAvailable()) {
                        continue;
                    }

                    $result = $scanner->scan($file->getRealPath());
                    $fileResults[] = $result;
                }

                $directoryResults[$file->getRealPath()] = $fileResults;
            }

            $results[$target] = $directoryResults;
        }

        return $results;
    }

    public function getName(): string
    {
        return 'Multiple Files Strategy';
    }

    public function supportsTarget(string $target): bool
    {
        return is_dir($target) && is_readable($target);
    }

    private function findFiles(string $directory, array $extensions, int $maxFiles): \Iterator
    {
        $finder = new Finder();
        $finder->files()
            ->in($directory)
            ->name('/\.(' . implode('|', $extensions) . ')$/i')
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        // Limit number of files to prevent memory issues
        $count = 0;
        foreach ($finder as $file) {
            if ($count >= $maxFiles) {
                break;
            }
            yield $file;
            $count++;
        }
    }
}
