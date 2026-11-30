<?php

declare(strict_types=1);

namespace App\Backups\Presentation\Console;

use App\Backups\Application\BackupRun;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Backups, Presentation: `barney:backups:run`, a backup now, as the settings screen's button.
 */
#[AsCommand(name: 'barney:backups:run', description: 'Back the installation up into its bucket now')]
final readonly class RunBackupConsoleCommand
{
	public function __construct(private BackupRun $backup)
	{
	}

	public function __invoke(SymfonyStyle $io): int
	{
		$outcome = $this->backup->run();
		if (!$outcome->succeeded) {
			$io->error($outcome->report);

			return Command::FAILURE;
		}
		$io->success($outcome->backup.': '.$outcome->report);

		return Command::SUCCESS;
	}
}
