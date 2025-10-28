<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;

class ClamAvAdapter implements ScannerAdapterInterface
{
    private string $host;
    private int $port;
    private int $timeout;
    private bool $available = false;

    public function __construct()
    {
        $this->host    = $_ENV['CLAMAV_HOST'] ?? $_SERVER['CLAMAV_HOST'] ?? getenv('CLAMAV_HOST') ?: 'clamav';
        $this->port    = (int) ($_ENV['CLAMAV_PORT'] ?? $_SERVER['CLAMAV_PORT'] ?? getenv('CLAMAV_PORT') ?: 3310);
        $this->timeout = (int) ($_ENV['CLAMAV_TIMEOUT'] ?? $_SERVER['CLAMAV_TIMEOUT'] ?? getenv('CLAMAV_TIMEOUT') ?: 30);

        $enableClamAv = filter_var(
            $_ENV['ENABLE_CLAMAV'] ?? $_SERVER['ENABLE_CLAMAV'] ?? getenv('ENABLE_CLAMAV') ?: 'true',
            FILTER_VALIDATE_BOOLEAN
        );

        if ($enableClamAv) {
            $this->available = $this->checkConnection();
        }
    }

    public function scan(string $filePath): ScanResult
    {
        $startTime = microtime(true);

        if (! $this->isAvailable()) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'ClamAV not available or not enabled']
            );
        }

        try {
            if (! is_file($filePath)) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'File not found: ' . $filePath]
                );
            }

            if (! is_readable($filePath)) {
                return ScanResult::create(
                    $this->getName(),
                    $filePath,
                    false,
                    [],
                    microtime(true) - $startTime,
                    ['error' => 'File not readable: ' . $filePath]
                );
            }

            // Scan file using ClamAV INSTREAM method
            $scanResponse  = $this->scanFileStream($filePath);
            $executionTime = microtime(true) - $startTime;

            $result = $this->parseClamAvResponse($scanResponse, $filePath);

            return ScanResult::create(
                $this->getName(),
                $filePath,
                $result['infected'],
                $result['threats'],
                $executionTime,
                $result['metadata']
            );
        } catch (\Throwable $e) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'Exception: ' . $e->getMessage()]
            );
        }
    }

    public function getName(): string
    {
        return 'ClamAV';
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    public function getVersion(): string
    {
        if (! $this->isAvailable()) {
            return 'Not available or not enabled';
        }

        try {
            $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 5);
            if (! $socket) {
                return 'Connection failed';
            }

            fwrite($socket, "VERSION\n");
            $version = trim(fgets($socket));
            fclose($socket);

            return $version ?: 'Unknown';
        } catch (\Throwable $e) {
            return 'Error: ' . $e->getMessage();
        }
    }

    /**
     * Check if ClamAV daemon is accessible
     */
    private function checkConnection(): bool
    {
        try {
            $socket = @fsockopen($this->host, $this->port, $errno, $errstr, 5);
            if (! $socket) {
                return false;
            }

            fwrite($socket, "PING\n");
            $response = trim(fgets($socket));
            fclose($socket);

            return $response === 'PONG';
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Scan file using INSTREAM method (sends file content to clamd)
     */
    private function scanFileStream(string $filePath): string
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);
        if (! $socket) {
            throw new \RuntimeException("Cannot connect to ClamAV daemon: $errstr ($errno)");
        }

        stream_set_timeout($socket, $this->timeout);

        // Send INSTREAM command (note: no newline after INSTREAM)
        fwrite($socket, "zINSTREAM\0");

        $fileHandle = fopen($filePath, 'rb');
        if (! $fileHandle) {
            fclose($socket);
            throw new \RuntimeException("Cannot open file: $filePath");
        }

        // Stream file in chunks
        $chunkSize = 8192;
        while (! feof($fileHandle)) {
            $chunk = fread($fileHandle, $chunkSize);
            if ($chunk === false) {
                break;
            }

            // Send chunk size (4 bytes, network byte order, big-endian)
            $size = pack('N', strlen($chunk));
            $written = fwrite($socket, $size);
            if ($written === false) {
                fclose($fileHandle);
                fclose($socket);
                throw new \RuntimeException("Failed to write chunk size to socket");
            }

            $written = fwrite($socket, $chunk);
            if ($written === false) {
                fclose($fileHandle);
                fclose($socket);
                throw new \RuntimeException("Failed to write chunk data to socket");
            }
        }

        fclose($fileHandle);

        // Send zero-length chunk to indicate end of file
        fwrite($socket, pack('N', 0));

        $response = '';
        while (! feof($socket)) {
            $line = fgets($socket);
            if ($line === false) {
                break;
            }
            $response .= $line;
        }

        $response = trim($response);
        fclose($socket);

        return $response;
    }

    /**
     * Parse ClamAV response
     */
    private function parseClamAvResponse(string $response, string $filePath): array
    {
        $metadata = ['raw_response' => $response];
        $threats  = [];
        $infected = false;

        // ClamAV response format: "stream: OK" or "stream: VirusName FOUND"
        if (preg_match('/^stream:\s*(.+)\s+FOUND$/i', $response, $matches)) {
            $infected = true;
            $virusName = trim($matches[1]);
            $threats[] = $virusName;
            $metadata['virus_name'] = $virusName;
        } elseif (preg_match('/^stream:\s*OK$/i', $response)) {
            $infected = false;
            $metadata['status'] = 'clean';
        } else {
            $metadata['warning'] = 'Unexpected ClamAV response format';
            $metadata['status']  = 'unknown';
        }

        return [
            'infected' => $infected,
            'threats'  => $threats,
            'metadata' => $metadata,
        ];
    }

    /**
     * Alternative method: scan using file path (requires shared filesystem)
     * This is faster but requires that ClamAV can access the file path
     */
    private function scanFilePath(string $filePath): string
    {
        $socket = @fsockopen($this->host, $this->port, $errno, $errstr, $this->timeout);
        if (! $socket) {
            throw new \RuntimeException("Cannot connect to ClamAV daemon: $errstr ($errno)");
        }

        // Send SCAN command with file path
        fwrite($socket, "SCAN $filePath\n");

        $response = trim(fgets($socket));
        fclose($socket);

        return $response;
    }
}
