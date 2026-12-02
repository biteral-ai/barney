<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\AsCommandHandler;

/**
 * Environments, Application: handles StopEnvironmentStepCommand.
 */
#[AsCommandHandler]
final readonly class StopEnvironmentStepHandler
{
	public function __construct(private EnvironmentStep $step)
	{
	}

	/**
	 * @throws EnvironmentNotConfigured
	 * @throws \InvalidArgumentException no step is running
	 */
	public function __invoke(StopEnvironmentStepCommand $command): void
	{
		$environment = $this->step->environmentOf($command->project);
		$environment->askToStop();
		$this->step->save($environment);
	}
}
