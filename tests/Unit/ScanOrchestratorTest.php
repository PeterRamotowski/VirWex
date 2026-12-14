<?php

namespace App\Tests\Unit;

use App\Application\Scanner\ScanFileMessage;
use App\Application\Scanner\ScanOrchestrator;
use App\Domain\Scan\ScanResult;
use App\Infrastructure\Scanner\ScanStatusRepository;
use App\Infrastructure\Scanner\ScannerContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class ScanOrchestratorTest extends TestCase
{
    private string $tempFile;

    protected function setUp(): void
    {
        $this->tempFile = sys_get_temp_dir() . '/virwex_orch_test_' . uniqid() . '.php';
        file_put_contents($this->tempFile, '<?php echo "hello";');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->tempFile)) {
            @unlink($this->tempFile);
        }
    }

    public function testAsyncScanDispatchesMessagesAndReturnsCachedResultsOnRepeat(): void
    {
        $cache = new ArrayAdapter();
        $scannerContext = $this->createStub(ScannerContext::class);
        $statusRepo = new ScanStatusRepository($cache, $scannerContext);

        $dispatched = [];
        $bus = $this->createStub(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message) use (&$dispatched): Envelope {
            $dispatched[] = $message;
            return new Envelope($message);
        });

        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturn('/scanner/status/test');

        $orchestrator = new ScanOrchestrator($scannerContext, $bus, $statusRepo, $urlGenerator);

        // First scan: cache miss -> dispatches 2 messages
        $first = $orchestrator->executeAsyncScan($this->tempFile, 'hello.php', ['clamav', 'phpmussel'], ['clamav', 'phpmussel']);
        $this->assertSame('queued', $first['status']);
        $this->assertFalse($first['cached']);
        $this->assertCount(2, $dispatched);
        $this->assertInstanceOf(ScanFileMessage::class, $dispatched[0]);

        // Populate hash cache as if workers finished
        $sha256 = hash_file('sha256', $this->tempFile);
        $this->assertIsString($sha256);
        $statusRepo->cacheScanByHash($sha256, ['clamav', 'phpmussel'], [$this->tempFile => []], 2, 0);

        // Second scan of identical file: cache hit -> no new messages dispatched
        $second = $orchestrator->executeAsyncScan($this->tempFile, 'hello.php', ['clamav', 'phpmussel'], ['clamav', 'phpmussel']);
        $this->assertSame('completed', $second['status']);
        $this->assertTrue($second['cached']);
        $this->assertCount(2, $dispatched);
    }

    public function testSyncScanCachesResultBySha256(): void
    {
        $cache = new ArrayAdapter();
        $scannerContext = $this->createMock(ScannerContext::class);
        $scannerContext->expects($this->once())
            ->method('scanTarget')
            ->willReturn([
                $this->tempFile => [ScanResult::create('ClamAV', $this->tempFile, false, [], 0.01)],
            ]);

        $statusRepo = new ScanStatusRepository($cache, $scannerContext);
        $bus = $this->createStub(MessageBusInterface::class);
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);

        $orchestrator = new ScanOrchestrator($scannerContext, $bus, $statusRepo, $urlGenerator);

        $first = $orchestrator->executeSyncScan($this->tempFile, ['clamav'], 'hello.php');
        $this->assertFalse($first['cached']);

        // Second identical sync scan should hit cache and not invoke scanTarget() again
        $second = $orchestrator->executeSyncScan($this->tempFile, ['clamav'], 'hello.php');
        $this->assertTrue($second['cached']);
        $this->assertSame($first['sha256'], $second['sha256']);
    }
}
