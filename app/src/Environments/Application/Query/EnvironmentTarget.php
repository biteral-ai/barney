<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: where to run something for a project.
 */
final readonly class EnvironmentTarget
{
	public function __construct(
		public string $hostId,
		public string $container,
		public string $workingDirectory,
		public ?string $provider,
	) {
	}
}
