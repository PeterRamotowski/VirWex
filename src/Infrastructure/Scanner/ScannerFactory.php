<?php

namespace App\Infrastructure\Scanner;

use App\Infrastructure\Scanner\Adapter\ClamAvAdapter;
use App\Infrastructure\Scanner\Adapter\DocumentAnalyzerAdapter;
use App\Infrastructure\Scanner\Adapter\MalwareBazaarAdapter;
use App\Infrastructure\Scanner\Adapter\PhpAntimalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMalwareFinderAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMusselAdapter;
use App\Infrastructure\Scanner\Adapter\Scr34mMalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\TrivyAdapter;
use App\Infrastructure\Scanner\Adapter\VirusTotalAdapter;
use App\Infrastructure\Scanner\Adapter\YaraXAdapter;
use App\Infrastructure\Scanner\ScannerAdapterInterface;

class ScannerFactory
{
    private array $scanners;

    public function __construct(
        PhpMalwareFinderAdapter $phpMalwareFinder,
        Scr34mMalwareScannerAdapter $scr34mScanner,
        PhpMusselAdapter $phpMussel,
        ClamAvAdapter $clamAv,
        PhpAntimalwareScannerAdapter $phpAntimalware,
        ?YaraXAdapter $yaraX = null,
        ?TrivyAdapter $trivy = null,
        ?DocumentAnalyzerAdapter $documentAnalyzer = null,
        ?MalwareBazaarAdapter $malwareBazaar = null,
        ?VirusTotalAdapter $virusTotal = null,
    ) {
        $this->scanners = [
            'php_malware_finder' => $phpMalwareFinder,
            'scr34m_scanner' => $scr34mScanner,
            'phpmussel' => $phpMussel,
            'clamav' => $clamAv,
            'php_antimalware' => $phpAntimalware,
        ];

        if ($yaraX !== null) {
            $this->scanners['yara_x'] = $yaraX;
        }
        if ($trivy !== null) {
            $this->scanners['trivy'] = $trivy;
        }
        if ($documentAnalyzer !== null) {
            $this->scanners['document_analyzer'] = $documentAnalyzer;
        }
        if ($malwareBazaar !== null) {
            $this->scanners['malware_bazaar'] = $malwareBazaar;
        }
        if ($virusTotal !== null) {
            $this->scanners['virustotal'] = $virusTotal;
        }
    }

    public function createScanner(string $scannerType): ScannerAdapterInterface
    {
        if (!isset($this->scanners[$scannerType])) {
            throw new \InvalidArgumentException("Unknown scanner type: {$scannerType}");
        }

        return $this->scanners[$scannerType];
    }

    public function createAllScanners(): array
    {
        return array_values($this->scanners);
    }

    public function getAvailableScanners(): array
    {
        return array_filter($this->scanners, function ($scanner) {
            return $scanner->isAvailable();
        });
    }

    public function getScannerTypes(): array
    {
        return array_keys($this->scanners);
    }

    public function getScannerByName(string $name): ?ScannerAdapterInterface
    {
        foreach ($this->scanners as $scanner) {
            if ($scanner->getName() === $name) {
                return $scanner;
            }
        }

        return null;
    }
}
