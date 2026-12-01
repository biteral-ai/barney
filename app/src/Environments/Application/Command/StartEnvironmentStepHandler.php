<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\TurnsInProgress;
use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;
use App\Shared\Application\Bus\WorkQueue;
use App\Shared\Domain\Time\Clock;

/**
 * Environments, Application: handles StartEnvironmentStepCommand. Marks the environment busy and
 * queues the work; the worker does it.
 */
#[AsCommandHandler]
final readonly class StartEnvironmentStepHandler
{
	public const array STEPS = [EnvironmentSteps::CREATE, EnvironmentSteps::CLONE, EnvironmentSteps::SETUP, EnvironmentSteps::START, EnvironmentSteps::STOP];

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
	 * @throws TurnRunning              for a rebuild or a setup while an agent's turn runs there
	 */
	public function __invoke(StartEnvironmentStepCommand $command): void
	{
		if (!\in_array($command->step, self::STEPS, true)) {
			throw new \InvalidArgumentException('Unknown step "'.$command->step.'".');
		}
		if (\in_array($command->step, [EnvironmentSteps::CREATE, EnvironmentSteps::SETUP], true) && $this->turns->isRunning($command->project)) {
			throw TurnRunning::in($command->project);
		}
		$environment = $this->step->environmentOf($command->project);
		$environment->begin($command->step, $this->clock->now());
		$this->step->save($environment);
		$this->work->queue(new EnvironmentStepWork($command->project, $command->step));
	}
}
