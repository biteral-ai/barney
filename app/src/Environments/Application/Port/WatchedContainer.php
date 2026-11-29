<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: one project's container and the host it is on.
 */
final readonly class WatchedContainer
{
	public function __construct(
		public string $projectKey,
		public string $hostId,
		public string $containerName,
	) {
	}
}
