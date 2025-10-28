<?php

namespace App\Domain\Scan;

use App\Domain\Scanner\ScannerName;

class ScanResult
{
    private ScannerName $scannerName;
    private ScanFile $file;
    private bool $isInfected;
    private array $threats;
    private float $executionTime;
    private array $metadata;

    public function __construct(
        ScannerName $scannerName,
        ScanFile $scanFile,
        bool $isInfected = false,
        array $threats = [],
        float $executionTime = 0.0,
        array $metadata = []
    ) {
        $this->scannerName = $scannerName;
        $this->file = $scanFile;
        $this->isInfected = $isInfected;
        $this->threats = $threats;
        $this->executionTime = $executionTime;
        $this->metadata = $metadata;
    }

    /**
     * Factory method for backward compatibility with string-based creation
     */
    public static function create(
        string $scannerName,
        string $filePath,
        bool $isInfected = false,
        array $threats = [],
        float $executionTime = 0.0,
        array $metadata = []
    ): self {
        return new self(
            ScannerName::fromString($scannerName),
            ScanFile::fromString($filePath),
            $isInfected,
            $threats,
            $executionTime,
            $metadata
        );
    }

    public function getScannerName(): string
    {
        return $this->scannerName->value();
    }

    public function scannerName(): ScannerName
    {
        return $this->scannerName;
    }

    public function getFilePath(): string
    {
        return $this->file->value();
    }

    public function getDisplayFilePath(): string
    {
        return $this->file->getDisplayName();
    }

    public function filePath(): ScanFile
    {
        return $this->file;
    }

    public function isInfected(): bool
    {
        return $this->isInfected;
    }

    public function isClean(): bool
    {
        return !$this->isInfected;
    }

    public function getThreats(): array
    {
        return $this->threats;
    }

    public function hasThreat(string $threatName): bool
    {
        foreach ($this->threats as $threat) {
            if (is_string($threat) && stripos($threat, $threatName) !== false) {
                return true;
            }
        }
        return false;
    }

    public function threatCount(): int
    {
        return count($this->threats);
    }

    public function getExecutionTime(): float
    {
        return $this->executionTime;
    }

    public function getMetadata(): array
    {
        return $this->metadata;
    }

    public function hasError(): bool
    {
        return isset($this->metadata['error']);
    }

    public function getError(): ?string
    {
        return $this->metadata['error'] ?? null;
    }

    public function toArray(): array
    {
        return [
            'scanner_name' => $this->scannerName->value(),
            'file_path' => $this->file->value(),
            'display_file_path' => $this->file->getDisplayName(),
            'is_infected' => $this->isInfected,
            'threats' => $this->threats,
            'execution_time' => $this->executionTime,
            'metadata' => $this->metadata,
        ];
    }
}
