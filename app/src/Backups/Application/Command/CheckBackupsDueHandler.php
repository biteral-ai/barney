<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Domain\Time\Clock;

/**
 * Backups, Application: handles CheckBackupsDue.
 */
#[AsCommandHandler]
final readonly class CheckBackupsDueHandler
{
	public function __construct(
		private BackupPlanRepository $plans,
		private CommandBus $commands,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckBackupsDue $command): void
	{
		if ($this->plans->get()->isDue($this->clock->now())) {
			$this->commands->dispatch(new RunBackupCommand());
		}
	}
}
