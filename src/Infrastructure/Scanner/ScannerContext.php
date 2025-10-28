<?php

namespace App\Infrastructure\Scanner;

use App\Infrastructure\Scanner\Strategy\ArchiveStrategy;
use App\Infrastructure\Scanner\Strategy\MultipleFilesStrategy;
use App\Infrastructure\Scanner\Strategy\SingleFileStrategy;
use Psr\Log\LoggerInterface;

class ScannerContext
{
    private ScannerFactory $scannerFactory;
    private array $strategies;
    private LoggerInterface $logger;

    public function __construct(ScannerFactory $scannerFactory, LoggerInterface $logger)
    {
        $this->scannerFactory = $scannerFactory;
        $this->logger = $logger;
        $this->strategies = [
            new ArchiveStrategy(),
            new MultipleFilesStrategy(),
            new SingleFileStrategy(),
        ];
    }

    public function scanTargets(array $targets, array $scannerTypes = [], array $options = []): array
    {
        if (empty($scannerTypes) || in_array('all', $scannerTypes)) {
            $scanners = $this->scannerFactory->getAvailableScanners();
        } else {
            $scanners = [];
            foreach ($scannerTypes as $type) {
                try {
                    $scanner = $this->scannerFactory->createScanner($type);
                    if ($scanner->isAvailable()) {
                        $scanners[] = $scanner;
                    }
                } catch (\Exception $e) {
                    $this->logger->error('Failed to create scanner', [
                        'scanner_type' => $type,
                        'error' => $e->getMessage(),
                        'trace' => $e->getTraceAsString(),
                    ]);
                }
            }
        }

        if (empty($scanners)) {
            $this->logger->error('No available scanners found', [
                'requested_types' => $scannerTypes,
            ]);
            throw new \RuntimeException('No available scanners found');
        }

        $allResults = [];

        $targetsByStrategy = $this->groupTargetsByStrategy($targets);

        foreach ($targetsByStrategy as $strategyClass => $strategyTargets) {
            $strategy = $this->getStrategy($strategyClass);

            if ($strategy === null) {
                continue;
            }

            $results = $strategy->execute($scanners, $strategyTargets, $options);
            $allResults = array_merge($allResults, $results);
        }

        return $allResults;
    }

    public function scanTarget(string $target, array $scannerTypes = [], array $options = []): array
    {
        return $this->scanTargets([$target], $scannerTypes, $options);
    }

    public function getAvailableScanners(): array
    {
        return $this->scannerFactory->getAvailableScanners();
    }

    public function getScannerTypes(): array
    {
        return $this->scannerFactory->getScannerTypes();
    }

    private function groupTargetsByStrategy(array $targets): array
    {
        $grouped = [];

        foreach ($targets as $target) {
            foreach ($this->strategies as $strategy) {
                if ($strategy->supportsTarget($target)) {
                    $strategyClass = get_class($strategy);
                    $grouped[$strategyClass][] = $target;
                    break; // Use first matching strategy
                }
            }
        }

        return $grouped;
    }

    private function getStrategy(string $strategyClass): ?ScanStrategyInterface
    {
        foreach ($this->strategies as $strategy) {
            if (get_class($strategy) === $strategyClass) {
                return $strategy;
            }
        }

        return null;
    }
}
