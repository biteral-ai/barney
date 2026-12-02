<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ContainerFailure;
use App\Environments\Application\Port\ProjectContainers;
use App\Shared\Application\Bus\AsWorkHandler;
use App\Shared\Application\Bus\WorkQueue;

/**
 * Environments, Application: does RemoveContainerWork. A failure (the host unreachable, something
 * that would not go) queues the removal again, later each time (a minute, then two, four, eight),
 * ATTEMPTS times in all; the last failure throws, so the work is kept in the `failed` transport
 * (`messenger:failed:show`), never dropped. Removing again passes over what is already gone.
 */
#[AsWorkHandler]
final readonly class RemoveContainerWorkHandler
{
	public const int ATTEMPTS = 5;

	public function __construct(
		private ProjectContainers $containers,
		private HostRoutes $routes,
		private WorkQueue $work,
	) {
	}

	public function __invoke(RemoveContainerWork $work): void
	{
		try {
			// The proxy leaves the project's network first, or the network could not be removed.
			$this->routes->refresh($work->hostId, $work->projectKey);
			$this->containers->remove($work->hostId, $work->projectKey, $work->containerName, $work->imageName, $work->volumes);
		} catch (ContainerFailure $failure) {
			if ($work->attempt >= self::ATTEMPTS) {
				throw $failure;
			}
			$this->work->queue(new RemoveContainerWork($work->hostId, $work->projectKey, $work->containerName, $work->imageName, $work->volumes, $work->attempt + 1), 60 * 2 ** ($work->attempt - 1));
		}
	}
}
