<?php

declare(strict_types=1);

namespace App\Environments\Application\Query;

/**
 * Environments, Application read model: where to run something for a project, and whether its
 * container is being rebuilt (`busy`) or still waits for a rebuild that failed (`rebuildNeeded`,
 * with the failure).
 */
final readonly class EnvironmentTarget
{
	public function __construct(
		public string $hostId,
		public string $container,
		public string $workingDirectory,
		public ?string $provider,
		public bool $busy = false,
		public bool $rebuildNeeded = false,
		public ?string $lastFailure = null,
	) {
	}
}
