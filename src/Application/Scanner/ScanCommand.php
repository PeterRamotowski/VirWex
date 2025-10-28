<?php

namespace App\Application\Scanner;

use App\Infrastructure\Scanner\ScannerContext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'virwex:scan',
    description: 'Scan files or archives for malware using multiple scanners',
)]
class ScanCommand extends Command
{
    private ScannerContext $scannerContext;

    public function __construct(ScannerContext $scannerContext)
    {
        $this->scannerContext = $scannerContext;
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('targets', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'Files or archives to scan')
            ->addOption('scanners', 's', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_REQUIRED, 'Specific scanners to use')
            ->addOption('json', 'j', InputOption::VALUE_NONE, 'Output results in JSON format')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $targets = $input->getArgument('targets');
        $scannerTypes = $input->getOption('scanners');
        $jsonOutput = $input->getOption('json');

        foreach ($targets as $target) {
            if (!file_exists($target)) {
                $io->error("Target does not exist: {$target}");
                return Command::FAILURE;
            }
            if (is_dir($target)) {
                $io->error("Directories are not supported. Please scan individual files or archives: {$target}");
                return Command::FAILURE;
            }
        }

        if (!$jsonOutput) {
            $availableScanners = $this->scannerContext->getAvailableScanners();
            $io->section('Available Scanners');
            foreach ($availableScanners as $scanner) {
                $io->text("{$scanner->getName()} - {$scanner->getVersion()}");
            }

            if (empty($availableScanners)) {
                $io->error('No scanners available');
                return Command::FAILURE;
            }

            $io->newLine();
        }

        try {
            $io->text('Starting Virwex scan...');
            $startTime = microtime(true);

            $results = $this->scannerContext->scanTargets($targets, $scannerTypes);

            $totalTime = microtime(true) - $startTime;

            if ($jsonOutput) {
                $this->outputJson($results, $output);
            } else {
                $this->outputFormatted($results, $io, $totalTime);
            }

        } catch (\Exception $e) {
            $io->error("Scan failed: {$e->getMessage()}");
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function outputJson(array $results, OutputInterface $output): void
    {
        $jsonData = [];

        foreach ($results as $target => $scanResults) {
            $jsonData[$target] = [];

            if (is_array($scanResults) && !empty($scanResults)) {
                foreach ($scanResults as $result) {
                    $jsonData[$target][] = $result->toArray();
                }
            }
        }

        $output->writeln(json_encode($jsonData, JSON_PRETTY_PRINT));
    }

    private function outputFormatted(array $results, SymfonyStyle $io, float $totalTime): void
    {
        $totalFiles = 0;
        $infectedFiles = 0;
        $totalThreats = 0;

        foreach ($results as $target => $scanResults) {
            $io->section("Results for: {$target}");

            if (is_array($scanResults) && !empty($scanResults)) {
                foreach ($scanResults as $result) {
                    $this->displayResult($result, $io);
                    $totalFiles++;
                    if ($result->isInfected()) {
                        $infectedFiles++;
                        $totalThreats += count($result->getThreats());
                    }
                }
            } else {
                $io->text('No results for this target');
            }
        }

        $io->section('Scan Summary');
        $io->definitionList(
            ['Total Files Scanned' => $totalFiles],
            ['Infected Files' => $infectedFiles],
            ['Total Threats' => $totalThreats],
            ['Total Time' => sprintf('%.2f seconds', $totalTime)]
        );

        if ($infectedFiles > 0) {
            $io->error("{$infectedFiles} infected file(s) found with {$totalThreats} threat(s)!");
        } else {
            $io->success('No threats detected!');
        }
    }

    private function displayResult($result, SymfonyStyle $io): void
    {
        $status = $result->isInfected() ? 'INFECTED' : 'CLEAN';

        $io->text([
            "Scanner: {$result->getScannerName()}",
            "File: {$result->getFilePath()}",
            "Status: {$status}",
            sprintf("Time: %.3fs", $result->getExecutionTime()),
        ]);

        if ($result->isInfected() && !empty($result->getThreats())) {
            $io->text('Threats:');
            foreach ($result->getThreats() as $threat) {
                if (is_string($threat)) {
                    $io->text("  - {$threat}");
                } else {
                    $io->text("  - " . json_encode($threat));
                }
            }
        }

        // Show metadata in verbose mode
        if ($io->isVerbose() && !empty($result->getMetadata())) {
            $io->section('Debug Metadata');
            foreach ($result->getMetadata() as $key => $value) {
                if ($key === 'raw_output') {
                    // Show first 1000 chars of raw output
                    $io->text("$key: " . substr($value, 0, 1000) . (strlen($value) > 1000 ? '...' : ''));
                } else {
                    $io->text("$key: " . (is_scalar($value) ? $value : json_encode($value)));
                }
            }
        }

        if ($result->getMetadata()['error'] ?? false) {
            $io->warning("Error: {$result->getMetadata()['error']}");
        }

        $io->newLine();
    }
}
