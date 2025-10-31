<?php

namespace App\Tests\Scanner;

use App\Infrastructure\Scanner\ScannerContext;
use App\Infrastructure\Scanner\ScannerFactory;
use App\Tests\Fixtures\FixtureGenerator;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Integration tests for multiple scanners working together
 */
class ScannerIntegrationTest extends TestCase
{
    private string $fixturesPath;
    private ScannerContext $scannerContext;
    private ScannerFactory $scannerFactory;
    private FixtureGenerator $fixtureGenerator;

    protected function setUp(): void
    {
        $this->fixturesPath = __DIR__ . '/../Fixtures';

        $this->fixtureGenerator = new FixtureGenerator($this->fixturesPath);
        $this->fixtureGenerator->generateAll();

        $this->scannerFactory = $this->createScannerFactory();
        $this->scannerContext = new ScannerContext($this->scannerFactory, new NullLogger());
    }

    protected function tearDown(): void
    {
        $this->fixtureGenerator->cleanup();
    }

    /**
     * Test that multiple scanners can scan the same file
     */
    public function testMultipleScannersCanScanSameFile(): void
    {
        $testFile = $this->fixturesPath . '/backdoor-eval.php';
        $this->assertFileExists($testFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        $results = $this->scannerContext->scanTarget(
            $testFile,
            array_keys($availableScanners)
        );

        $this->assertIsArray($results);
        $this->assertNotEmpty($results);
        $this->assertArrayHasKey($testFile, $results);

        $fileResults = $results[$testFile];
        $this->assertIsArray($fileResults);
        $this->assertNotEmpty($fileResults);

        foreach ($fileResults as $result) {
            $this->assertNotNull($result);
            $this->assertIsString($result->getScannerName());
            $this->assertIsString($result->getFilePath());
        }
    }

    /**
     * Test aggregation of results from multiple scanners
     */
    public function testResultAggregationFromMultipleScanners(): void
    {
        $maliciousFile = $this->fixturesPath . '/webshell.php';
        $this->assertFileExists($maliciousFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (count($availableScanners) < 2) {
            $this->markTestSkipped('At least 2 scanners required for this test');
        }

        $results = $this->scannerContext->scanTarget(
            $maliciousFile,
            array_keys($availableScanners)
        );

        $this->assertIsArray($results);
        $this->assertArrayHasKey($maliciousFile, $results);

        $fileResults = $results[$maliciousFile];
        $this->assertIsArray($fileResults);
        $this->assertGreaterThanOrEqual(2, count($fileResults));

        $detectionsCount = 0;
        $allThreats = [];

        foreach ($fileResults as $result) {
            if ($result->isInfected()) {
                $detectionsCount++;
                $allThreats = array_merge($allThreats, $result->getThreats());
            }
        }

        $this->assertGreaterThan(
            0,
            $detectionsCount,
            'At least one scanner should detect the malicious file'
        );

        $this->assertNotEmpty(
            $allThreats,
            'Detected threats should be reported'
        );
    }

    /**
     * Test scanning multiple files with multiple scanners
     */
    public function testScanningMultipleFilesWithMultipleScanners(): void
    {
        $testFiles = [
            $this->fixturesPath . '/clean.php',
            $this->fixturesPath . '/backdoor-eval.php',
        ];

        foreach ($testFiles as $file) {
            $this->assertFileExists($file);
        }

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        $allResults = $this->scannerContext->scanTargets(
            $testFiles,
            array_keys($availableScanners)
        );

        $this->assertIsArray($allResults);
        $this->assertCount(2, $allResults);

        // Verify clean file results
        $cleanFileResults = $allResults[$testFiles[0]] ?? [];
        $this->assertNotEmpty($cleanFileResults);

        // Verify malicious file results
        $maliciousFileResults = $allResults[$testFiles[1]] ?? [];
        $this->assertNotEmpty($maliciousFileResults);

        $detectedMalicious = false;
        foreach ($maliciousFileResults as $result) {
            if ($result->isInfected()) {
                $detectedMalicious = true;
                break;
            }
        }

        $this->assertTrue(
            $detectedMalicious,
            'At least one scanner should detect the malicious file'
        );
    }

    /**
     * Test that scanner context returns all available scanners
     */
    public function testGetAvailableScanners(): void
    {
        $availableScanners = $this->scannerContext->getAvailableScanners();

        $this->assertIsArray($availableScanners);
        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner should be available in the test environment'
        );

        foreach ($availableScanners as $type => $scanner) {
            $this->assertIsString($type);
            $this->assertTrue($scanner->isAvailable());
            $this->assertNotEmpty($scanner->getName());
        }
    }

    /**
     * Test scanning with specific scanner selection
     */
    public function testScanningWithSpecificScanners(): void
    {
        $testFile = $this->fixturesPath . '/eicar.txt';
        $this->assertFileExists($testFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        $scannerTypes = array_keys($availableScanners);
        $selectedScanner = [$scannerTypes[0]];

        $results = $this->scannerContext->scanTarget(
            $testFile,
            $selectedScanner
        );

        $this->assertIsArray($results);
        $this->assertArrayHasKey($testFile, $results);

        $fileResults = $results[$testFile];
        $this->assertIsArray($fileResults);
        $this->assertCount(1, $fileResults);
        $this->assertEquals($availableScanners[$scannerTypes[0]]->getName(), $fileResults[0]->getScannerName());
    }

    /**
     * Test that detection results include metadata
     */
    public function testDetectionResultsIncludeMetadata(): void
    {
        $testFile = $this->fixturesPath . '/webshell.php';
        $this->assertFileExists($testFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        $results = $this->scannerContext->scanTarget(
            $testFile,
            array_keys($availableScanners)
        );

        $this->assertArrayHasKey($testFile, $results);
        $fileResults = $results[$testFile];

        foreach ($fileResults as $result) {
            $this->assertNotNull($result);

            $metadata = $result->getMetadata();
            $this->assertIsArray($metadata);

            if ($result->isInfected()) {
                $threats = $result->getThreats();
                $this->assertIsArray($threats);
                $this->assertNotEmpty($threats, 'Infected files should have threat details');
            }
        }
    }

    /**
     * Test scanning empty or invalid files
     */
    public function testScanningInvalidFiles(): void
    {
        $invalidFile = $this->fixturesPath . '/non-existent.php';

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        try {
            $results = $this->scannerContext->scanTarget(
                $invalidFile,
                array_keys($availableScanners)
            );

            $this->assertIsArray($results);

            // If results exist, they should not be marked as infected
            if (!empty($results) && isset($results[$invalidFile])) {
                $fileResults = $results[$invalidFile];
                foreach ($fileResults as $result) {
                    $this->assertNotNull($result);
                    $this->assertFalse($result->isInfected());
                }
            }
        } catch (\RuntimeException $e) {
            // It's acceptable for scanners to throw exception for non-existent files
            $this->assertTrue(true, 'Scanner gracefully handled invalid file with exception');
        }
    }

    /**
     * Test consensus detection (when multiple scanners agree)
     */
    public function testConsensusDetection(): void
    {
        $obviousMalwareFile = $this->fixturesPath . '/eicar.txt';
        $this->assertFileExists($obviousMalwareFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (count($availableScanners) < 2) {
            $this->markTestSkipped('At least 2 scanners required for consensus test');
        }

        $results = $this->scannerContext->scanTarget(
            $obviousMalwareFile,
            array_keys($availableScanners)
        );

        $this->assertArrayHasKey($obviousMalwareFile, $results);
        $fileResults = $results[$obviousMalwareFile];

        $detectionCount = 0;
        $totalScanners = count($fileResults);

        foreach ($fileResults as $result) {
            if ($result->isInfected()) {
                $detectionCount++;
            }
        }

        // For EICAR, at least one scanner should detect it
        $this->assertGreaterThan(
            0,
            $detectionCount,
            sprintf(
                'EICAR should be detected by at least one scanner. Detection rate: %d/%d',
                $detectionCount,
                $totalScanners
            )
        );

        // Log detection rate for information
        $detectionRate = $detectionCount / $totalScanners;
        $this->addToAssertionCount(1);
        if ($detectionRate < 0.5) {
            trigger_error(
                sprintf(
                    'Info: EICAR detection rate is %.1f%% (%d/%d). Consider reviewing scanner configurations.',
                    $detectionRate * 100,
                    $detectionCount,
                    $totalScanners
                ),
                E_USER_NOTICE
            );
        }
    }

    /**
     * Test performance - scanning should complete in reasonable time
     */
    public function testScanningPerformance(): void
    {
        $testFile = $this->fixturesPath . '/clean.php';
        $this->assertFileExists($testFile);

        $availableScanners = $this->scannerFactory->getAvailableScanners();

        if (empty($availableScanners)) {
            $this->markTestSkipped('No scanners available for testing');
        }

        $startTime = microtime(true);

        $results = $this->scannerContext->scanTarget(
            $testFile,
            array_keys($availableScanners)
        );

        $endTime = microtime(true);
        $executionTime = $endTime - $startTime;

        $this->assertIsArray($results);
        $this->assertArrayHasKey($testFile, $results);
        $this->assertNotEmpty($results[$testFile]);

        // Scanning should complete within reasonable time (30 seconds for all scanners)
        $this->assertLessThan(
            30.0,
            $executionTime,
            sprintf('Scanning took too long: %.2f seconds', $executionTime)
        );
    }

    /**
     * Helper method to create ScannerFactory with all adapters
     */
    private function createScannerFactory(): ScannerFactory
    {
        return new ScannerFactory(
            new \App\Infrastructure\Scanner\Adapter\PhpMalwareFinderAdapter(),
            new \App\Infrastructure\Scanner\Adapter\Scr34mMalwareScannerAdapter(),
            new \App\Infrastructure\Scanner\Adapter\PhpMusselAdapter(),
            new \App\Infrastructure\Scanner\Adapter\ClamAvAdapter(),
            new \App\Infrastructure\Scanner\Adapter\PhpAntimalwareScannerAdapter()
        );
    }
}
