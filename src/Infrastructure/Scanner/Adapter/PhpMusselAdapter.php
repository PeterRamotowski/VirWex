<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;
use phpMussel\Core\Loader as phpMusselLoader;
use phpMussel\Core\Scanner as phpMusselScanner;

class PhpMusselAdapter implements ScannerAdapterInterface
{
    private static ?phpMusselLoader $sharedLoader = null;
    private static ?phpMusselScanner $sharedScanner = null;
    private static bool $sharedAttempted = false;

    private ?phpMusselLoader $loader = null;
    private ?phpMusselScanner $scanner = null;
    private bool $initialized = false;

    public function __construct()
    {
        if (self::$sharedAttempted) {
            $this->loader = self::$sharedLoader;
            $this->scanner = self::$sharedScanner;
            $this->initialized = ($this->loader !== null && $this->scanner !== null);
            return;
        }

        self::$sharedAttempted = true;
        $previousHandler = $this->getCurrentErrorHandler();

        try {
            if (!class_exists(phpMusselLoader::class)) {
                $this->initialized = false;
                return;
            }

            $projectRoot = dirname(__DIR__, 4);
            $configPath = $projectRoot . '/phpmussel.yml';
            $cachePath = $projectRoot . '/phpmussel-cache';
            $quarantinePath = $projectRoot . '/phpmussel-quarantine';
            $signaturesPath = $projectRoot . '/phpmussel-signatures';
            $vendorPath = $projectRoot . '/vendor';

            $this->loader = new phpMusselLoader(
                $configPath,
                $cachePath,
                $quarantinePath,
                $signaturesPath,
                $vendorPath
            );

            $this->loader->InstanceCache = [];

            $this->configureSignatures($signaturesPath);

            try {
                $this->scanner = new phpMusselScanner($this->loader);
                $this->scanner->CalledFrom = 'API';
                $this->initialized = true;
                self::$sharedLoader = $this->loader;
                self::$sharedScanner = $this->scanner;
            } catch (\Throwable $scannerError) {
                $this->initialized = false;
                $this->loader = null;
                $this->scanner = null;
            }
        } catch (\Throwable $e) {
            // Silently fail if phpMussel can't be initialized
            $this->loader = null;
            $this->scanner = null;
            $this->initialized = false;
        } finally {
            $this->restoreErrorHandlerIfChanged($previousHandler);
        }
    }

    public function scan(string $filePath): ScanResult
    {
        $startTime = microtime(true);

        if (!$this->isAvailable()) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'phpMussel not available or not initialized']
            );
        }

        try {
            if (!is_file($filePath)) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'File not found: ' . $filePath]
                );
            }

            if (!is_readable($filePath)) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'File not readable: ' . $filePath]
                );
            }

            $fileName = basename($filePath);
            $loader = $this->loader;
            $scanner = $this->scanner;

            if (!$loader instanceof phpMusselLoader || !$scanner instanceof phpMusselScanner) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'phpMussel scanner not available after initialization check']
                );
            }

            $loader->ScanResultsText = [];
            $loader->Errors = [];

            $previousHandler = $this->getCurrentErrorHandler();
            try {
                $scanResult = $scanner->scan([$fileName => $filePath], 1);
            } catch (\Throwable $scanError) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'phpMussel internal error: ' . $scanError->getMessage()]
                );
            } finally {
                $this->restoreErrorHandlerIfChanged($previousHandler);
            }

            $executionTime = microtime(true) - $startTime;

            $metadata = [];

            if (!is_array($scanResult)) {
                $metadata['raw_output'] = $scanResult;
                $scanResult = [];
            }

            $codes = [];
            foreach ($scanResult as $reference => $code) {
                $codes[$reference] = (int)$code;
            }

            $threats = $this->parsePhpMusselResult($codes);
            $isInfected = !empty($threats);

            $metadata['phpmussel_codes'] = $codes;
            $metadata['phpmussel_messages'] = $loader->ScanResultsText;
            if (!empty($loader->Errors)) {
                $metadata['phpmussel_internal_errors'] = $loader->Errors;
            }

            $scanErrors = $this->collectScanErrors($codes);
            if (!empty($scanErrors)) {
                $metadata['scan_errors'] = $scanErrors;
            }

            return ScanResult::create(
                $this->getName(),
                $filePath,
                $isInfected,
                $threats,
                $executionTime,
                $metadata
            );
        } catch (\Throwable $e) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'Exception: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine()]
            );
        }
    }

    public function getName(): string
    {
        return 'phpMussel';
    }

    public function isAvailable(): bool
    {
        return $this->initialized && $this->loader !== null && $this->scanner !== null;
    }

    public function getVersion(): string
    {
        if (!$this->initialized) {
            return 'Unavailable (initialization failed - may need signatures or configuration)';
        }

        $version = 'Unknown';
        if ($this->loader instanceof phpMusselLoader && $this->loader->ScriptVersion !== '') {
            $version = $this->loader->ScriptVersion;
        }

        return $version;
    }

    private function configureSignatures(string $signaturesPath): void
    {
        if (!$this->loader instanceof phpMusselLoader) {
            return;
        }

        if (!isset($this->loader->Configuration['signatures']) || !is_array($this->loader->Configuration['signatures'])) {
            $this->loader->Configuration['signatures'] = [];
        }

        $signatures = &$this->loader->Configuration['signatures'];

        // Auto-discover and activate signature files
        $signatureList = $this->discoverSignatureFiles($signaturesPath);
        if ($signatureList !== '') {
            $signatures['active'] = $signatureList;
        }
    }

    private function discoverSignatureFiles(string $signaturesPath): string
    {
        if (!is_dir($signaturesPath)) {
            return '';
        }

        $allowedExtensions = [
            'db',
            'dat',
            'csv',
            'cedb',
            'fdb',
            'hdb',
            'htdb',
            'mdb',
            'ndb',
            'udb',
            'medb',
            'sdb',
            'ldb'
        ];
        $files = [];

        try {
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(
                    $signaturesPath,
                    \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::FOLLOW_SYMLINKS
                ),
                \RecursiveIteratorIterator::SELF_FIRST
            );

            $baseLength = strlen($signaturesPath) + 1;

            foreach ($iterator as $fileInfo) {
                if (!$fileInfo->isFile()) {
                    continue;
                }

                $pathName = $fileInfo->getPathname();
                if (strpos($pathName, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) !== false) {
                    continue;
                }

                $extension = strtolower($fileInfo->getExtension());
                if (!in_array($extension, $allowedExtensions, true)) {
                    continue;
                }

                $relativePath = substr($pathName, $baseLength);
                if ($relativePath === '') {
                    continue;
                }

                $relativePath = str_replace('\\', '/', $relativePath);
                $files[] = $relativePath;
            }
        } catch (\Throwable $e) {
            return '';
        }

        if (empty($files)) {
            return '';
        }

        sort($files);

        return implode(',', array_unique($files));
    }

    private function collectScanErrors(array $codes): array
    {
        if (!$this->loader instanceof \phpMussel\Core\Loader) {
            return [];
        }

        $errors = [];

        foreach ($codes as $reference => $code) {
            if ($code >= 0) {
                continue;
            }

            $message = $this->loader->ScanResultsText[$reference] ?? '';
            $errors[] = [
                'reference' => $reference,
                'code' => $code,
                'message' => $message !== '' ? $message : 'phpMussel reported an error for this entry.'
            ];
        }

        return $errors;
    }

    private function parsePhpMusselResult($result): array
    {
        $threats = [];

        if (!$this->loader instanceof phpMusselLoader) {
            return $threats;
        }

        if (empty($result)) {
            return $threats;
        }

        if (is_array($result)) {
            foreach ($result as $reference => $code) {
                if ((int)$code !== 2) {
                    continue;
                }

                $message = $this->loader->ScanResultsText[$reference] ?? '';
                $detections = $this->extractDetectionsFromMessage($message);

                if (empty($detections)) {
                    $detections = [$message !== '' ? $message : 'phpMussel flagged this file'];
                }

                foreach ($detections as $detection) {
                    $threats[] = $detection;
                }
            }

            return $threats;
        }

        if (is_string($result)) {
            $detections = $this->extractDetectionsFromMessage($result);
            if (empty($detections)) {
                $detections = [trim($result)];
            }

            foreach ($detections as $detection) {
                if ($detection === '') {
                    continue;
                }
                $threats[] = $detection;
            }
        }

        return $threats;
    }

    private function extractDetectionsFromMessage(string $message): array
    {
        $message = trim($message);

        if ($message === '') {
            return [];
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $message);
        $parts = [];

        if (preg_match_all('/Detected\s+([^!]+)!/i', $normalized, $matches) > 0) {
            $parts = $this->filterDetections($matches[1]);
        }

        if (!empty($parts)) {
            return $parts;
        }

        $split = preg_split('/[\n]+|\s\|\s|\s{2,}/', $normalized);
        return $this->filterDetections($split);
    }

    private function filterDetections(array $items): array
    {
        $parts = [];

        foreach ($items as $item) {
            $item = $this->cleanDetectionString(trim($item));
            if ($item === '' || stripos($item, 'No problems found') !== false) {
                continue;
            }
            $parts[] = $item;
        }

        return array_values(array_unique($parts));
    }

    private function cleanDetectionString(string $detection): string
    {
        // Remove filename in brackets
        return preg_replace('/\s*\([^)]+\)\s*$/', '', $detection);
    }

    /**
     * @return callable|null
     */
    private function getCurrentErrorHandler(): ?callable
    {
        $handler = set_error_handler(static fn (): bool => false);
        restore_error_handler();

        return $handler;
    }

    private function restoreErrorHandlerIfChanged(?callable $previousHandler): void
    {
        for ($i = 0; $i < 10; $i++) {
            $current = $this->getCurrentErrorHandler();
            if ($current === $previousHandler) {
                break;
            }
            restore_error_handler();
        }
    }
}
