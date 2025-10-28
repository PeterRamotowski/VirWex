<?php
// Script to check if all scanners are available

require __DIR__ . '/../vendor/autoload.php';

use App\Infrastructure\Scanner\Adapter\PhpAntimalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMalwareFinderAdapter;
use App\Infrastructure\Scanner\Adapter\Scr34mMalwareScannerAdapter;
use App\Infrastructure\Scanner\Adapter\PhpMusselAdapter;
use App\Infrastructure\Scanner\Adapter\ClamAvAdapter;

echo "=== Checking Scanner Availability ===\n\n";

$scanners = [
    new PhpAntimalwareScannerAdapter(),
    new PhpMalwareFinderAdapter(),
    new Scr34mMalwareScannerAdapter(),
    new PhpMusselAdapter(),
    new ClamAvAdapter(),
];

$availableCount = 0;
$totalCount = count($scanners);

foreach ($scanners as $scanner) {
    $name = $scanner->getName();
    $isAvailable = $scanner->isAvailable();
    $version = $scanner->getVersion();
    
    echo "Scanner: {$name}\n";
    echo "Status: " . ($isAvailable ? "AVAILABLE" : "NOT AVAILABLE") . "\n";
    echo "Version: {$version}\n";
    
    if ($isAvailable) {
        $availableCount++;
    }
    
    echo "\n";
}

echo "=== Summary ===\n";
echo "Available: {$availableCount}/{$totalCount}\n";
echo "Missing: " . ($totalCount - $availableCount) . "\n";

exit($availableCount < $totalCount ? 1 : 0);
