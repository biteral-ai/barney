<?php

declare(strict_types=1);

namespace App\Runs\Application\Command;

use App\Shared\Application\Bus\Command;

/**
 * Runs, Application: check that a provider works by asking it one short question in a project's
 * environment that uses it, once the environment is free (it may still be rebuilding). Answers the
 * check's turn id.
 */
final readonly class CheckProviderCommand implements Command
{
	public function __construct(
		public string $provider,
		public string $projectId,
		public string $projectKey,
	) {
	}
}
