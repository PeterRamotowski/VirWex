<?php

namespace App\Application\Scanner;

use App\Infrastructure\Scanner\ScanStatusRepository;
use App\Infrastructure\Scanner\ScannerContext;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

class ScanMonitoringController extends AbstractController
{
    public function __construct(
        private ScannerContext $scannerContext,
        private ScanStatusRepository $scanStatusRepository,
        private ScanReportExporter $reportExporter,
        private LoggerInterface $logger,
        #[Autowire('%kernel.debug%')]
        private bool $debug = false
    ) {}

    #[Route('/scanner/status/{scanId}', name: 'scanner_scan_status', methods: ['GET'])]
    public function scanStatus(string $scanId): JsonResponse
    {
        try {
            $status = $this->buildStatusPayload($scanId);

            if ($status === null) {
                return new JsonResponse([
                    'error' => 'Scan not found',
                    'scan_id' => $scanId,
                ], 404);
            }

            return new JsonResponse($status);
        } catch (\Exception $e) {
            $this->logger->error('Failed to fetch scan status', [
                'scan_id' => $scanId,
                'exception' => $e->getMessage(),
            ]);

            return new JsonResponse([
                'error' => $this->debug ? $e->getMessage() : 'Unable to retrieve scan status.',
            ], 500);
        }
    }

    #[Route('/scanner/status/{scanId}/stream', name: 'scanner_scan_stream', methods: ['GET'])]
    public function streamScanStatus(string $scanId): StreamedResponse
    {
        $response = new StreamedResponse(function () use ($scanId): void {
            $startedAt = time();
            $maxDurationSeconds = 120;
            $lastHash = null;

            while (true) {
                if (connection_aborted() !== 0) {
                    break;
                }

                $status = $this->buildStatusPayload($scanId);
                if ($status === null) {
                    echo "event: error\n";
                    echo 'data: ' . json_encode(['error' => 'Scan not found', 'scan_id' => $scanId]) . "\n\n";
                    $this->flushStream();
                    break;
                }

                $encoded = json_encode($status);
                $currentHash = md5((string) $encoded);

                if ($currentHash !== $lastHash) {
                    echo "event: status\n";
                    echo "data: {$encoded}\n\n";
                    $this->flushStream();
                    $lastHash = $currentHash;
                }

                if (in_array($status['status'] ?? '', ['completed', 'failed'], true)) {
                    break;
                }

                if ((time() - $startedAt) >= $maxDurationSeconds) {
                    echo "event: timeout\n";
                    echo 'data: ' . json_encode(['scan_id' => $scanId]) . "\n\n";
                    $this->flushStream();
                    break;
                }

                usleep(500000); // 500ms
            }
        });

        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('Connection', 'keep-alive');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    #[Route(
        '/scanner/status/{scanId}/export/{format}',
        name: 'scanner_scan_export',
        requirements: ['format' => 'json|sarif'],
        methods: ['GET']
    )]
    public function exportScanReport(string $scanId, string $format): Response
    {
        $status = $this->scanStatusRepository->getScanStatus($scanId);

        if ($status === null) {
            return new JsonResponse([
                'error' => 'Scan not found',
                'scan_id' => $scanId,
            ], 404);
        }

        if (($status['status'] ?? '') !== 'completed') {
            return new JsonResponse([
                'error' => 'Report export is only available for completed scans.',
                'status' => $status['status'] ?? 'unknown',
            ], 409);
        }

        $safeScanId = preg_replace('/[^a-zA-Z0-9._-]/', '_', $scanId);

        if ($format === 'sarif') {
            $content = $this->reportExporter->toSarif($status);
            $contentType = 'application/sarif+json';
            $extension = 'sarif.json';
        } else {
            $content = $this->reportExporter->toJson($status);
            $contentType = 'application/json';
            $extension = 'json';
        }

        return new Response($content, 200, [
            'Content-Type' => $contentType,
            'Content-Disposition' => sprintf('attachment; filename="virwex-report-%s.%s"', $safeScanId, $extension),
        ]);
    }

    #[Route('/scanner/status', name: 'scanner_status', methods: ['GET'])]
    public function scannersStatus(): JsonResponse
    {
        $scanners = $this->scannerContext->getAvailableScanners();
        $status = [];

        foreach ($scanners as $scanner) {
            $status[] = [
                'name' => $scanner->getName(),
                'version' => $scanner->getVersion(),
                'available' => $scanner->isAvailable(),
            ];
        }

        return new JsonResponse(['scanners' => $status]);
    }

    private function buildStatusPayload(string $scanId): ?array
    {
        $status = $this->scanStatusRepository->getScanStatus($scanId);

        if ($status === null) {
            return null;
        }

        if (isset($status['status']) && in_array($status['status'], ['queued', 'processing'], true)) {
            $status['scanner_details'] = $this->scanStatusRepository->getIndividualScannerStatuses($scanId);
        }

        return $status;
    }

    private function flushStream(): void
    {
        if (ob_get_level() > 0) {
            @ob_flush();
        }
        flush();
    }
}
