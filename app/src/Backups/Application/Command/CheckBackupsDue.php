<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Backups, Application: sent every five minutes by the backups schedule; backs up when the plan
 * says one is due.
 */
final readonly class CheckBackupsDue implements Command
{
}
