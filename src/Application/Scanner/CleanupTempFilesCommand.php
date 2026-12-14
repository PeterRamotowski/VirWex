<?php

namespace App\Application\Scanner;

use App\Infrastructure\Storage\FileUploadHandler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'scanner:cleanup-temp',
    description: 'Remove orphaned temporary scan files older than a given age'
)]
class CleanupTempFilesCommand extends Command
{
    public function __construct(
        private FileUploadHandler $fileUploadHandler
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('max-age', 'm', InputOption::VALUE_OPTIONAL, 'Maximum file age in seconds before removal', '3600')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show which files would be removed without deleting them');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $maxAge = max(0, (int) $input->getOption('max-age'));
        $dryRun = (bool) $input->getOption('dry-run');
        $uploadDir = $this->fileUploadHandler->getUploadDir();

        if (!is_dir($uploadDir)) {
            $io->info(sprintf('Temp directory does not exist: %s', $uploadDir));
            return Command::SUCCESS;
        }

        $cutoff = time() - $maxAge;
        $removed = 0;
        $iterator = new \DirectoryIterator($uploadDir);

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDot() || !$fileInfo->isFile()) {
                continue;
            }

            if ($fileInfo->getMTime() > $cutoff) {
                continue;
            }

            $filePath = $fileInfo->getPathname();
            if ($dryRun) {
                $io->text(sprintf('[dry-run] Would remove: %s', $filePath));
            } else {
                $this->fileUploadHandler->cleanup($filePath);
            }
            $removed++;
        }

        $io->success(sprintf(
            '%s %d orphaned temporary file(s) older than %d seconds.',
            $dryRun ? 'Found' : 'Removed',
            $removed,
            $maxAge
        ));

        return Command::SUCCESS;
    }
}
