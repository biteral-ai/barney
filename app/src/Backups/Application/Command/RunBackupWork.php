<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Shared\Application\Bus\QuickWork;

/**
 * Backups, Application: make a backup now (BackupRun), on the quick worker, out of any page's way
 * and outside any transaction.
 */
final readonly class RunBackupWork implements QuickWork
{
}
