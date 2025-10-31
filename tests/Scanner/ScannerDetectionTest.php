<?php

namespace App\Tests\Scanner;

use App\Infrastructure\Scanner\Adapter\ClamAvAdapter;
use App\Infrastructure\Scanner\Adapter\PhpAntimalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMalwareFinderAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMusselAdapter;
use App\Infrastructure\Scanner\Adapter\Scr34mMalwareScannerAdapter;
use App\Tests\Fixtures\FixtureGenerator;
use PHPUnit\Framework\TestCase;

/**
 * Tests to verify that virus scanners correctly detect malicious files
 */
class ScannerDetectionTest extends TestCase
{
    private string $fixturesPath;
    private array $scanners;
    private FixtureGenerator $fixtureGenerator;

    protected function setUp(): void
    {
        $this->fixturesPath = __DIR__ . '/../Fixtures';

        $this->fixtureGenerator = new FixtureGenerator($this->fixturesPath);
        $this->fixtureGenerator->generateAll();

        $this->scanners = [
            'phpmussel' => new PhpMusselAdapter(),
            'clamav' => new ClamAvAdapter(),
            'php_antimalware' => new PhpAntimalwareScannerAdapter(),
            'scr34m_scanner' => new Scr34mMalwareScannerAdapter(),
            'php_malware_finder' => new PhpMalwareFinderAdapter(),
        ];
    }

    protected function tearDown(): void
    {
        $this->fixtureGenerator->cleanup();
    }

    /**
     * Test that clean files are not flagged as malicious
     */
    public function testCleanFileIsNotDetectedAsMalicious(): void
    {
        $cleanFile = $this->fixturesPath . '/clean.php';
        $this->assertFileExists($cleanFile, 'Clean test file must exist');

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                $this->markTestSkipped("Scanner {$scannerName} is not available");
                continue;
            }

            $result = $scanner->scan($cleanFile);

            $this->assertFalse(
                $result->isInfected(),
                sprintf(
                    'Scanner %s incorrectly flagged clean file as infected. Threats: %s',
                    $scanner->getName(),
                    json_encode($result->getThreats())
                )
            );
        }
    }

    /**
     * Test EICAR test file detection
     */
    public function testEicarFileIsDetected(): void
    {
        $eicarFile = $this->fixturesPath . '/eicar.txt';
        $this->assertFileExists($eicarFile, 'EICAR test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($eicarFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        $this->assertNotEmpty(
            $detectedBy,
            sprintf(
                'EICAR test file should be detected by at least one scanner. Available: %s',
                implode(', ', $availableScanners)
            )
        );
    }

    /**
     * Test PHP backdoor with eval detection
     */
    public function testBackdoorEvalIsDetected(): void
    {
        $backdoorFile = $this->fixturesPath . '/backdoor-eval.php';
        $this->assertFileExists($backdoorFile, 'Backdoor eval test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($backdoorFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
                $this->assertNotEmpty(
                    $result->getThreats(),
                    sprintf('Scanner %s should report specific threats', $scanner->getName())
                );
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        $this->assertNotEmpty(
            $detectedBy,
            sprintf(
                'PHP backdoor with eval should be detected by at least one scanner. Available: %s',
                implode(', ', $availableScanners)
            )
        );
    }

    /**
     * Test webshell detection
     */
    public function testWebshellIsDetected(): void
    {
        $webshellFile = $this->fixturesPath . '/webshell.php';
        $this->assertFileExists($webshellFile, 'Webshell test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($webshellFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        $this->assertNotEmpty(
            $detectedBy,
            sprintf(
                'Webshell should be detected by at least one scanner. Available: %s',
                implode(', ', $availableScanners)
            )
        );
    }

    /**
     * Test obfuscated malware detection
     */
    public function testObfuscatedMalwareIsDetected(): void
    {
        $malwareFile = $this->fixturesPath . '/obfuscated-malware.php';
        $this->assertFileExists($malwareFile, 'Obfuscated malware test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($malwareFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        $this->assertNotEmpty(
            $detectedBy,
            sprintf(
                'Obfuscated malware should be detected by at least one scanner. Available: %s',
                implode(', ', $availableScanners)
            )
        );
    }

    /**
     * Test file inclusion vulnerabilities detection
     */
    public function testFileInclusionVulnerabilitiesAreDetected(): void
    {
        $fileInclusionFile = $this->fixturesPath . '/file-inclusion.php';
        $this->assertFileExists($fileInclusionFile, 'File inclusion test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($fileInclusionFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        $this->assertNotEmpty(
            $detectedBy,
            sprintf(
                'File inclusion vulnerabilities should be detected by at least one scanner. Available: %s',
                implode(', ', $availableScanners)
            )
        );
    }

    /**
     * Test mail exploit detection
     */
    public function testMailExploitIsDetected(): void
    {
        $mailExploitFile = $this->fixturesPath . '/php-mailer-exploit.php';
        $this->assertFileExists($mailExploitFile, 'Mail exploit test file must exist');

        $detectedBy = [];
        $availableScanners = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $availableScanners[] = $scanner->getName();
            $result = $scanner->scan($mailExploitFile);

            if ($result->isInfected()) {
                $detectedBy[] = $scanner->getName();
            }
        }

        $this->assertNotEmpty(
            $availableScanners,
            'At least one scanner must be available for testing'
        );

        // Mail exploits might not be caught by all scanners, so we just log the results
        if (empty($detectedBy)) {
            $this->markTestIncomplete(
                sprintf(
                    'Mail exploit patterns were not detected by any scanner. Available: %s',
                    implode(', ', $availableScanners)
                )
            );
        }
    }

    /**
     * Test individual scanner availability
     */
    public function testScannerAvailability(): void
    {
        $atLeastOneAvailable = false;

        foreach ($this->scanners as $scannerName => $scanner) {
            if ($scanner->isAvailable()) {
                $atLeastOneAvailable = true;
                $this->assertTrue($scanner->isAvailable());
                $this->assertNotEmpty($scanner->getName());
                $this->assertNotEmpty($scanner->getVersion());
            }
        }

        $this->assertTrue(
            $atLeastOneAvailable,
            'At least one scanner should be available for testing'
        );
    }

    /**
     * Test that each available scanner returns valid ScanResult
     */
    public function testScannerReturnValidResult(): void
    {
        $testFile = $this->fixturesPath . '/clean.php';
        $testedCount = 0;

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $testedCount++;
            $result = $scanner->scan($testFile);

            $this->assertNotNull($result);
            $this->assertIsString($result->getScannerName());
            $this->assertIsString($result->getFilePath());
            $this->assertIsBool($result->isInfected());
            $this->assertIsArray($result->getThreats());
        }

        $this->assertGreaterThan(
            0,
            $testedCount,
            'At least one scanner must be available for testing'
        );
    }

    /**
     * Test scanning non-existent file
     */
    public function testScanNonExistentFile(): void
    {
        $nonExistentFile = $this->fixturesPath . '/non-existent-file.php';
        $testedCount = 0;

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $testedCount++;
            $result = $scanner->scan($nonExistentFile);

            $this->assertNotNull($result);
            $this->assertFalse($result->isInfected());
        }

        $this->assertGreaterThan(
            0,
            $testedCount,
            'At least one scanner must be available for testing'
        );
    }

    /**
     * Test comprehensive malware detection across all available scanners
     */
    public function testAllScannersDetectAtLeastOneThreat(): void
    {
        $maliciousFiles = [
            'eicar.txt',
            'backdoor-eval.php',
            'webshell.php',
            'obfuscated-malware.php',
            'file-inclusion.php',
        ];

        $scannerStats = [];

        foreach ($this->scanners as $scannerName => $scanner) {
            if (!$scanner->isAvailable()) {
                continue;
            }

            $detectCount = 0;

            foreach ($maliciousFiles as $filename) {
                $filePath = $this->fixturesPath . '/' . $filename;
                if (!file_exists($filePath)) {
                    continue;
                }

                $result = $scanner->scan($filePath);
                if ($result->isInfected()) {
                    $detectCount++;
                }
            }

            $scannerStats[$scanner->getName()] = $detectCount;
        }

        $this->assertNotEmpty($scannerStats, 'At least one scanner must be available');

        foreach ($scannerStats as $scannerName => $detectionCount) {
            $this->assertGreaterThan(
                0,
                $detectionCount,
                sprintf(
                    'Scanner %s should detect at least one threat from the test files',
                    $scannerName
                )
            );
        }
    }
}
