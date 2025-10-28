<?php

namespace App\Application\Scanner;

use App\Application\Scanner\ScanFileForm;
use App\Domain\Scan\ScanFileRequest;
use App\Infrastructure\Scanner\ScannerContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class WebScannerController extends AbstractController
{
    public function __construct(
        private ScannerContext $scannerContext
    ) {}

    #[Route('/', name: 'scanner_index', methods: ['GET'])]
    public function index(): Response
    {
        $availableScanners = $this->scannerContext->getAvailableScanners();

        $availableScannerTypes = array_keys($availableScanners);

        $fileScanRequest = new ScanFileRequest();
        $fileScanRequest->setScanners($availableScannerTypes);

        $scannerChoices = [];
        foreach ($availableScanners as $type => $scanner) {
            $scannerChoices[$scanner->getName()] = $type;
        }

        $form = $this->createForm(ScanFileForm::class, $fileScanRequest, [
            'available_scanners' => $scannerChoices,
        ]);

        $availableLocales = $this->getParameter('kernel.enabled_locales');

        return $this->render('index.html.twig', [
            'available_scanners' => $availableScanners,
            'scanner_types' => $availableScannerTypes,
            'form' => $form,
            'available_locales' => $availableLocales,
        ]);
    }
}
