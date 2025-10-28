<?php

namespace App\Infrastructure\Scanner;

use App\Domain\Scan\ScanResult;

interface ScannerAdapterInterface
{
    public function scan(string $filePath): ScanResult;

    public function getName(): string;

    public function isAvailable(): bool;

    public function getVersion(): string;
}
