<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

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
	public const array STEPS = [EnvironmentSteps::CREATE, EnvironmentSteps::CLONE, EnvironmentSteps::SETUP, EnvironmentSteps::START];

	public function __construct(
		private EnvironmentStep $step,
		private WorkQueue $work,
		private Clock $clock,
	) {
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 */
	public function __invoke(StartEnvironmentStepCommand $command): void
	{
		if (!\in_array($command->step, self::STEPS, true)) {
			throw new \InvalidArgumentException('Unknown step "'.$command->step.'".');
		}
		$environment = $this->step->environmentOf($command->project);
		$environment->begin($command->step, $this->clock->now());
		$this->step->save($environment);
		$this->work->queue(new EnvironmentStepWork($command->project, $command->step));
	}
}
