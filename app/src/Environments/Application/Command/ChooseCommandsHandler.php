<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles ChooseCommandsCommand.
 */
#[AsCommandHandler]
final readonly class ChooseCommandsHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws \InvalidArgumentException a way the repository does not offer, or a command too long
	 */
	public function __invoke(ChooseCommandsCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->chooseCommands($command->from, $command->setupCommand, $command->startCommand, $command->stopCommand, $this->clock->now());
		$this->step->save($environment);
	}
}
