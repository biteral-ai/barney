<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: stop the step a project's environment is doing. One still waiting
 * for a worker is cancelled at once; a running one is ended by its worker within seconds, on the
 * host as well.
 */
final readonly class StopEnvironmentStepCommand implements Command
{
	public function __construct(public string $project)
	{
	}
}
