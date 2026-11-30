<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Backups, Application: handles CheckBackupsDue. A backup that is due is marked started and queued
 * (RunBackupWork) in one transaction, so the next check, five minutes later, does not queue it
 * again while it waits or runs.
 */
#[AsCommandHandler]
final readonly class CheckBackupsDueHandler
{
	public function __construct(
		private BackupPlanRepository $plans,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	public function __invoke(CheckBackupsDue $command): void
	{
		$plan = $this->plans->get();
		$now = $this->clock->now();
		if ($plan->isDue($now)) {
			$plan->started($now);
			$this->plans->save($plan);
			$this->work->queue(new RunBackupWork());
		}
	}
}
