<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\AsWorkHandler;

/**
 * Environments, Application: handles EndLeftoverWork. Nothing is ended under a step asked for
 * since: what runs in the container then is that step's.
 */
#[AsWorkHandler]
final readonly class EndLeftoverWorkHandler
{
	public function __construct(
		private EnvironmentStep $step,
		private EnvironmentSteps $steps,
	) {
	}

	public function __invoke(EndLeftoverWork $work): void
	{
		try {
			$environment = $this->step->environmentOf($work->project);
		} catch (EnvironmentNotConfigured) {
			return;
		}
		if (!$environment->isTaken()) {
			$this->steps->endLeftover($environment);
		}
	}
}
