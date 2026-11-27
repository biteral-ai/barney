<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: build the project's image and (re)create its container on its host.
 * Answers with the deploy key to add to the repository.
 */
final readonly class CreateEnvironmentCommand implements Command
{
	public function __construct(public string $project)
	{
	}
}
