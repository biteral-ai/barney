<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\TurnsInProgress;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles SwitchProviderCommand. The environment is marked busy with the
 * rebuild first, so a switch while another step runs changes nothing; then it takes the provider
 * (keeping the stage it reached) and the worker rebuilds the container, keeping its volumes.
 */
#[AsCommandHandler]
final readonly class SwitchProviderHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private TurnsInProgress $turns,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning
	 */
	public function __invoke(SwitchProviderCommand $command): void
	{
		if ($this->turns->isRunning($command->project)) {
			throw TurnRunning::in($command->project);
		}
		$environment = $this->step->environmentOf($command->project);
		$environment->begin(EnvironmentSteps::CREATE, $this->clock->now());
		$environment->useProvider($command->provider);
		$this->step->save($environment);
		$this->work->queue(new EnvironmentStepWork($command->project, EnvironmentSteps::CREATE));
	}
}
