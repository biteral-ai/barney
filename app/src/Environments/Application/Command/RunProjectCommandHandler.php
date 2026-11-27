<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\CommandRun;
use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\EnvironmentSpec;
use App\Environments\Application\Port\ProjectContainers;
use App\Environments\Domain\Environment\Stage;
use App\Environments\Domain\Environment\StageNotReached;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles RunProjectCommandCommand. Setup may take long (building the
 * project's images, loading data): it has an hour; start has ten minutes.
 */
#[AsCommandHandler]
final readonly class RunProjectCommandHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private ProjectContainers $containers,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws StageNotReached
	 * @throws ContainerFailure
	 * @throws NoProjectCommand
	 */
	public function __invoke(RunProjectCommandCommand $command): CommandRun
	{
		$environment = $this->step->environmentOf($command->project);
		$setup = RunProjectCommandCommand::SETUP === $command->which;
		$environment->requireAtLeast($setup ? Stage::Cloned : Stage::Ready);
		$shell = $setup ? $environment->setupCommand() : $environment->startCommand();
		if (null === $shell) {
			throw NoProjectCommand::of($command->project, $command->which);
		}

		$run = $this->containers->run(EnvironmentSpec::of($environment), $shell, $setup ? 3600 : 600, $command->onOutput);
		if ($run->succeeded()) {
			if ($setup) {
				$environment->setUp();
			}
		} else {
			$environment->failed('The '.$command->which.' command ended with code '.$run->exitCode.': '.mb_substr($run->output, -1500), $this->clock->now());
		}
		$this->step->save($environment);

		return $run;
	}
}
