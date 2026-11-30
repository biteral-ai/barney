<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Projects\Application\Command\AddProjectCommand;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;

/**
 * Environments, Application: handles AddProjectWithEnvironmentCommand. The three commands it gives
 * (Projects' AddProjectCommand, ConfigureEnvironmentCommand, StartEnvironmentStepCommand) run inside
 * this command's own transaction, so a refusal in any of them undoes the others.
 */
#[AsCommandHandler]
final readonly class AddProjectWithEnvironmentHandler
{
	public function __construct(private CommandBus $commands)
	{
	}

	public function __invoke(AddProjectWithEnvironmentCommand $command): void
	{
		$this->commands->dispatch(new AddProjectCommand($command->environment->project, $command->name));
		$this->commands->dispatch($command->environment);
		$this->commands->dispatch(new StartEnvironmentStepCommand($command->environment->project, EnvironmentSteps::CREATE));
	}
}
