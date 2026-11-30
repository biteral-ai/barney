<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

/**
 * Hosts, Application port: which projects have their environment on a host, so a host in use is
 * never removed from under them. Answered by Environments, where a project's host is kept.
 */
interface HostUsers
{
	/**
	 * The names of the projects whose environment is on the host.
	 *
	 * @return list<string>
	 */
	public function projectsOn(string $hostId): array;
}
