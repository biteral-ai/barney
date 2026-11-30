<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

use App\Hosts\Domain\Host\Host;

/**
 * Hosts, Application port: tries a host not trusted yet, with Barney's key for it and the SSH key
 * the machine just answered with (scanned, not pinned): whether its Docker answers as Barney's
 * user, which is what the preparation script sets up. Only to follow the script; every other
 * command goes through WorkHosts, which knows only the pinned key.
 */
interface HostProbe
{
	/**
	 * @param list<string> $arguments what follows `docker`
	 */
	public function probe(Host $host, string $hostKey, array $arguments, int $timeoutSeconds): DockerResult;
}
