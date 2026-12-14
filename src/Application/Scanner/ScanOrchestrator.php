<?php

namespace App\Application\Scanner;

use App\Application\Scanner\ScanFileMessage;
use App\Infrastructure\Scanner\ScanStatusRepository;
use App\Infrastructure\Scanner\ScannerContext;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class ScanOrchestrator
{
    public function __construct(
        private ScannerContext $scannerContext,
        private MessageBusInterface $messageBus,
        private ScanStatusRepository $scanStatusRepository,
        private UrlGeneratorInterface $urlGenerator
    ) {}

    /**
     * Execute an asynchronous scan
     */
    public function executeAsyncScan(
        string $tempFilePath,
        string $originalFilename,
        array $selectedScanners,
        array $availableScannerTypes
    ): array {
        $scanId = uniqid('scan_', true);
        $scannersToUse = !empty($selectedScanners) ? $selectedScanners : $availableScannerTypes;
        $sha256 = is_file($tempFilePath) ? (hash_file('sha256', $tempFilePath) ?: null) : null;

        if ($sha256 !== null) {
            $cached = $this->scanStatusRepository->getCachedScanByHash($sha256, $scannersToUse);
            if ($cached !== null) {
                $this->scanStatusRepository->updateOverallScanStatus($scanId, 'completed', [
                    'completed_at' => time(),
                    'results' => $cached['results'],
                    'original_filename' => $originalFilename,
                    'sha256' => $sha256,
                    'cached' => true,
                    'scanners_completed' => $cached['scanners_completed'],
                    'scanners_failed' => $cached['scanners_failed'],
                    'scanners_total' => count($scannersToUse),
                ]);

                if (str_contains($tempFilePath, '/var/temp/') && file_exists($tempFilePath)) {
                    @unlink($tempFilePath);
                }

                return [
                    'success' => true,
                    'scan_id' => $scanId,
                    'status' => 'completed',
                    'cached' => true,
                    'sha256' => $sha256,
                    'results' => $cached['results'],
                    'original_filename' => $originalFilename,
                    'scanners_count' => count($scannersToUse),
                    'message' => 'Returned cached scan results for identical file (SHA-256 match)',
                    'status_url' => $this->urlGenerator->generate('scanner_scan_status', ['scanId' => $scanId]),
                ];
            }
        }

        $this->scanStatusRepository->initializeScanStatus($scanId, $originalFilename, count($scannersToUse), $sha256);

        $messageOptions = [
            'sha256' => $sha256,
            'scanner_types' => $scannersToUse,
        ];

        foreach ($scannersToUse as $scannerType) {
            $message = new ScanFileMessage(
                $scanId,
                $tempFilePath,
                $originalFilename,
                $scannerType,
                count($scannersToUse),
                $messageOptions
            );
            $this->messageBus->dispatch($message);
        }

        return [
            'success' => true,
            'scan_id' => $scanId,
            'status' => 'queued',
            'cached' => false,
            'sha256' => $sha256,
            'scanners_count' => count($scannersToUse),
            'message' => 'Scan has been queued with ' . count($scannersToUse) . ' scanner(s)',
            'status_url' => $this->urlGenerator->generate('scanner_scan_status', ['scanId' => $scanId]),
        ];
    }

    /**
     * Execute a synchronous scan
     */
    public function executeSyncScan(
        string $tempFilePath,
        array $selectedScanners,
        string $originalFilename
    ): array {
        $scannersToUse = !empty($selectedScanners) ? $selectedScanners : $this->getAvailableScannerTypes();
        $sha256 = is_file($tempFilePath) ? (hash_file('sha256', $tempFilePath) ?: null) : null;

        if ($sha256 !== null) {
            $cached = $this->scanStatusRepository->getCachedScanByHash($sha256, $scannersToUse);
            if ($cached !== null) {
                return [
                    'success' => true,
                    'cached' => true,
                    'sha256' => $sha256,
                    'results' => $cached['results'],
                    'original_filename' => $originalFilename,
                ];
            }
        }

        $results = $this->scannerContext->scanTarget($tempFilePath, $selectedScanners);

        $responseData = $this->formatScanResults($results);

        if ($sha256 !== null) {
            $this->scanStatusRepository->cacheScanByHash(
                $sha256,
                $scannersToUse,
                $responseData,
                count($scannersToUse),
                0
            );
        }

        return [
            'success' => true,
            'cached' => false,
            'sha256' => $sha256,
            'results' => $responseData,
            'original_filename' => $originalFilename,
        ];
    }

    /**
     * Format scan results for JSON response
     */
    private function formatScanResults(array $results): array
    {
        $responseData = [];
        
        foreach ($results as $target => $scanResults) {
            $responseData[$target] = [];
            foreach ($scanResults as $scanResult) {
                $responseData[$target][] = $scanResult->toArray();
            }
        }

        return $responseData;
    }

    /**
     * Get available scanner types
     */
    public function getAvailableScannerTypes(): array
    {
        return array_keys($this->scannerContext->getAvailableScanners());
    }

    /**
     * Get scanner choices for form
     */
    public function getScannerChoices(): array
    {
        $availableScanners = $this->scannerContext->getAvailableScanners();
        $scannerChoices = [];

        foreach ($availableScanners as $type => $scanner) {
            $scannerChoices[$scanner->getName()] = $type;
        }

        return $scannerChoices;
    }
}
