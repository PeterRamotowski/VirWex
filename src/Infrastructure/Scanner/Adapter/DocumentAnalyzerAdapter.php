<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;
use Symfony\Component\Process\Process;

/**
 * Analyzes Office documents (via oletools/mraptor) and PDFs (suspicious JS/actions)
 */
class DocumentAnalyzerAdapter implements ScannerAdapterInterface
{
    private const OFFICE_EXTENSIONS = ['doc', 'docx', 'docm', 'xls', 'xlsx', 'xlsm', 'ppt', 'pptx', 'pptm', 'rtf'];
    private const PDF_EXTENSIONS = ['pdf'];

    private ?string $mraptorPath = null;

    public function __construct(?string $mraptorPath = null)
    {
        $candidates = [
            $mraptorPath,
            getenv('MRAPTOR_PATH') ?: null,
            '/opt/oletools-venv/bin/mraptor',
            '/usr/local/bin/mraptor',
            '/usr/bin/mraptor',
        ];

        foreach ($candidates as $candidate) {
            if (!empty($candidate) && is_file($candidate) && is_executable($candidate)) {
                $this->mraptorPath = $candidate;
                break;
            }
        }
    }

    public function scan(string $filePath): ScanResult
    {
        $startTime = microtime(true);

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

        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        if (in_array($extension, self::PDF_EXTENSIONS, true)) {
            return $this->scanPdf($filePath, $startTime);
        }

        if (in_array($extension, self::OFFICE_EXTENSIONS, true)) {
            return $this->scanOfficeDocument($filePath, $startTime);
        }

        return ScanResult::create(
            $this->getName(),
            $filePath,
            false,
            [],
            microtime(true) - $startTime,
            ['skipped' => 'Not an Office or PDF document']
        );
    }

    public function getName(): string
    {
        return 'Document Analyzer (Office/PDF)';
    }

    public function isAvailable(): bool
    {
        // PDF heuristic analysis is always available; Office macro analysis uses oletools when installed
        return true;
    }

    public function getVersion(): string
    {
        if ($this->mraptorPath !== null) {
            return 'PDF + oletools (mraptor)';
        }

        return 'PDF heuristics only (install oletools for Office macros)';
    }

    private function scanPdf(string $filePath, float $startTime): ScanResult
    {
        $content = @file_get_contents($filePath);
        if ($content === false) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'Failed to read PDF file']
            );
        }

        $patterns = [
            '/\/JavaScript\b/i' => 'PDF contains /JavaScript action',
            '/\/JS\b/' => 'PDF contains /JS script reference',
            '/\/Launch\b/i' => 'PDF contains /Launch external command action',
            '/\/OpenAction\b/i' => 'PDF contains /OpenAction auto-execution trigger',
            '/\/AA\b/' => 'PDF contains /AA additional auto-action',
            '/\/EmbeddedFile\b/i' => 'PDF contains /EmbeddedFile payload',
            '/\/RichMedia\b/i' => 'PDF contains /RichMedia embedded object',
        ];

        $indicators = [];
        foreach ($patterns as $regex => $description) {
            if (preg_match($regex, $content) === 1) {
                $indicators[] = $description;
            }
        }

        // Flag as infected when active script/launch execution is present
        $highRisk = array_filter(
            $indicators,
            static fn (string $msg): bool => str_contains($msg, '/JavaScript')
                || str_contains($msg, '/JS')
                || str_contains($msg, '/Launch')
        );

        $isInfected = !empty($highRisk);

        return ScanResult::create(
            $this->getName(),
            $filePath,
            $isInfected,
            $isInfected ? $indicators : [],
            microtime(true) - $startTime,
            ['pdf_indicators' => $indicators]
        );
    }

    private function scanOfficeDocument(string $filePath, float $startTime): ScanResult
    {
        if ($this->mraptorPath === null) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['warning' => 'oletools (mraptor) not installed; Office macro analysis skipped']
            );
        }

        try {
            $process = new Process([$this->mraptorPath, $filePath]);
            $process->setTimeout(60);
            $process->run();

            $executionTime = microtime(true) - $startTime;
            $stdout = trim($process->getOutput());
            $stderr = trim($process->getErrorOutput());
            $exitCode = $process->getExitCode();

            // mraptor exit code 20 = SUSPICIOUS macro detected
            $isInfected = $exitCode === 20 || stripos($stdout, 'SUSPICIOUS') !== false;
            $threats = [];

            if ($isInfected) {
                $threats[] = 'Suspicious Office VBA macro detected (mraptor)';
            }

            return ScanResult::create(
                $this->getName(),
                $filePath,
                $isInfected,
                $threats,
                $executionTime,
                [
                    'exit_code' => $exitCode,
                    'raw_output' => $stdout,
                    'raw_error_output' => $stderr,
                ]
            );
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
}
