<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles ChooseCommandsCommand.
 */
#[AsCommandHandler]
final readonly class ChooseCommandsHandler
{
	public function __construct(private EnvironmentStep $step)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws \InvalidArgumentException a way the repository does not offer, or a command too long
	 */
	public function __invoke(ChooseCommandsCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->chooseCommands($command->from, $command->setupCommand, $command->startCommand, $command->stopCommand);
		$this->step->save($environment);
	}
}
