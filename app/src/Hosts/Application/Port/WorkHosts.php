<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

use App\Hosts\Application\Command\HostNotReady;

/**
 * Hosts, Application port, offered to other contexts: runs a Docker command on a work host.
 *
 * The arguments are what follows `docker` (`['ps', '--format', '{{.Names}}']`), passed as a list
 * and never through a shell. The command reaches the host over SSH with Lenny's key for it, which
 * may only talk to Docker. This is the only way anything in Lenny acts on a work host.
 */
interface WorkHosts
{
	/**
	 * @param list<string>                  $arguments
	 * @param (callable(string): void)|null $onOutput  receives output as it arrives, for long commands
	 *
	 * @throws HostNotReady when the host is unknown or its key was never trusted
	 */
	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null): DockerResult;
}
