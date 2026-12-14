<?php

namespace App\Application\Scanner;

/**
 * Exports completed scan results to JSON and SARIF 2.1.0 formats
 */
class ScanReportExporter
{
    public function toJson(array $scanStatus): string
    {
        return json_encode($scanStatus, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function toSarif(array $scanStatus): string
    {
        $rules = [];
        $sarifResults = [];
        $originalFilename = (string) ($scanStatus['original_filename'] ?? 'unknown');
        $rawResults = is_array($scanStatus['results'] ?? null) ? $scanStatus['results'] : [];

        foreach ($rawResults as $targetResults) {
            if (!is_array($targetResults)) {
                continue;
            }

            foreach ($targetResults as $scannerResult) {
                if (!is_array($scannerResult) || empty($scannerResult['is_infected'])) {
                    continue;
                }

                $scannerName = (string) ($scannerResult['scanner_name'] ?? 'unknown');
                $threats = is_array($scannerResult['threats'] ?? null) ? $scannerResult['threats'] : [];

                foreach ($threats as $threat) {
                    $threatText = is_string($threat) ? $threat : (string) json_encode($threat);
                    $ruleId = 'VIRWEX/' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $scannerName);

                    if (!isset($rules[$ruleId])) {
                        $rules[$ruleId] = [
                            'id' => $ruleId,
                            'name' => $scannerName,
                            'shortDescription' => [
                                'text' => sprintf('Malware detection by %s', $scannerName),
                            ],
                        ];
                    }

                    $sarifResults[] = [
                        'ruleId' => $ruleId,
                        'level' => 'error',
                        'message' => [
                            'text' => sprintf('[%s] %s', $scannerName, $threatText),
                        ],
                        'locations' => [
                            [
                                'physicalLocation' => [
                                    'artifactLocation' => [
                                        'uri' => $originalFilename,
                                    ],
                                ],
                            ],
                        ],
                    ];
                }
            }
        }

        $sarif = [
            '$schema' => 'https://json.schemastore.org/sarif-2.1.0.json',
            'version' => '2.1.0',
            'runs' => [
                [
                    'tool' => [
                        'driver' => [
                            'name' => 'VirWex',
                            'informationUri' => 'https://github.com/PeterRamotowski/VirWex',
                            'rules' => array_values($rules),
                        ],
                    ],
                    'results' => $sarifResults,
                    'properties' => [
                        'scan_id' => $scanStatus['scan_id'] ?? null,
                        'sha256' => $scanStatus['sha256'] ?? null,
                        'status' => $scanStatus['status'] ?? null,
                    ],
                ],
            ],
        ];

        return json_encode($sarif, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
