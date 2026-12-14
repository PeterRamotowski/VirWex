<?php

namespace App\Infrastructure\Storage;

use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Handles file upload and temporary file storage
 */
class FileUploadHandler
{
    private string $uploadDir;

    public function __construct(string $projectDir)
    {
        $this->uploadDir = $projectDir . '/var/temp';
    }

    public function handleUpload(UploadedFile $uploadedFile): string
    {
        $this->ensureUploadDirectoryExists();

        $tempFileName = $this->generateSafeFilename($uploadedFile->getClientOriginalName());
        $movedFile = $uploadedFile->move($this->uploadDir, $tempFileName);
        $tempFilePath = $movedFile->getPathname();

        chmod($tempFilePath, 0640);

        $this->validateFile($tempFilePath);

        return $tempFilePath;
    }

    public function cleanup(string $filePath): void
    {
        if (file_exists($filePath)) {
            @unlink($filePath);
        }
    }

    private function ensureUploadDirectoryExists(): void
    {
        if (!is_dir($this->uploadDir)) {
            mkdir($this->uploadDir, 0750, true);
        }
    }

    private function generateSafeFilename(string $originalName): string
    {
        $sanitizedName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $originalName);
        return uniqid() . '_' . $sanitizedName;
    }

    private function validateFile(string $filePath): void
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException('Uploaded file is not accessible for scanning');
        }
    }

    public function getUploadDir(): string
    {
        return $this->uploadDir;
    }
}
