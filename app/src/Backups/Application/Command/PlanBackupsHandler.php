<?php

declare(strict_types=1);

namespace App\Backups\Application\Command;

use App\Backups\Domain\Plan\BackupPlanRepository;
use App\Backups\Domain\Plan\Frequency;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Backups, Application: handles PlanBackupsCommand.
 */
#[AsCommandHandler]
final readonly class PlanBackupsHandler
{
	public function __construct(private BackupPlanRepository $plans)
	{
	}

	/**
	 * @throws \InvalidArgumentException when a value is not valid, or backups are turned on without
	 *                                   a passphrase
	 * @throws \ValueError               when the frequency is unknown
	 */
	public function __invoke(PlanBackupsCommand $command): void
	{
		$plan = $this->plans->get();
		$plan->plan($command->enabled, Frequency::from($command->frequency), $command->keep);
		$this->plans->save($plan);
	}
}
