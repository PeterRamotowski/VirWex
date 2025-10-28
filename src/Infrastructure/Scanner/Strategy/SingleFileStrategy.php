<?php

namespace App\Infrastructure\Scanner\Strategy;

use App\Infrastructure\Scanner\ScannerAdapterInterface;
use App\Infrastructure\Scanner\ScanStrategyInterface;

class SingleFileStrategy implements ScanStrategyInterface
{
    public function execute(array $scanners, array $targets, array $options = []): array
    {
        $results = [];

        foreach ($targets as $target) {
            if (!$this->supportsTarget($target)) {
                continue;
            }

            $fileResults = [];

            /** @var ScannerAdapterInterface $scanner */
            foreach ($scanners as $scanner) {
                if (!$scanner->isAvailable()) {
                    continue;
                }

                $result = $scanner->scan($target);
                $fileResults[] = $result;
            }

            $results[$target] = $fileResults;
        }

        return $results;
    }

    public function getName(): string
    {
        return 'Single File Strategy';
    }

    public function supportsTarget(string $target): bool
    {
        return is_file($target) && is_readable($target);
    }
}
