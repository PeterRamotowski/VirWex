<?php

namespace App\Tests\Unit;

use App\Infrastructure\Scanner\Adapter\DocumentAnalyzerAdapter;
use App\Infrastructure\Scanner\Adapter\MalwareBazaarAdapter;
use App\Infrastructure\Scanner\Adapter\TrivyAdapter;
use App\Infrastructure\Scanner\Adapter\VirusTotalAdapter;
use App\Infrastructure\Scanner\Adapter\YaraXAdapter;
use PHPUnit\Framework\TestCase;

class NewScannersAdapterTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/virwex_new_scanners_' . uniqid();
        mkdir($this->tempDir, 0750, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (glob($this->tempDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($this->tempDir);
        }
    }

    public function testYaraXParseJsonMatchesAndCleanOutput(): void
    {
        $adapter = new YaraXAdapter('/nonexistent/yr', '/nonexistent/rules.yar');

        $json = json_encode([
            'matches' => [
                ['rule' => 'PHP_Webshell_Generic', 'namespace' => 'default'],
                ['rule' => 'Malware_Backdoor', 'namespace' => 'forge'],
            ],
        ], JSON_THROW_ON_ERROR);

        $infected = $adapter->parseOutput($json, '', 0, '/tmp/evil.php', 0.05);
        $this->assertTrue($infected->isInfected());
        $this->assertSame(['PHP_Webshell_Generic', 'forge:Malware_Backdoor'], $infected->getThreats());

        $clean = $adapter->parseOutput('{"matches":[]}', '', 0, '/tmp/clean.php', 0.02);
        $this->assertFalse($clean->isInfected());
        $this->assertSame([], $clean->getThreats());
    }

    public function testTrivyParseSecretsAndVulnerabilities(): void
    {
        $adapter = new TrivyAdapter('/nonexistent/trivy');

        $json = json_encode([
            'Results' => [
                [
                    'Secrets' => [
                        [
                            'RuleID' => 'aws-access-key-id',
                            'Title' => 'AWS Access Key ID',
                            'Severity' => 'CRITICAL',
                        ],
                    ],
                    'Vulnerabilities' => [
                        [
                            'VulnerabilityID' => 'CVE-2025-1234',
                            'PkgName' => 'example-pkg',
                            'Severity' => 'HIGH',
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);

        $result = $adapter->parseOutput($json, '', 0, '/tmp/config.php', 0.1);
        $this->assertTrue($result->isInfected());
        $this->assertCount(2, $result->getThreats());
        $this->assertStringContainsString('AWS Access Key ID', $result->getThreats()[0]);
        $this->assertStringContainsString('CVE-2025-1234', $result->getThreats()[1]);
    }

    public function testDocumentAnalyzerFlagsSuspiciousPdfAndPassesCleanPdf(): void
    {
        $adapter = new DocumentAnalyzerAdapter('/nonexistent/mraptor');

        $maliciousPdf = $this->tempDir . '/evil.pdf';
        file_put_contents($maliciousPdf, "%PDF-1.7\n1 0 obj << /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF");

        $cleanPdf = $this->tempDir . '/clean.pdf';
        file_put_contents($cleanPdf, "%PDF-1.7\n1 0 obj << /Type /Catalog >> endobj\n%%EOF");

        $malResult = $adapter->scan($maliciousPdf);
        $this->assertTrue($malResult->isInfected());
        $this->assertNotEmpty($malResult->getThreats());

        $cleanResult = $adapter->scan($cleanPdf);
        $this->assertFalse($cleanResult->isInfected());
    }

    public function testMalwareBazaarLookupWithMockClient(): void
    {
        $disabled = new MalwareBazaarAdapter(false);
        $this->assertFalse($disabled->isAvailable());

        $sampleFile = $this->tempDir . '/sample.bin';
        file_put_contents($sampleFile, 'known malware sample');

        $infectedAdapter = new MalwareBazaarAdapter(
            true,
            '',
            5,
            static fn (): string => json_encode([
                'query_status' => 'ok',
                'data' => [
                    ['signature' => 'RedLineStealer', 'tags' => ['exe', 'stealer']],
                ],
            ], JSON_THROW_ON_ERROR)
        );
        $this->assertTrue($infectedAdapter->isAvailable());
        $infected = $infectedAdapter->scan($sampleFile);
        $this->assertTrue($infected->isInfected());
        $this->assertStringContainsString('RedLineStealer', $infected->getThreats()[0]);

        $cleanAdapter = new MalwareBazaarAdapter(
            true,
            '',
            5,
            static fn (): string => '{"query_status":"hash_not_found"}'
        );
        $clean = $cleanAdapter->scan($sampleFile);
        $this->assertFalse($clean->isInfected());
    }

    public function testVirusTotalLookupWithMockClient(): void
    {
        $disabled = new VirusTotalAdapter('');
        $this->assertFalse($disabled->isAvailable());

        $sampleFile = $this->tempDir . '/sample.bin';
        file_put_contents($sampleFile, 'virustotal sample');

        $infectedAdapter = new VirusTotalAdapter(
            'test-api-key',
            5,
            static fn (): array => [
                200,
                json_encode([
                    'data' => [
                        'attributes' => [
                            'last_analysis_stats' => ['malicious' => 2, 'undetected' => 60],
                            'last_analysis_results' => [
                                'ClamAV' => ['category' => 'malicious', 'result' => 'Trojan.PHP.Shell'],
                                'ESET' => ['category' => 'malicious', 'result' => 'PHP/WebShell.A'],
                            ],
                        ],
                    ],
                ], JSON_THROW_ON_ERROR),
            ]
        );
        $this->assertTrue($infectedAdapter->isAvailable());
        $infected = $infectedAdapter->scan($sampleFile);
        $this->assertTrue($infected->isInfected());
        $this->assertCount(2, $infected->getThreats());

        $cleanAdapter = new VirusTotalAdapter(
            'test-api-key',
            5,
            static fn (): array => [404, '{"error":{"code":"NotFoundError"}}']
        );
        $clean = $cleanAdapter->scan($sampleFile);
        $this->assertFalse($clean->isInfected());
    }
}
