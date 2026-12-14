<?php

namespace App\Tests\Unit;

use App\Application\Scanner\ScanReportExporter;
use PHPUnit\Framework\TestCase;

class ScanReportExporterTest extends TestCase
{
    public function testToJsonEncodesScanStatus(): void
    {
        $exporter = new ScanReportExporter();
        $payload = [
            'scan_id' => 'scan_123',
            'status' => 'completed',
            'original_filename' => 'evil.php',
            'sha256' => str_repeat('a', 64),
            'results' => [],
        ];

        $json = $exporter->toJson($payload);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('scan_123', $decoded['scan_id']);
        $this->assertSame('completed', $decoded['status']);
    }

    public function testToSarifIncludesDetectedThreats(): void
    {
        $exporter = new ScanReportExporter();
        $payload = [
            'scan_id' => 'scan_456',
            'status' => 'completed',
            'original_filename' => 'webshell.php',
            'sha256' => str_repeat('b', 64),
            'results' => [
                '/var/temp/webshell.php' => [
                    [
                        'scanner_name' => 'ClamAV',
                        'is_infected' => true,
                        'threats' => ['Php.Trojan.Webshell'],
                    ],
                    [
                        'scanner_name' => 'phpMussel',
                        'is_infected' => false,
                        'threats' => [],
                    ],
                ],
            ],
        ];

        $sarifJson = $exporter->toSarif($payload);
        $sarif = json_decode($sarifJson, true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('2.1.0', $sarif['version']);
        $this->assertSame('VirWex', $sarif['runs'][0]['tool']['driver']['name']);
        $this->assertCount(1, $sarif['runs'][0]['results']);
        $this->assertSame('VIRWEX/ClamAV', $sarif['runs'][0]['results'][0]['ruleId']);
        $this->assertSame(
            'webshell.php',
            $sarif['runs'][0]['results'][0]['locations'][0]['physicalLocation']['artifactLocation']['uri']
        );
    }
}
