<?php

namespace App\Domain\Scan;

final class ScanFile
{
    private string $value;

    private function __construct(string $value)
    {
        if (empty($value)) {
            throw new \InvalidArgumentException('ScanFile cannot be empty');
        }
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public function value(): string
    {
        return $this->value;
    }

    public function exists(): bool
    {
        return file_exists($this->value);
    }

    public function isReadable(): bool
    {
        return is_readable($this->value);
    }

    public function isFile(): bool
    {
        return is_file($this->value);
    }

    public function isDirectory(): bool
    {
        return is_dir($this->value);
    }

    public function basename(): string
    {
        return basename($this->value);
    }

    public function getDisplayName(): string
    {
        $path = $this->value;
        $basename = $this->basename();

        if (preg_match('#/malware_scan_[a-f0-9]+/[a-f0-9]+_[^/]+/(.+)$#', $path, $matches)) {
            return $matches[1];
        }

        if (preg_match('/^scan_[a-f0-9]{13,}_(.+)$/', $basename, $matches)) {
            return $matches[1];
        }

        // Strip plain uniqid prefix
        if (preg_match('/^[a-f0-9]{13,}_(.+)$/', $basename, $matches)) {
            return $matches[1];
        }

        return $basename;
    }

    public function equals(ScanFile $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
