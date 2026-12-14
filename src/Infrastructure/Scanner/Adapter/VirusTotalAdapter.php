<?php

namespace App\Infrastructure\Scanner\Adapter;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;

/**
 * Opt-in SHA-256 hash lookup via VirusTotal API v3 (never uploads files)
 */
class VirusTotalAdapter implements ScannerAdapterInterface
{
    private const API_BASE_URL = 'https://www.virustotal.com/api/v3/files/';

    private string $apiKey;
    private int $timeout;

    /** @var callable|null */
    private $httpClient;

    public function __construct(
        ?string $apiKey = null,
        int $timeout = 10,
        ?callable $httpClient = null
    ) {
        $this->apiKey = trim($apiKey ?? (string) (getenv('VIRUSTOTAL_API_KEY') ?: ''));
        $this->timeout = $timeout;
        $this->httpClient = $httpClient;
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
                ['error' => 'VirusTotal API key not configured (set VIRUSTOTAL_API_KEY)']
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

        $sha256 = hash_file('sha256', $filePath);
        if ($sha256 === false) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => 'Failed to compute SHA-256 hash']
            );
        }

        try {
            [$statusCode, $body] = $this->queryApi($sha256);
            $executionTime = microtime(true) - $startTime;

            return $this->parseResponse($statusCode, $body, $sha256, $filePath, $executionTime);
        } catch (\Throwable $e) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                microtime(true) - $startTime,
                ['error' => $e->getMessage(), 'sha256' => $sha256]
            );
        }
    }

    public function getName(): string
    {
        return 'VirusTotal (SHA-256)';
    }

    public function isAvailable(): bool
    {
        return $this->apiKey !== '';
    }

    public function getVersion(): string
    {
        if (!$this->isAvailable()) {
            return 'Disabled (set VIRUSTOTAL_API_KEY)';
        }

        return 'API v3 (hash-only)';
    }

    public function parseResponse(int $statusCode, string $body, string $sha256, string $filePath, float $executionTime): ScanResult
    {
        if ($statusCode === 404) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                $executionTime,
                ['sha256' => $sha256, 'status' => 'not_found']
            );
        }

        if ($statusCode !== 200) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                $executionTime,
                ['sha256' => $sha256, 'error' => sprintf('VirusTotal API returned HTTP %d', $statusCode)]
            );
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            return ScanResult::create(
                $this->getName(),
                $filePath,
                false,
                [],
                $executionTime,
                ['sha256' => $sha256, 'error' => 'Invalid JSON response from VirusTotal']
            );
        }

        $attributes = $decoded['data']['attributes'] ?? [];
        $stats = is_array($attributes['last_analysis_stats'] ?? null) ? $attributes['last_analysis_stats'] : [];
        $maliciousCount = (int) ($stats['malicious'] ?? 0);
        $results = is_array($attributes['last_analysis_results'] ?? null) ? $attributes['last_analysis_results'] : [];

        $threats = [];
        if ($maliciousCount > 0) {
            foreach ($results as $engine => $detail) {
                if (is_array($detail) && ($detail['category'] ?? '') === 'malicious') {
                    $label = (string) ($detail['result'] ?? 'malicious');
                    $threats[] = sprintf('%s: %s', $engine, $label);
                    if (count($threats) >= 10) {
                        break;
                    }
                }
            }

            if (empty($threats)) {
                $threats[] = sprintf('VirusTotal flagged by %d engine(s)', $maliciousCount);
            }
        }

        return ScanResult::create(
            $this->getName(),
            $filePath,
            $maliciousCount > 0,
            $threats,
            $executionTime,
            [
                'sha256' => $sha256,
                'malicious_count' => $maliciousCount,
                'stats' => $stats,
            ]
        );
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function queryApi(string $sha256): array
    {
        if ($this->httpClient !== null) {
            return ($this->httpClient)(self::API_BASE_URL . $sha256, $this->apiKey);
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "x-apikey: {$this->apiKey}\r\nAccept: application/json\r\n",
                'timeout' => $this->timeout,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents(self::API_BASE_URL . $sha256, false, $context);
        if ($body === false) {
            throw new \RuntimeException('Failed to query VirusTotal API');
        }

        $statusCode = 0;
        /** @var array<int, string> $http_response_header */
        if (!empty($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $m) === 1) {
            $statusCode = (int) $m[1];
        }

        return [$statusCode, $body];
    }
}
