<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Shared\Application\Bus\LongWork;

/**
 * Environments, Application: what a removed project left on its host (container, image, volumes,
 * network), removed by the steps worker (RemoveContainerWorkHandler). It carries the names, as the
 * environment is gone by then.
 */
final readonly class RemoveContainerWork implements LongWork
{
	/**
	 * @param list<string> $volumes
	 * @param int          $attempt which try this is; a failed one queues the next, later
	 */
	public function __construct(
		public string $hostId,
		public string $projectKey,
		public string $containerName,
		public string $imageName,
		public array $volumes,
		public int $attempt = 1,
	) {
	}
}
