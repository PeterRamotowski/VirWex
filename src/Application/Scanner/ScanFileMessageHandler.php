<?php

namespace App\Application\Scanner;

use App\Infrastructure\Scanner\ScanStatusRepository;
use App\Infrastructure\Scanner\ScannerContext;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class ScanFileMessageHandler
{
    public function __construct(
        private ScannerContext $scannerContext,
        private ScanStatusRepository $scanStatusRepository,
        private LoggerInterface $logger
    ) {}

    public function __invoke(ScanFileMessage $message): void
    {
        $scanId = $message->getScanId();
        $filePath = $message->getFilePath();
        $scannerType = $message->getScannerType();
        
        try {
            $this->scanStatusRepository->updateScannerStatus($scanId, $scannerType, 'processing', [
                'started_at' => time(),
            ]);

            if (!file_exists($filePath) || !is_readable($filePath)) {
                throw new \RuntimeException('File is not accessible for scanning: ' . $filePath);
            }

            $results = $this->scannerContext->scanTarget(
                $filePath,
                [$scannerType],
                $message->getOptions()
            );

            $responseData = [];
            foreach ($results as $target => $scanResults) {
                $responseData[$target] = [];
                foreach ($scanResults as $scanResult) {
                    $resultArray = $scanResult->toArray();
                    $resultArray = $this->sanitizeUtf8($resultArray);
                    $responseData[$target][] = $resultArray;
                }
            }

            $this->scanStatusRepository->updateScannerStatus($scanId, $scannerType, 'completed', [
                'completed_at' => time(),
                'results' => $responseData,
            ]);

            $this->checkAndFinalizeScan(
                $scanId,
                $message->getTotalScanners(),
                $message->getOriginalFilename(),
                $filePath,
                $message->getOptions()
            );

        } catch (\Exception $e) {
            $this->logger->error('Async scan with scanner failed', [
                'scan_id' => $scanId,
                'scanner_type' => $scannerType,
                'file_path' => $filePath,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->scanStatusRepository->updateScannerStatus($scanId, $scannerType, 'failed', [
                'failed_at' => time(),
                'error' => $e->getMessage(),
            ]);

            $this->checkAndFinalizeScan(
                $scanId,
                $message->getTotalScanners(),
                $message->getOriginalFilename(),
                $filePath,
                $message->getOptions()
            );

            throw $e;
        }
    }

    private function checkAndFinalizeScan(
        string $scanId,
        int $totalScanners,
        string $originalFilename,
        string $filePath,
        array $options = []
    ): void {
        $scannerStatuses = $this->scanStatusRepository->getAllScannerStatuses($scanId);
        
        $completedCount = 0;
        $failedCount = 0;
        $processingCount = 0;

        foreach ($scannerStatuses as $scannerStatus) {
            if ($scannerStatus['status'] === 'completed') {
                $completedCount++;
            } elseif ($scannerStatus['status'] === 'failed') {
                $failedCount++;
            } elseif ($scannerStatus['status'] === 'processing') {
                $processingCount++;
            }
        }

        $finishedCount = $completedCount + $failedCount;

        if ($finishedCount < $totalScanners) {
            return; // Not all scanners have finished yet
        }

        $aggregatedResults = [];
        foreach ($scannerStatuses as $scannerStatus) {
            if (isset($scannerStatus['results'])) {
                $aggregatedResults = array_merge_recursive($aggregatedResults, $scannerStatus['results']);
            }
        }

        $overallStatus = $completedCount > 0 ? 'completed' : 'failed';

        $sha256 = is_string($options['sha256'] ?? null) ? $options['sha256'] : null;
        $scannerTypes = is_array($options['scanner_types'] ?? null) ? $options['scanner_types'] : [];

        $this->scanStatusRepository->updateOverallScanStatus($scanId, $overallStatus, [
            'completed_at' => time(),
            'results' => $aggregatedResults,
            'original_filename' => $originalFilename,
            'sha256' => $sha256,
            'scanners_completed' => $completedCount,
            'scanners_failed' => $failedCount,
            'scanners_total' => $totalScanners,
        ]);

        if ($overallStatus === 'completed' && $sha256 !== null && !empty($scannerTypes)) {
            $this->scanStatusRepository->cacheScanByHash(
                $sha256,
                $scannerTypes,
                $aggregatedResults,
                $completedCount,
                $failedCount
            );
        }

        if (file_exists($filePath) && strpos($filePath, '/var/temp/') !== false) {
            @unlink($filePath);
            $this->logger->debug('Cleaned up temp file after all scanners finished', ['file_path' => $filePath]);
        }
    }

    /**
     * Recursively sanitize UTF-8 encoding in arrays and strings
     */
    private function sanitizeUtf8($data)
    {
        if (is_array($data)) {
            $sanitized = [];
            foreach ($data as $key => $value) {
                $sanitizedKey = $this->sanitizeUtf8String($key);
                $sanitized[$sanitizedKey] = $this->sanitizeUtf8($value);
            }
            return $sanitized;
        } elseif (is_string($data)) {
            return $this->sanitizeUtf8String($data);
        } else {
            return $data;
        }
    }

    /**
     * Sanitize a string to valid UTF-8
     */
    private function sanitizeUtf8String(string $string): string
    {
        // Remove invalid UTF-8 characters
        $string = mb_convert_encoding($string, 'UTF-8', 'UTF-8');
        
        // Replace any remaining problematic characters
        $string = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $string);
        
        if (!mb_check_encoding($string, 'UTF-8')) {
            $string = iconv('UTF-8', 'UTF-8//IGNORE', $string);
        }
        
        return $string;
    }
}
