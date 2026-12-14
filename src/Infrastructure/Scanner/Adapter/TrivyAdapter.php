<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;
use Symfony\Component\Process\Process;

class TrivyAdapter implements ScannerAdapterInterface
{
    private ?string $binaryPath = null;

    public function __construct(?string $binaryPath = null)
    {
        $candidates = [
            $binaryPath,
            getenv('TRIVY_PATH') ?: null,
            '/usr/local/bin/trivy',
            '/usr/bin/trivy',
        ];

        foreach ($candidates as $candidate) {
            if (!empty($candidate) && is_file($candidate) && is_executable($candidate)) {
                $this->binaryPath = $candidate;
                break;
            }
        }
    }

    public function scan(string $filePath): ScanResult
    {
        $startTime = microtime(true);

        if (!$this->isAvailable()) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'Trivy binary not available']
            );
        }

        if (!is_file($filePath) || !is_readable($filePath)) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'File not found or not readable: ' . $filePath]
            );
        }

        try {
            $process = new Process([
                $this->binaryPath,
                'fs',
                '--scanners',
                'secret',
                '--format',
                'json',
                '--quiet',
                '--cache-dir',
                '/tmp/trivy-cache',
                $filePath,
            ]);
            $process->setTimeout(120);
            $process->run();

            $executionTime = microtime(true) - $startTime;
            $stdout = trim($process->getOutput());
            $stderr = trim($process->getErrorOutput());
            $exitCode = $process->getExitCode();

            return $this->parseOutput($stdout, $stderr, $exitCode, $filePath, $executionTime);
        } catch (\Throwable $e) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => $e->getMessage()]
            );
        }
    }

    public function getName(): string
    {
        return 'Trivy';
    }

    public function isAvailable(): bool
    {
        return $this->binaryPath !== null && is_file($this->binaryPath) && is_executable($this->binaryPath);
    }

    public function getVersion(): string
    {
        if (!$this->isAvailable()) {
            return 'Unavailable (requires trivy binary)';
        }

        try {
            $process = new Process([$this->binaryPath, '--version']);
            $process->setTimeout(5);
            $process->run();
            if ($process->isSuccessful()) {
                $lines = preg_split('/\r?\n/', trim($process->getOutput())) ?: [];
                if (!empty($lines[0])) {
                    return trim(str_replace('Version:', '', $lines[0]));
                }
            }
        } catch (\Throwable $e) {
            // Fall through
        }

        return 'Unknown';
    }

    public function parseOutput(string $stdout, string $stderr, ?int $exitCode, string $filePath, float $executionTime): ScanResult
    {
        $threats = [];
        $metadata = ['exit_code' => $exitCode];

        if ($stdout !== '') {
            $decoded = json_decode($stdout, true);
            if (is_array($decoded) && isset($decoded['Results']) && is_array($decoded['Results'])) {
                foreach ($decoded['Results'] as $result) {
                    if (!is_array($result)) {
                        continue;
                    }

                    foreach ($result['Secrets'] ?? [] as $secret) {
                        if (is_array($secret)) {
                            $ruleId = (string) ($secret['RuleID'] ?? 'secret');
                            $title = (string) ($secret['Title'] ?? 'Exposed Secret');
                            $severity = (string) ($secret['Severity'] ?? 'UNKNOWN');
                            $threats[] = sprintf('[%s] %s (%s)', $severity, $title, $ruleId);
                        }
                    }

                    foreach ($result['Vulnerabilities'] ?? [] as $vuln) {
                        if (is_array($vuln)) {
                            $vulnId = (string) ($vuln['VulnerabilityID'] ?? 'CVE');
                            $pkgName = (string) ($vuln['PkgName'] ?? 'package');
                            $severity = (string) ($vuln['Severity'] ?? 'UNKNOWN');
                            $threats[] = sprintf('[%s] %s in %s', $severity, $vulnId, $pkgName);
                        }
                    }
                }
            }
        }

        $threats = array_values(array_unique($threats));
        $isInfected = !empty($threats);

        if ($exitCode !== null && $exitCode !== 0 && !$isInfected && $stderr !== '') {
            $metadata['error'] = $stderr;
        }

        return ScanResult::create(
            $this->getName(),
            $filePath,
            $isInfected,
            $threats,
            $executionTime,
            $metadata
        );
    }
}
