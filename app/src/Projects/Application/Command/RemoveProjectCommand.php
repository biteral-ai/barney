<?php

declare(strict_types=1);

namespace App\Projects\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Projects, Application: remove a project for good, with everything Barney holds of it (its jobs
 * and their conversations, its turns, its instructions, its environment and its container on the
 * host). Refused while a turn or a step of it runs. The caller confirms who asks first.
 */
final readonly class RemoveProjectCommand implements Command
{
	public function __construct(public string $projectKey)
	{
	}
}
