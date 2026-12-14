<?php

namespace App\Tests\Unit;

use App\Infrastructure\Storage\FileUploadHandler;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class FileUploadHandlerTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/virwex_upload_test_' . uniqid();
        mkdir($this->projectDir, 0750, true);
    }

    protected function tearDown(): void
    {
        $tempDir = $this->projectDir . '/var/temp';
        if (is_dir($tempDir)) {
            foreach (glob($tempDir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($tempDir);
        }
        @rmdir($this->projectDir . '/var');
        @rmdir($this->projectDir);
    }

    public function testHandleUploadSanitizesFilenameSetsPermissionsAndCleansUp(): void
    {
        $sourceFile = $this->projectDir . '/source.txt';
        file_put_contents($sourceFile, 'test upload content');

        $uploadedFile = new UploadedFile($sourceFile, '../../weird name$!.php', 'text/plain', null, true);
        $handler = new FileUploadHandler($this->projectDir);

        $storedPath = $handler->handleUpload($uploadedFile);

        $this->assertFileExists($storedPath);
        $this->assertStringStartsWith($handler->getUploadDir() . '/', $storedPath);
        $this->assertStringNotContainsString('..', basename($storedPath));
        $this->assertSame(0640, fileperms($storedPath) & 0777);

        $handler->cleanup($storedPath);
        $this->assertFileDoesNotExist($storedPath);
    }
}
