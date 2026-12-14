<?php

namespace App\Application\Scanner;

use App\Application\Scanner\ScanFileForm;
use App\Application\Scanner\ScanOrchestrator;
use App\Domain\Scan\ScanFileRequest;
use App\Infrastructure\Storage\FileUploadHandler;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;

class ScanExecutionController extends AbstractController
{
    public function __construct(
        private ScanOrchestrator $scanOrchestrator,
        private FileUploadHandler $fileUploadHandler,
        private LoggerInterface $logger,
        #[Autowire(service: 'limiter.scan_upload')]
        private RateLimiterFactoryInterface $scanUploadLimiter,
        #[Autowire('%kernel.debug%')]
        private bool $debug = false
    ) {}

    #[Route('/scanner/scan-file', name: 'scanner_scan_file', methods: ['POST'])]
    public function scanFile(Request $request): JsonResponse
    {
        $limiter = $this->scanUploadLimiter->create($request->getClientIp() ?? 'unknown');
        $limit = $limiter->consume(1);
        if (!$limit->isAccepted()) {
            $retryAfter = max(1, $limit->getRetryAfter()->getTimestamp() - time());
            return new JsonResponse(
                ['error' => 'Too many scan requests. Please try again later.'],
                429,
                ['Retry-After' => (string) $retryAfter]
            );
        }

        $scannerChoices = $this->scanOrchestrator->getScannerChoices();
        $availableScannerTypes = $this->scanOrchestrator->getAvailableScannerTypes();

        $fileScanRequest = new ScanFileRequest();

        $form = $this->createForm(ScanFileForm::class, $fileScanRequest, [
            'available_scanners' => $scannerChoices,
        ]);

        $form->handleRequest($request);

        if (!$form->isSubmitted()) {
            return new JsonResponse(['error' => 'Form not submitted'], 400);
        }

        if (!$form->isValid()) {
            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }
            return new JsonResponse(['error' => 'Validation failed', 'errors' => $errors], 400);
        }

        /** @var ScanFileRequest $fileScanRequest */
        $fileScanRequest = $form->getData();
        $uploadedFile = $fileScanRequest->getFile();
        $selectedScanners = $fileScanRequest->getScanners();

        $asyncParam = $request->request->get('async', 'true');
        $async = filter_var($asyncParam, FILTER_VALIDATE_BOOLEAN);

        if (!$uploadedFile) {
            return new JsonResponse(['error' => 'No file uploaded'], 400);
        }

        $tempFilePath = null;

        try {
            $tempFilePath = $this->fileUploadHandler->handleUpload($uploadedFile);

            if ($async) {
                $response = $this->scanOrchestrator->executeAsyncScan(
                    $tempFilePath,
                    $uploadedFile->getClientOriginalName(),
                    $selectedScanners,
                    $availableScannerTypes
                );

                return new JsonResponse($response);
            } else {
                $response = $this->scanOrchestrator->executeSyncScan(
                    $tempFilePath,
                    $selectedScanners,
                    $uploadedFile->getClientOriginalName()
                );

                return new JsonResponse($response);
            }
        } catch (\Exception $e) {
            $this->logger->error('File scan request failed', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new JsonResponse([
                'error' => $this->debug
                    ? $e->getMessage()
                    : 'An internal error occurred while processing the scan.',
            ], 500);
        } finally {
            // Only cleanup if synchronous (async will cleanup in handler)
            if (!$async && $tempFilePath) {
                $this->fileUploadHandler->cleanup($tempFilePath);
            }
        }
    }
}
