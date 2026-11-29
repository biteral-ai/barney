<?php

declare(strict_types=1);

namespace App\Environments\Application\Port;

/**
 * Environments, Application port: where the containers' figures come from.
 *
 * - `container()`: a project's container as its host sees it, which includes everything running
 *   inside it;
 * - `inside()`: the containers a project runs inside its own (its dev services);
 * - `capacity()`: the host's memory and processors, asked once, waiting for the answer.
 */
interface ContainerFeeds
{
	public function container(string $hostId, string $containerName): ContainerFeed;

	public function inside(string $hostId, string $containerName): ContainerFeed;

	/**
	 * @throws \RuntimeException when the host does not answer
	 */
	public function capacity(string $hostId): HostCapacity;
}
