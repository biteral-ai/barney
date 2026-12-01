<?php

declare(strict_types=1);

namespace App\Environments\Application\Command;

use App\Environments\Application\Port\ProjectContainers;
use App\Shared\Application\Bus\AsWorkHandler;

/**
 * Environments, Application: does RemoveContainerWork. A failure (the host unreachable, something
 * that would not go) throws, so the work is retried and then kept in the `failed` transport
 * (`messenger:failed:show`), never dropped; removing again passes over what is already gone.
 */
#[AsWorkHandler]
final readonly class RemoveContainerWorkHandler
{
	public function __construct(
		private ProjectContainers $containers,
		private HostRoutes $routes,
	) {
	}

	public function __invoke(RemoveContainerWork $work): void
	{
		// The proxy leaves the project's network first, or the network could not be removed.
		$this->routes->refresh($work->hostId, $work->projectKey);
		$this->containers->remove($work->hostId, $work->projectKey, $work->containerName, $work->imageName, $work->volumes);
	}
}
