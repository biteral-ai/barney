<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: start a step of a project's environment in the background. Refused
 * while another step runs.
 */
final readonly class StartEnvironmentStepCommand implements Command
{
	public function __construct(
		public string $project,
		public string $step,
	) {
	}
}
