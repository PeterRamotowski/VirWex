<?php

namespace App\Domain\Scan;

final class ScanId
{
    private string $value;

    private function __construct(string $value)
    {
        if (empty($value)) {
            throw new \InvalidArgumentException('ScanId cannot be empty');
        }
        $this->value = $value;
    }

    public static function fromString(string $value): self
    {
        return new self($value);
    }

    public static function generate(): self
    {
        return new self(uniqid('scan_', true));
    }

    public function value(): string
    {
        return $this->value;
    }

    public function equals(ScanId $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
