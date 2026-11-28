<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

/**
 * Backups, Application: how a backup went.
 */
final readonly class BackupOutcome
{
	public function __construct(
		public bool $succeeded,
		public string $report,
		public ?string $backup = null,
	) {
	}
}
