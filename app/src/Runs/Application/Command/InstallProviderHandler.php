<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Environments\Application\Command\SwitchProviderCommand;
use App\Environments\Application\Query\EnvironmentSummaries;
use App\Environments\Application\Query\ListEnvironmentsQuery;
use App\Projects\Application\Query\FindProjectByKeyQuery;
use App\Projects\Application\Query\ProjectView;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\CommandBus;
use App\Shared\Application\Bus\QueryBus;

/**
 * Runs, Application: handles InstallProviderCommand. Every switch (Environments'
 * SwitchProviderCommand, refused while a step or a turn runs there) and the check run inside this
 * command's own transaction: one that is refused undoes the others, so a project is never left
 * half-installed. Answers the project the check runs in, or null when none has its repository
 * cloned yet (a turn needs the clone).
 */
#[AsCommandHandler]
final readonly class InstallProviderHandler
{
	public function __construct(
		private CommandBus $commands,
		private QueryBus $queries,
	) {
	}

	public function __invoke(InstallProviderCommand $command): ?string
	{
		$environments = $this->queries->ask(new ListEnvironmentsQuery(), EnvironmentSummaries::class)->byProject;
		$checked = null;
		foreach ($command->projects as $project) {
			$this->commands->dispatch(new SwitchProviderCommand($project, $command->provider));
			if (null === $checked && isset($environments[$project]) && \in_array($environments[$project]->stage, ['cloned', 'ready'], true)) {
				$checked = $project;
			}
		}
		if (null !== $checked) {
			$view = $this->queries->ask(new FindProjectByKeyQuery($checked), ProjectView::class);
			$this->commands->dispatch(new CheckProviderCommand($command->provider, $view->id, $view->key));
		}

		return $checked;
	}
}
