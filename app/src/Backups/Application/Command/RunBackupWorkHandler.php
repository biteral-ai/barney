<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Backups\Application\BackupRun;
use App\Shared\Application\Bus\AsWorkHandler;

/**
 * Backups, Application: does RunBackupWork. The outcome is kept on the plan (BackupRun), which the
 * settings screen shows.
 */
#[AsWorkHandler]
final readonly class RunBackupWorkHandler
{
	public function __construct(private BackupRun $backup)
	{
	}

	public function __invoke(RunBackupWork $work): void
	{
		$this->backup->run();
	}
}
