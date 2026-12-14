<?php

namespace App\Infrastructure\Scanner;

use App\Infrastructure\Scanner\ScannerContext;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class ScanStatusRepository
{
    private const CACHE_TTL = 3600;
    private const HASH_CACHE_TTL = 1800;
    private const STATUS_KEY_PREFIX = 'scan_status_';
    private const RESULT_KEY_PREFIX = 'scan_result_';
    private const HASH_KEY_PREFIX = 'scan_hash_';

    public function __construct(
        private CacheInterface $cache,
        private ScannerContext $scannerContext
    ) {}

    /**
     * Initialize a new scan status in cache
     */
    public function initializeScanStatus(
        string $scanId,
        string $originalFilename,
        int $totalScanners = 1,
        ?string $sha256 = null
    ): void {
        $cacheKey = self::STATUS_KEY_PREFIX . $scanId;
        $statusData = [
            'scan_id' => $scanId,
            'status' => 'queued',
            'original_filename' => $originalFilename,
            'sha256' => $sha256,
            'scanners_total' => $totalScanners,
            'scanners_completed' => 0,
            'scanners_failed' => 0,
            'scanners_processing' => 0,
            'created_at' => time(),
            'updated_at' => time(),
        ];

        $this->cache->delete($cacheKey);
        $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($statusData) {
            $item->expiresAfter(self::CACHE_TTL);
            $save = true;

            return $statusData;
        });
    }

    /**
     * Get the current status of a scan
     */
    public function getScanStatus(string $scanId): ?array
    {
        $cacheKey = self::STATUS_KEY_PREFIX . $scanId;

        return $this->cache->get($cacheKey, function () {
            return null;
        });
    }

    /**
     * Get individual scanner statuses for a scan
     */
    public function getIndividualScannerStatuses(string $scanId): array
    {
        $scannerTypes = $this->scannerContext->getScannerTypes();
        $statuses = [];

        foreach ($scannerTypes as $scannerType) {
            $cacheKey = self::RESULT_KEY_PREFIX . "{$scanId}_{$scannerType}";
            try {
                /** @var array<string, mixed>|null $scannerStatus */
                $scannerStatus = $this->cache->get($cacheKey, static function (): ?array {
                    return null;
                });

                if ($scannerStatus !== null) {
                    $statuses[$scannerType] = [
                        'status' => $scannerStatus['status'] ?? 'unknown',
                        'updated_at' => $scannerStatus['updated_at'] ?? null,
                    ];
                }
            } catch (\Exception $e) {
                // Silent fail for individual scanner status
            }
        }

        return $statuses;
    }

    /**
     * Update scan status
     */
    public function updateScanStatus(string $scanId, array $updates): void
    {
        $cacheKey = self::STATUS_KEY_PREFIX . $scanId;
        $currentStatus = $this->getScanStatus($scanId);

        if ($currentStatus === null) {
            return;
        }

        $updatedStatus = array_merge($currentStatus, $updates, [
            'updated_at' => time(),
        ]);

        $this->cache->delete($cacheKey);
        $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($updatedStatus) {
            $item->expiresAfter(self::CACHE_TTL);
            $save = true;

            return $updatedStatus;
        });
    }

    /**
     * Delete scan status from cache
     */
    public function deleteScanStatus(string $scanId): void
    {
        $cacheKey = self::STATUS_KEY_PREFIX . $scanId;
        $this->cache->delete($cacheKey);
    }

    /**
     * Update individual scanner status
     */
    public function updateScannerStatus(string $scanId, string $scannerType, string $status, array $data = []): void
    {
        $cacheKey = self::RESULT_KEY_PREFIX . "{$scanId}_{$scannerType}";
        $statusData = [
            'scanner_type' => $scannerType,
            'status' => $status,
            'updated_at' => time(),
        ];
        $statusData = array_merge($statusData, $data);

        $this->cache->delete($cacheKey);
        $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($statusData) {
            $item->expiresAfter(self::CACHE_TTL);
            $save = true;

            return $statusData;
        });
    }

    /**
     * Get all scanner statuses for a scan
     */
    public function getAllScannerStatuses(string $scanId): array
    {
        $scannerTypes = $this->scannerContext->getScannerTypes();
        $statuses = [];

        foreach ($scannerTypes as $scannerType) {
            $cacheKey = self::RESULT_KEY_PREFIX . "{$scanId}_{$scannerType}";
            try {
                /** @var array<string, mixed>|null $status */
                $status = $this->cache->get($cacheKey, static function (): ?array {
                    return null;
                });

                if ($status !== null) {
                    $statuses[$scannerType] = $status;
                }
            } catch (\Exception $e) {
                // Silent fail for individual scanner status
            }
        }

        return $statuses;
    }

    /**
     * Update overall scan status
     */
    public function updateOverallScanStatus(string $scanId, string $status, array $data = []): void
    {
        $cacheKey = self::STATUS_KEY_PREFIX . $scanId;
        $statusData = [
            'scan_id' => $scanId,
            'status' => $status,
            'updated_at' => time(),
        ];
        $statusData = array_merge($statusData, $data);

        $this->cache->delete($cacheKey);
        $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($statusData) {
            $item->expiresAfter(self::CACHE_TTL);
            $save = true;

            return $statusData;
        });
    }

    /**
     * Look up cached scan results by file SHA-256 hash and scanner set
     */
    public function getCachedScanByHash(string $sha256, array $scannerTypes): ?array
    {
        $cacheKey = $this->buildHashCacheKey($sha256, $scannerTypes);

        /** @var array<string, mixed>|null $cached */
        $cached = $this->cache->get($cacheKey, static function (): ?array {
            return null;
        });

        return $cached;
    }

    /**
     * Store scan results keyed by file SHA-256 hash and scanner set
     */
    public function cacheScanByHash(
        string $sha256,
        array $scannerTypes,
        array $results,
        int $completedCount,
        int $failedCount
    ): void {
        $cacheKey = $this->buildHashCacheKey($sha256, $scannerTypes);
        $payload = [
            'sha256' => $sha256,
            'results' => $results,
            'scanners_completed' => $completedCount,
            'scanners_failed' => $failedCount,
            'cached_at' => time(),
        ];

        $this->cache->delete($cacheKey);
        $this->cache->get($cacheKey, function (ItemInterface $item, bool &$save) use ($payload) {
            $item->expiresAfter(self::HASH_CACHE_TTL);
            $save = true;

            return $payload;
        });
    }

    private function buildHashCacheKey(string $sha256, array $scannerTypes): string
    {
        sort($scannerTypes);
        $scannersHash = md5(implode(',', $scannerTypes));

        return self::HASH_KEY_PREFIX . $sha256 . '_' . $scannersHash;
    }
}
