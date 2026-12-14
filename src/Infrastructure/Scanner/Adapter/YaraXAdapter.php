<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;
use Symfony\Component\Process\Process;

class YaraXAdapter implements ScannerAdapterInterface
{
    private ?string $binaryPath = null;
    private ?string $rulesPath = null;

    public function __construct(?string $binaryPath = null, ?string $rulesPath = null)
    {
        $binaryCandidates = [
            $binaryPath,
            getenv('YARAX_PATH') ?: null,
            '/usr/local/bin/yr',
            '/usr/bin/yr',
        ];

        foreach ($binaryCandidates as $candidate) {
            if (!empty($candidate) && is_file($candidate) && is_executable($candidate)) {
                $this->binaryPath = $candidate;
                break;
            }
        }

        $rulesCandidates = [
            $rulesPath,
            getenv('YARAX_RULES_PATH') ?: null,
            '/opt/yara-forge/yara-rules-core.yar',
            '/opt/yara-forge',
            '/opt/php-malware-finder/php-malware-finder/php.yar',
        ];

        foreach ($rulesCandidates as $candidate) {
            if (!empty($candidate) && (is_file($candidate) || is_dir($candidate))) {
                $this->rulesPath = $candidate;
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
                ['error' => 'YARA-X (yr) or rules path not available']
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
                'scan',
                '--output-format',
                'json',
                $this->rulesPath,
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
        return 'YARA-X';
    }

    public function isAvailable(): bool
    {
        return $this->binaryPath !== null
            && is_file($this->binaryPath)
            && is_executable($this->binaryPath)
            && $this->rulesPath !== null
            && (is_file($this->rulesPath) || is_dir($this->rulesPath));
    }

    public function getVersion(): string
    {
        if (!$this->isAvailable()) {
            return 'Unavailable (requires yr binary and YARA rules)';
        }

        try {
            $process = new Process([$this->binaryPath, '--version']);
            $process->setTimeout(5);
            $process->run();
            if ($process->isSuccessful()) {
                $out = trim($process->getOutput());
                if ($out !== '') {
                    return $out;
                }
            }
        } catch (\Throwable $e) {
            // Fall through to Unknown
        }

        return 'Unknown';
    }

    public function parseOutput(string $stdout, string $stderr, ?int $exitCode, string $filePath, float $executionTime): ScanResult
    {
        $threats = [];
        $metadata = [
            'exit_code' => $exitCode,
            'rules_path' => $this->rulesPath,
        ];

        if ($stdout !== '') {
            $decoded = json_decode($stdout, true);
            if (is_array($decoded) && isset($decoded['matches']) && is_array($decoded['matches'])) {
                foreach ($decoded['matches'] as $match) {
                    if (is_array($match) && !empty($match['rule'])) {
                        $rule = (string) $match['rule'];
                        $namespace = !empty($match['namespace']) && $match['namespace'] !== 'default'
                            ? $match['namespace'] . ':'
                            : '';
                        $threats[] = $namespace . $rule;
                    }
                }
            } else {
                // Fallback for plain text lines: "<rule_name> <file_path>"
                foreach (preg_split('/\r?\n/', $stdout) ?: [] as $line) {
                    $line = trim($line);
                    if ($line === '') {
                        continue;
                    }
                    $parts = preg_split('/\s+/', $line);
                    if ($parts !== false && !empty($parts[0])) {
                        $threats[] = $parts[0];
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
