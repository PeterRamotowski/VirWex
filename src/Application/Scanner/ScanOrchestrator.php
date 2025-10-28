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

        $this->scanStatusRepository->initializeScanStatus($scanId, $originalFilename, count($scannersToUse));

        foreach ($scannersToUse as $scannerType) {
            $message = new ScanFileMessage(
                $scanId,
                $tempFilePath,
                $originalFilename,
                $scannerType,
                count($scannersToUse),
                [],
                'file'
            );
            $this->messageBus->dispatch($message);
        }

        return [
            'success' => true,
            'scan_id' => $scanId,
            'status' => 'queued',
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
        $results = $this->scannerContext->scanTarget($tempFilePath, $selectedScanners);

        $responseData = $this->formatScanResults($results);

        return [
            'success' => true,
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
