<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\LongWork;

/**
 * Environments, Application: one step of an environment (create, clone, setup, start, stop), done
 * by the worker in the background. Queued by StepStarter, which marks the step asked for under
 * `id` first: the work is done only while that id is still the environment's step.
 */
final readonly class EnvironmentStepWork implements LongWork
{
	public function __construct(
		public string $project,
		public string $step,
		public string $id,
	) {
	}
}
