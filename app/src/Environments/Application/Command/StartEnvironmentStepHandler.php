<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Domain\Environment\EnvironmentBusy;
use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles StartEnvironmentStepCommand (StepStarter marks the step asked
 * for and queues the work; the worker does it).
 */
#[AsCommandHandler]
final readonly class StartEnvironmentStepHandler
{
	public function __construct(private StepStarter $starter)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws EnvironmentBusy
	 * @throws TurnRunning               for a rebuild or a setup while an agent's turn runs there
	 * @throws \InvalidArgumentException an unknown step
	 */
	public function __invoke(StartEnvironmentStepCommand $command): void
	{
		$this->starter->queue($command->project, $command->step);
	}
}
