<?php

namespace App\Domain\Scan;

use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;

class ScanFileRequest
{
    #[Assert\NotNull(message: 'Please upload a file.')]
    #[Assert\File(
        maxSize: '100M',
        maxSizeMessage: 'The file is too large ({{ size }} {{ suffix }}). Maximum allowed size is {{ limit }} {{ suffix }}.'
    )]
    private ?UploadedFile $file = null;

    /**
     * @var string[]
     */
    #[Assert\NotBlank(message: 'Please select at least one scanner.')]
    #[Assert\Count(
        min: 1,
        minMessage: 'Please select at least one scanner.'
    )]
    private array $scanners = [];

    public function getFile(): ?UploadedFile
    {
        return $this->file;
    }

    public function setFile(?UploadedFile $file): self
    {
        $this->file = $file;
        return $this;
    }

    /**
     * @return string[]
     */
    public function getScanners(): array
    {
        return $this->scanners;
    }

    /**
     * @param string[] $scanners
     */
    public function setScanners(array $scanners): self
    {
        $this->scanners = $scanners;
        return $this;
    }
}
