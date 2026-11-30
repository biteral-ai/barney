<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\LongWork;

/**
 * Environments, Application: one step of an environment (create, clone, setup, start), done by
 * the worker in the background. Queued with StartEnvironmentStepCommand, which marks the
 * environment busy first, so two steps never run at once.
 */
final readonly class EnvironmentStepWork implements LongWork
{
	public function __construct(
		public string $project,
		public string $step,
	) {
	}
}
