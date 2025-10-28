<?php

namespace App\Application\Scanner;

use App\Application\Scanner\ScanFileForm;
use App\Application\Scanner\ScanOrchestrator;
use App\Domain\Scan\ScanFileRequest;
use App\Infrastructure\Storage\FileUploadHandler;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

class ScanExecutionController extends AbstractController
{
    public function __construct(
        private ScanOrchestrator $scanOrchestrator,
        private FileUploadHandler $fileUploadHandler
    ) {}

    #[Route('/scanner/scan-file', name: 'scanner_scan_file', methods: ['POST'])]
    public function scanFile(Request $request): JsonResponse
    {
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
            return new JsonResponse(['error' => $e->getMessage()], 500);
        } finally {
            // Only cleanup if synchronous (async will cleanup in handler)
            if (!$async && $tempFilePath) {
                $this->fileUploadHandler->cleanup($tempFilePath);
            }
        }
    }
}
