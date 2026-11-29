<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

use App\Hosts\Application\Command\HostNotReady;

/**
 * Hosts, Application port, offered to other contexts: starts a Docker command on a work host that
 * keeps writing (`docker stats`), and hands back its stream to read without waiting.
 *
 * Like WorkHosts, the arguments are what follows `docker`, passed as a list and never through a
 * shell, over SSH with Barney's key for the host, which may only talk to Docker.
 */
interface WorkHostStreams
{
	/**
	 * @param list<string> $arguments
	 *
	 * @throws HostNotReady when the host is unknown or its key was never trusted
	 */
	public function open(string $hostId, array $arguments): DockerStream;
}
