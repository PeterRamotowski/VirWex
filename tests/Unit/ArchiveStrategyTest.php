<?php

namespace App\Tests\Unit;

use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScannerAdapterInterface;
use App\Infrastructure\Scanner\Strategy\ArchiveStrategy;
use PHPUnit\Framework\TestCase;

class ArchiveStrategyTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/virwex_archive_test_' . uniqid();
        mkdir($this->tempDir, 0750, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            $files = glob($this->tempDir . '/*') ?: [];
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($this->tempDir);
        }
    }

    public function testSupportsOnlyImplementedArchiveExtensions(): void
    {
        $strategy = new ArchiveStrategy();

        $zipFile = $this->tempDir . '/sample.zip';
        $rarFile = $this->tempDir . '/sample.rar';
        $sevenZipFile = $this->tempDir . '/sample.7z';
        $phpFile = $this->tempDir . '/sample.php';

        file_put_contents($zipFile, 'dummy');
        file_put_contents($rarFile, 'dummy');
        file_put_contents($sevenZipFile, 'dummy');
        file_put_contents($phpFile, '<?php echo 1;');

        $this->assertTrue($strategy->supportsTarget($zipFile));
        $this->assertFalse($strategy->supportsTarget($rarFile));
        $this->assertFalse($strategy->supportsTarget($sevenZipFile));
        $this->assertFalse($strategy->supportsTarget($phpFile));
    }

    public function testRejectsZipSlipPathTraversal(): void
    {
        $zipPath = $this->tempDir . '/zipslip.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE));
        $zip->addFromString('../escaped.php', '<?php eval($_GET["x"]);');
        $zip->close();

        $strategy = new ArchiveStrategy();
        $results = $strategy->execute([$this->createDummyScanner()], [$zipPath]);

        $this->assertArrayHasKey($zipPath, $results);
        $this->assertCount(1, $results[$zipPath]);
        $this->assertTrue($results[$zipPath][0]->hasError());
    }

    public function testRejectsZipExceedingMaxExtractedSize(): void
    {
        $zipPath = $this->tempDir . '/large.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE));
        $zip->addFromString('big.txt', str_repeat('A', 2048));
        $zip->close();

        $strategy = new ArchiveStrategy();
        $results = $strategy->execute([$this->createDummyScanner()], [$zipPath], ['max_extracted_size' => 1024]);

        $this->assertArrayHasKey($zipPath, $results);
        $this->assertCount(1, $results[$zipPath]);
        $this->assertTrue($results[$zipPath][0]->hasError());
    }

    public function testExtractsAndScansSafeZipArchive(): void
    {
        $zipPath = $this->tempDir . '/safe.zip';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE));
        $zip->addFromString('hello.php', '<?php echo "clean content";');
        $zip->close();

        $strategy = new ArchiveStrategy();
        $results = $strategy->execute([$this->createDummyScanner()], [$zipPath]);

        $this->assertArrayHasKey($zipPath, $results);
        $this->assertCount(1, $results[$zipPath]);
        $this->assertFalse($results[$zipPath][0]->hasError());
        $this->assertFalse($results[$zipPath][0]->isInfected());
    }

    private function createDummyScanner(): ScannerAdapterInterface
    {
        return new class implements ScannerAdapterInterface {
            public function scan(string $filePath): ScanResult
            {
                return ScanResult::create('DummyScanner', $filePath, false, [], 0.01);
            }

            public function getName(): string
            {
                return 'DummyScanner';
            }

            public function isAvailable(): bool
            {
                return true;
            }

            public function getVersion(): string
            {
                return '1.0.0';
            }
        };
    }
}
