<?php

declare(strict_types=1);

namespace App\Environments\Infrastructure\Docker;

use App\Environments\Application\Port\ContainerFeed;
use App\Environments\Application\Port\ContainerFeeds;
use App\Environments\Application\Port\HostCapacity;
use App\Hosts\Application\Port\WorkHosts;
use App\Hosts\Application\Port\WorkHostStreams;

/**
 * Environments, Infrastructure: the containers' figures from `docker stats`, through Hosts.
 *
 * On the host, `docker stats <container>` reads that container alone (a host may run many others).
 * Inside a project container it runs as root through the container's own Docker
 * (`docker exec <container> docker stats`), which only sees that project.
 */
final readonly class DockerContainerFeeds implements ContainerFeeds
{
	private const array STATS = ['stats', '--format', '{{json .}}'];

	public function __construct(
		private WorkHostStreams $streams,
		private WorkHosts $hosts,
	) {
	}

	public function container(string $hostId, string $containerName): ContainerFeed
	{
		return new DockerContainerFeed($this->streams->open($hostId, [...self::STATS, $containerName]));
	}

	public function inside(string $hostId, string $containerName): ContainerFeed
	{
		return new DockerContainerFeed($this->streams->open($hostId, ['exec', $containerName, 'docker', ...self::STATS]));
	}

	public function capacity(string $hostId): HostCapacity
	{
		$result = $this->hosts->docker($hostId, ['info', '--format', '{{.MemTotal}} {{.NCPU}}'], null, 30);
		if (!$result->succeeded() || 1 !== preg_match('/^(\d+) (\d+)$/D', trim($result->output), $match)) {
			throw new \RuntimeException('The host did not say how much it has: '.$result->failure());
		}

		return new HostCapacity((int) $match[1], (int) $match[2]);
	}
}
