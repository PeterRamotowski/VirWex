<?php

namespace App\Infrastructure\Scanner;

interface ScanStrategyInterface
{
    public function execute(array $scanners, array $targets, array $options = []): array;

    public function getName(): string;

    public function supportsTarget(string $target): bool;
}
