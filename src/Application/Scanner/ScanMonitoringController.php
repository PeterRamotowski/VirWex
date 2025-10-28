<?php

namespace App\Application\Scanner;

use App\Infrastructure\Scanner\ScanStatusRepository;
use App\Infrastructure\Scanner\ScannerContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

class ScanMonitoringController extends AbstractController
{
    public function __construct(
        private ScannerContext $scannerContext,
        private ScanStatusRepository $scanStatusRepository
    ) {}

    #[Route('/scanner/status/{scanId}', name: 'scanner_scan_status', methods: ['GET'])]
    public function scanStatus(string $scanId): JsonResponse
    {
        try {
            $status = $this->scanStatusRepository->getScanStatus($scanId);

            if ($status === null) {
                return new JsonResponse([
                    'error' => 'Scan not found',
                    'scan_id' => $scanId,
                ], 404);
            }

            if (isset($status['status']) && in_array($status['status'], ['queued', 'processing'])) {
                $scannerStatuses = $this->scanStatusRepository->getIndividualScannerStatuses($scanId);
                $status['scanner_details'] = $scannerStatuses;
            }

            return new JsonResponse($status);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 500);
        }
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
}
