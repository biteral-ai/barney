<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application: one name the work host's proxy answers to (HostProxy), over HTTPS or
 * plain HTTP, and where it sends it: a port of a project's container, on that project's network.
 */
final readonly class ProxyRoute
{
	public function __construct(
		public bool $secure,
		public string $name,
		public string $projectKey,
		public string $containerName,
		public int $port,
	) {
	}
}
