<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles RunProjectCommandCommand (EnvironmentSteps::run).
 */
#[AsCommandHandler]
final readonly class RunProjectCommandHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws StageNotReached
	 * @throws NoProjectCommand
	 * @throws ContainerFailure
	 */
	public function __invoke(RunProjectCommandCommand $command): CommandRun
	{
		$environment = $this->step->environmentOf($command->project);
		try {
			return $this->steps->run($environment, $command->which, $command->onOutput);
		} finally {
			$this->step->save($environment);
		}
	}
}
