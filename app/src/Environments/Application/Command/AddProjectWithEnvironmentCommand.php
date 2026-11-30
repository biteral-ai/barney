<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Environments, Application: add a project with its environment's description, and start building
 * the environment, all or nothing: a description that is refused (a repository address that is not
 * GitHub's, a host that does not exist) leaves no project behind.
 */
final readonly class AddProjectWithEnvironmentCommand implements Command
{
	public function __construct(
		public string $name,
		public ConfigureEnvironmentCommand $environment,
	) {
	}
}
