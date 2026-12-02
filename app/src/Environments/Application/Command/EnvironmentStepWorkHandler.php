<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\AsWorkHandler;

/**
 * Environments, Application: does one queued step of an environment, in the worker (StepRunner).
 * How the step went is recorded on the environment, never thrown back to the queue: the owner
 * sees it and starts the step again. An environment gone since (its project removed) has nothing
 * to do.
 */
#[AsWorkHandler]
final readonly class EnvironmentStepWorkHandler
{
	public function __construct(private StepRunner $runner)
	{
	}

	public function __invoke(EnvironmentStepWork $work): void
	{
		try {
			$this->runner->run($work->project, $work->step, $work->id);
		} catch (EnvironmentNotConfigured) {
		}
	}
}
