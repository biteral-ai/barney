<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Backups, Application: backs the installation up now into the bucket's `backups` folder, then
 * removes the oldest beyond what the plan keeps. Answers with a BackupOutcome; a backup that fails
 * is recorded as failed on the plan, with why, and answered as such (never thrown).
 */
final readonly class RunBackupCommand implements Command
{
}
