<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Backups, Application: whether backups run, how often (`hourly`, `daily`, `weekly`) and how many
 * of the newest to keep (null: all).
 */
final readonly class PlanBackupsCommand implements Command
{
	public function __construct(
		public bool $enabled,
		public string $frequency,
		public ?int $keep,
	) {
	}
}
