<?php

namespace App\Infrastructure\Scanner;

use App\Infrastructure\Scanner\Adapter\ClamAvAdapter;
use App\Infrastructure\Scanner\Adapter\PhpAntimalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMalwareFinderAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMusselAdapter;
use App\Infrastructure\Scanner\Adapter\Scr34mMalwareScannerAdapter;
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
    ) {
        $this->scanners = [
            'php_malware_finder' => $phpMalwareFinder,
            'scr34m_scanner' => $scr34mScanner,
            'phpmussel' => $phpMussel,
            'clamav' => $clamAv,
            'php_antimalware' => $phpAntimalware,
        ];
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
