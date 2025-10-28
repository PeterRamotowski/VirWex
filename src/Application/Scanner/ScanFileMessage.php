<?php

namespace App\Application\Scanner;

class ScanFileMessage
{
    private string $scanId;
    private string $filePath;
    private string $originalFilename;
    private string $scannerType;
    private array $options;
    private int $totalScanners;

    public function __construct(
        string $scanId,
        string $filePath,
        string $originalFilename,
        string $scannerType,
        int $totalScanners,
        array $options = [],
    ) {
        $this->scanId = $scanId;
        $this->filePath = $filePath;
        $this->originalFilename = $originalFilename;
        $this->scannerType = $scannerType;
        $this->totalScanners = $totalScanners;
        $this->options = $options;
    }

    public function getScanId(): string
    {
        return $this->scanId;
    }

    public function getFilePath(): string
    {
        return $this->filePath;
    }

    public function getOriginalFilename(): string
    {
        return $this->originalFilename;
    }

    public function getScannerType(): string
    {
        return $this->scannerType;
    }

    public function getTotalScanners(): int
    {
        return $this->totalScanners;
    }

    public function getOptions(): array
    {
        return $this->options;
    }
}
