<?php

declare(strict_types=1);

namespace App\Hosts\Application\Port;

use App\Hosts\Application\Command\HostNotReady;

/**
 * Hosts, Application port, offered to other contexts: runs a Docker command on a work host.
 *
 * The arguments are what follows `docker` (`['ps', '--format', '{{.Names}}']`), passed as a list
 * and never through a shell. The command reaches the host over SSH with Barney's key for it, which
 * may only talk to Docker. This is the only way anything in Barney acts on a work host.
 */
interface WorkHosts
{
	/**
	 * A command that does not end within `$timeoutSeconds` is cut and answers a result that says so
	 * (`timedOut`), never an exception. A followed command (`$onOutput`) answers only the end of
	 * what it printed (DockerResult::FOLLOWED_BYTES of each stream): the whole went to its follower.
	 *
	 * @param list<string>                  $arguments
	 * @param (callable(string): void)|null $onOutput    receives output as it arrives, for long commands
	 * @param array<string, string>         $environment variables set for the Docker client only; an
	 *                                                   argument `-e NAME` (no value) hands one to the
	 *                                                   container, so a secret never appears in a command line
	 * @param (callable(): bool)|null       $goesOn      asked about once a second while the command
	 *                                                   runs; false cuts it (the result is `stopped`)
	 *
	 * @throws HostNotReady when the host is unknown or its key was never trusted
	 */
	public function docker(string $hostId, array $arguments, ?string $input = null, int $timeoutSeconds = 120, ?callable $onOutput = null, array $environment = [], ?callable $goesOn = null): DockerResult;
}
